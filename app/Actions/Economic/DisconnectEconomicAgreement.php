<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Enums\AgreementStatus;
use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Events\EconomicConnectionChanged;
use App\Models\EconomicAgreement;
use App\Models\User;
use App\Services\Economic\EconomicReferenceData;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Forget the grant token. The row stays (invoices point at it) with status revoked; the
 * env fallback does not take over, because a row exists.
 */
final readonly class DisconnectEconomicAgreement
{
    public function __construct(private EconomicReferenceData $referenceData) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor): void
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        $agreement = EconomicAgreement::current();

        if (! $agreement instanceof EconomicAgreement || $agreement->grant_token === null) {
            return;
        }

        $this->referenceData->refresh();

        $agreement->update([
            'grant_token' => null,
            'status' => AgreementStatus::Revoked,
            'last_error' => null,
        ]);

        Audit::record(AuditEvent::EconomicDisconnected, $agreement, ['agreement_number' => $agreement->agreement_number], $actor);
        EconomicConnectionChanged::dispatch('disconnected');
    }
}
