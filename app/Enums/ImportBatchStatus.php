<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Lifecycle of one import (import_batches.status).
 */
enum ImportBatchStatus: string
{
    use HasValues;

    case Processing = 'processing';
    case Completed = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Processing => __('Processing'),
            self::Completed => __('Completed'),
            self::CompletedWithErrors => __('Completed with errors'),
            self::Failed => __('Failed'),
        };
    }
}
