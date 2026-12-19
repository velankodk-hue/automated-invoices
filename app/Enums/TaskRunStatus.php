<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * How a task's last run ended (task_runs.last_status).
 */
enum TaskRunStatus: string
{
    use HasValues;

    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Succeeded => __('Succeeded'),
            self::Failed => __('Failed'),
            self::Skipped => __('Skipped'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Succeeded => Tone::Done,
            self::Failed => Tone::Danger,
            self::Skipped => Tone::Neutral,
        };
    }
}
