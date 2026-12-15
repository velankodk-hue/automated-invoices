<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Economic\RefreshAgreementCurrencies;
use App\Models\EconomicAgreement;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;

/**
 * The daily refresh of the agreement's currencies; does nothing while disconnected.
 */
#[Tries(3)]
final class RefreshAgreementCurrenciesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('economic');
    }

    public function handle(RefreshAgreementCurrencies $refresh): void
    {
        $agreement = EconomicAgreement::current();

        if ($agreement?->isConnected() === true) {
            $refresh->handle($agreement);
        }
    }
}
