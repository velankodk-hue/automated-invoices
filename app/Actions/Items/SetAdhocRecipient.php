<?php

declare(strict_types=1);

namespace App\Actions\Items;

use App\Blockers\BlockerEngine;
use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Models\BillableItem;
use App\Models\User;
use App\Services\Geo\CountryNames;
use App\Services\Invoicing\Data\PostalAddress;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The real recipient of an ad hoc hire (it is invoiced to the shared ad hoc customer). The
 * name is required; the address is optional, but a street is needed once any part is given.
 * The parts are e-conomic's recipient fields; the country is an ISO code.
 */
final readonly class SetAdhocRecipient
{
    public function __construct(private BlockerEngine $engine) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $actor, BillableItem $item, string $name, PostalAddress $address): void
    {
        Gate::forUser($actor)->authorize(Permission::ItemsEdit->value);

        $name = trim($name);
        Validator::make([
            'recipient_name' => $name,
            'recipient_street' => $address->street,
            'recipient_zip' => $address->zip,
            'recipient_city' => $address->city,
            'recipient_country_code' => $address->countryCode,
        ], [
            'recipient_name' => ['required', 'string', 'max:250'],
            'recipient_street' => [Rule::requiredIf(! $address->isEmpty()), 'nullable', 'string', 'max:'.PostalAddress::MAX_STREET],
            'recipient_zip' => ['nullable', 'string', 'max:'.PostalAddress::MAX_ZIP],
            'recipient_city' => ['nullable', 'string', 'max:'.PostalAddress::MAX_CITY],
            'recipient_country_code' => ['nullable', 'string', 'size:2', Rule::in(CountryNames::CODES)],
        ], [
            'recipient_street.required' => __('Enter the street when you give an address.'),
        ])->validate();

        DB::transaction(function () use ($actor, $item, $name, $address): void {
            $locked = BillableItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->hasDraft()) {
                throw ValidationException::withMessages(['recipient_name' => __('The draft exists already, so the recipient can\'t change here.')]);
            }

            if (! $locked->sourceClient->is_adhoc) {
                throw ValidationException::withMessages(['recipient_name' => __('Only a hire for an ad hoc client has its own recipient.')]);
            }

            $new = ['recipient_name' => $name, ...$address->toColumns()];
            $old = array_intersect_key($locked->getAttributes(), $new);
            $locked->forceFill($new)->save();

            Audit::record(AuditEvent::AdhocRecipientSet, $locked, ['old' => $old, 'new' => $new], $actor);
        });

        $this->engine->evaluate([$item->id], allowRequeue: true);
        $item->refresh();
    }
}
