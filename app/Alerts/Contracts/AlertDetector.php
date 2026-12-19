<?php

declare(strict_types=1);

namespace App\Alerts\Contracts;

use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;

/**
 * Finds every subject for which one condition holds right now. Reads our own database, cache
 * and queues only (cheap, indexed queries); never calls an external API.
 */
interface AlertDetector
{
    public function condition(): AlertCondition;

    /**
     * @return list<AlertSubject>
     */
    public function detect(): array;
}
