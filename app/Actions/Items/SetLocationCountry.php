<?php

declare(strict_types=1);

namespace App\Actions\Items;

use App\Actions\Geo\ResolveItemCountries;
use App\Actions\Geo\SetAddressCountry;
use App\Blockers\BlockerEngine;
use App\Enums\AuditEvent;
use App\Enums\BlockerType;
use App\Enums\ResolutionMethod;
use App\Models\BillableItem;
use App\Models\ItemLocation;
use App\Models\User;
use App\Services\Geo\CountryNames;
use App\Services\Geo\CountryResolver;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * "Resolve country" in the hire sheet. Remembered for the address (the default), every hire
 * using it is resolved again; otherwise the country is pinned on this hire's location only,
 * and resolving never overwrites it until the source sends a different route.
 */
final readonly class SetLocationCountry
{
    public function __construct(
        private SetAddressCountry $setAddressCountry,
        private ResolveItemCountries $resolveItemCountries,
        private BlockerEngine $engine,
    ) {}

    /**
     * @return int the number of other hires queued for resolving again
     *
     * @throws ValidationException
     */
    public function handle(User $actor, ItemLocation $location, string $countryCode, bool $rememberForAddress): int
    {
        Gate::forUser($actor)->authorize(BlockerType::TripScopeUnresolved->permission()->value);

        if ($location->is_placeholder) {
            throw ValidationException::withMessages(['country_code' => __('A placeholder like "As directed" names no place, so it has no country.')]);
        }

        Validator::make(['country_code' => $countryCode], ['country_code' => ['required', 'string', Rule::in(CountryNames::CODES)]])->validate();

        $item = $location->loadMissing('billableItem')->billableItem;

        // The hire stays locked while its country changes, so a draft can't start in between.
        $queued = DB::transaction(function () use ($actor, $item, $location, $countryCode, $rememberForAddress): int {
            $locked = BillableItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->hasDraft()) {
                throw ValidationException::withMessages(['country_code' => __('The draft exists already, so the country can\'t change here.')]);
            }

            if ($rememberForAddress) {
                // A country pinned on this hire earlier would hide the address's new country.
                if ($location->country_pinned) {
                    $location->forceFill(['country_code' => null, 'country_method' => null, 'country_confidence' => null, 'country_pinned' => false])->save();
                }

                return $this->setAddressCountry->handle($actor, $location->address, $countryCode);
            }

            $from = $location->country_code;
            $location->forceFill([
                'country_code' => $countryCode,
                'country_method' => ResolutionMethod::Manual,
                'country_confidence' => CountryResolver::CONFIDENCE_MANUAL,
                'country_pinned' => true,
            ])->save();

            Audit::record(AuditEvent::LocationCountrySet, $locked, [
                'hire' => $locked->external_ref,
                'address' => $location->address,
                'from' => $from,
                'to' => $countryCode,
            ], $actor);

            return 0;
        });

        // This hire now, synchronously, so the sheet shows the result.
        $this->resolveItemCountries->handle([$item->id]);
        $this->engine->evaluate([$item->id], allowRequeue: true);

        return $queued;
    }
}
