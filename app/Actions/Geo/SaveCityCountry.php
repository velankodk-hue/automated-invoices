<?php

declare(strict_types=1);

namespace App\Actions\Geo;

use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Jobs\ReResolveItemsJob;
use App\Models\CityCountry;
use App\Models\Source;
use App\Models\User;
use App\Services\Geo\AffectedItems;
use App\Services\Geo\CountryNames;
use App\Support\Audit;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Adds or edits a source city's country, the fallback when none of a hire's addresses resolves.
 * The hires of that city whose scope came, or could come, from the fallback are resolved again.
 */
final readonly class SaveCityCountry
{
    /**
     * @return int the number of hires queued for resolving again
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Source $source, ?CityCountry $city, string $name, string $countryCode): int
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        $normalized = TextNormalizer::normalize($name);

        Validator::make(['city' => $normalized, 'country_code' => $countryCode], [
            'city' => ['required', 'string', 'max:128', Rule::unique('city_countries', 'city_normalized')->where('source_id', $source->id)->ignore($city?->id)],
            'country_code' => ['required', 'string', Rule::in(CountryNames::CODES)],
        ], [
            'city.unique' => __('This city is listed already.'),
        ])->validate();

        $previous = $city instanceof CityCountry ? ['city' => $city->city_normalized, 'country_code' => $city->country_code] : null;

        DB::transaction(function () use ($actor, $source, $city, $normalized, $countryCode, $previous): void {
            $city ??= new CityCountry(['source_id' => $source->id]);
            $city->fill(['city_normalized' => $normalized, 'country_code' => $countryCode])->save();

            Audit::record(AuditEvent::CityCountryChanged, $city, [
                'source' => $source->key,
                'city' => $normalized,
                'from' => $previous === null ? null : $previous['city'].' → '.$previous['country_code'],
                'to' => $normalized.' → '.$countryCode,
            ], $actor);
        });

        return ReResolveItemsJob::dispatchFor([
            ...AffectedItems::forCity($source->id, $normalized),
            ...($previous === null ? [] : AffectedItems::forCity($source->id, $previous['city'])),
        ]);
    }
}
