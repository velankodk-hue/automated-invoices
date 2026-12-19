<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Enums\AgreementStatus;
use App\Enums\AuditEvent;
use App\Events\EconomicConnectionChanged;
use App\Models\EconomicAgreement;
use App\Models\User;
use App\Services\Economic\Exceptions\EconomicAuthenticationException;
use App\Support\Audit;

/**
 * e-conomic refused the agreement's token (401/403): the agreement is marked invalid, so the
 * connection rule blocks every open hire until someone reconnects in Settings. Used by the
 * connection test and by every job that gets the refusal.
 */
final readonly class MarkAgreementInvalid
{
    public function handle(EconomicAgreement $agreement, EconomicAuthenticationException $exception, ?User $actor = null): void
    {
        $wasConnected = $agreement->status === AgreementStatus::Connected;

        $agreement->update(['status' => AgreementStatus::Invalid, 'last_error' => $exception->getMessage()]);

        if (! $wasConnected) {
            return;
        }

        if (! $actor instanceof User) {
            // A person's connection test records its own entry; a job's refusal is recorded here.
            Audit::record(AuditEvent::AgreementInvalidated, $agreement, ['status' => $exception->status, 'error' => $exception->getMessage()], withCorrelationId: true);
        }

        EconomicConnectionChanged::dispatch('invalid');
    }
}
