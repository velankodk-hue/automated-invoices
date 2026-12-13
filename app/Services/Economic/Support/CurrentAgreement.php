<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

use App\Models\EconomicAgreement;
use Closure;
use Illuminate\Container\Attributes\Scoped;

/**
 * Holds EconomicAgreement::current() for one request or queued job (scoped, so the container
 * starts each one fresh). Every reference-data read asks for the agreement; without this each
 * read was its own query. EconomicAgreement forgets it whenever the row is saved or deleted.
 *
 * Limits: a mass update (EconomicAgreement::query()->update()) fires no model events, so write
 * the agreement through the model. A long-running process that isn't a queue worker keeps the
 * row it first read; a token revoked meanwhile then fails with 401, it doesn't use wrong data.
 */
#[Scoped]
final class CurrentAgreement
{
    private bool $loaded = false;

    private ?EconomicAgreement $agreement = null;

    /**
     * @param  Closure(): ?EconomicAgreement  $load
     */
    public function get(Closure $load): ?EconomicAgreement
    {
        if (! $this->loaded) {
            $this->agreement = $load();
            $this->loaded = true;
        }

        return $this->agreement;
    }

    public function forget(): void
    {
        $this->loaded = false;
        $this->agreement = null;
    }
}
