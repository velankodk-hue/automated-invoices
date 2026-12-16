<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\AuditEvent;
use App\Enums\MatchMethod;
use App\Enums\Permission;
use App\Events\CustomerMappingInvalidated;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Models\User;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Removes a client's link on the current agreement, with a reason. The mapping stays for
 * history; the client's open hires are checked again (rule 7 blocks them until relinked).
 */
final readonly class UnlinkCustomer
{
    /**
     * @param  User|null  $actor  null for the system (an ad hoc flag switched off)
     *
     * @throws ValidationException
     */
    /**
     * @param  MatchMethod|null  $onlyMethod  for the system: unlink only a link made this way, checked under the lock
     */
    public function handle(?User $actor, SourceClient $client, string $reason, ?MatchMethod $onlyMethod = null): ?CustomerMapping
    {
        if ($actor instanceof User) {
            Gate::forUser($actor)->authorize(Permission::CustomersLink->value);
        }

        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:2000']])->validate();

        $agreement = EconomicAgreement::current();

        if (! $agreement instanceof EconomicAgreement) {
            return null;
        }

        return DB::transaction(function () use ($actor, $client, $agreement, $reason, $onlyMethod): ?CustomerMapping {
            $mapping = CustomerMapping::query()
                ->where('source_client_id', $client->id)
                ->where('economic_agreement_id', $agreement->id)
                ->whereNull('invalidated_at')
                ->lockForUpdate()
                ->first()
                ?? throw ValidationException::withMessages(['reason' => __('This client is not linked.')]);

            if ($onlyMethod instanceof MatchMethod && $mapping->match_method !== $onlyMethod) {
                return null;
            }

            $mapping->forceFill(['invalidated_at' => CarbonImmutable::now(), 'invalidated_reason' => $reason])->save();

            Audit::record(AuditEvent::CustomerUnlinked, $client, [
                'customer_number' => $mapping->economic_customer_number,
                'customer_name' => $mapping->economic_customer_name,
                'reason' => $reason,
            ], $actor);

            CustomerMappingInvalidated::dispatch($mapping);

            return $mapping;
        });
    }
}
