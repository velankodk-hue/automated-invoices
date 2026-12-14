<?php

declare(strict_types=1);

namespace App\Ingestion\Contracts;

/**
 * A transformer that knows every status its source can report, for the importable
 * statuses setting.
 */
interface ListsSourceStatuses
{
    /**
     * @return list<string>
     */
    public function statuses(): array;
}
