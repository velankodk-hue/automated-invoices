<?php

declare(strict_types=1);

namespace App\Actions\Geo;

use App\Enums\AuditEvent;
use App\Enums\CountrySource;
use App\Enums\ResolutionMethod;
use App\Jobs\ReResolveItemsJob;
use App\Models\AddressCountryCache;
use App\Models\User;
use App\Services\Geo\AffectedItems;
use App\Services\Geo\CountryNames;
use App\Services\Geo\CountryResolver;
use App\Support\AddressHash;
use App\Support\Audit;
use App\Support\PlaceholderAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A person chooses an address's country. The choice is remembered (source manual, always wins
 * over the rules) and every open hire using the address is resolved again: fix once, unblock many.
 */
final readonly class SetAddressCountry
{
    /**
     * @return int the number of hires queued for resolving again
     *
     * @throws ValidationException
     */
    public function handle(User $actor, string $address, string $countryCode): int
    {
        Gate::forUser($actor)->authorize('manageAddressCountries');

        Validator::make(['address' => $address, 'country_code' => $countryCode], [
            'address' => ['required', 'string', 'max:2000'],
            'country_code' => ['required', 'string', Rule::in(CountryNames::CODES)],
        ])->after(static function ($validator) use ($address): void {
            if (PlaceholderAddress::is($address)) {
                $validator->errors()->add('address', __('A placeholder like "As directed" names no place, so it has no country.'));
            }
        })->validate();

        $hash = AddressHash::of($address);

        DB::transaction(function () use ($actor, $address, $countryCode, $hash): void {
            $row = AddressCountryCache::query()->where('address_hash', $hash)->lockForUpdate()->first();
            $previous = $row instanceof AddressCountryCache
                ? $row->country_code.($row->source === CountrySource::Manual ? '' : ' ('.$row->source->value.')')
                : null;

            $row ??= new AddressCountryCache(['address_hash' => $hash]);
            $row->fill([
                'normalized_address' => AddressHash::normalize($address),
                'country_code' => $countryCode,
                'source' => CountrySource::Manual,
                'method' => ResolutionMethod::Manual,
                'evidence' => null,
                'confidence' => CountryResolver::CONFIDENCE_MANUAL,
                'provider' => null,
                'resolver_version' => null,
                'resolved_by' => $actor->id,
            ])->save();

            Audit::record(AuditEvent::AddressCountrySet, $row, [
                'address' => $row->normalized_address,
                'from' => $previous,
                'to' => $countryCode,
            ], $actor);
        });

        return ReResolveItemsJob::dispatchFor(AffectedItems::forAddressHash($hash));
    }
}
