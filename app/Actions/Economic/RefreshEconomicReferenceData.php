<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Enums\Permission;
use App\Jobs\RefreshAgreementCurrenciesJob;
use App\Models\User;
use App\Services\Economic\EconomicReferenceData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * "Refresh from e-conomic": forget the cached reference lists and fetch the agreement's
 * currencies again (queued; they are stored for the currency rule).
 */
final readonly class RefreshEconomicReferenceData
{
    public function __construct(private EconomicReferenceData $referenceData) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor): void
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        $this->referenceData->refresh();
        RefreshAgreementCurrenciesJob::dispatch();
    }
}
