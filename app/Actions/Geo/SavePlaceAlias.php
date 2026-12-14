<?php

declare(strict_types=1);

namespace App\Actions\Geo;

use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Jobs\ReResolveItemsJob;
use App\Models\PlaceAlias;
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
 * Adds or edits a place alias (Settings → Addresses → Aliases). The hires whose result it can
 * change, under the old and the new spelling, are resolved again.
 */
final readonly class SavePlaceAlias
{
    /**
     * @return int the number of hires queued for resolving again
     *
     * @throws ValidationException
     */
    public function handle(User $actor, ?PlaceAlias $alias, string $name, string $countryCode, ?string $note): int
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        $normalized = TextNormalizer::normalize($name);

        Validator::make(['alias' => $normalized, 'country_code' => $countryCode, 'note' => $note], [
            'alias' => ['required', 'string', 'min:2', 'max:128', Rule::unique('place_aliases', 'alias_normalized')->ignore($alias?->id)],
            'country_code' => ['required', 'string', Rule::in(CountryNames::CODES)],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'alias.unique' => __('This alias exists already (it may be switched off).'),
        ])->validate();

        $previous = $alias instanceof PlaceAlias ? ['alias' => $alias->alias_normalized, 'country_code' => $alias->country_code] : null;

        DB::transaction(function () use ($actor, $alias, $normalized, $countryCode, $note, $previous): void {
            $alias ??= new PlaceAlias;
            $alias->fill(['alias_normalized' => $normalized, 'country_code' => $countryCode, 'note' => $note === null || trim($note) === '' ? null : trim($note)])->save();

            Audit::record(AuditEvent::PlaceAliasChanged, $alias, [
                'action' => $previous === null ? 'created' : 'updated',
                'alias' => $normalized,
                'from' => $previous === null ? null : $previous['alias'].' → '.$previous['country_code'],
                'to' => $normalized.' → '.$countryCode,
            ], $actor);
        });

        return ReResolveItemsJob::dispatchFor([
            ...AffectedItems::forAlias($normalized),
            ...($previous === null ? [] : AffectedItems::forAlias($previous['alias'])),
        ]);
    }
}
