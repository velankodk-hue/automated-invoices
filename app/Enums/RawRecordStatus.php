<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * What happened to one received record (raw_records.status).
 */
enum RawRecordStatus: string
{
    use HasValues;

    case Pending = 'pending';
    case Transformed = 'transformed';
    case Duplicate = 'duplicate';
    case Updated = 'updated';
    case ChangedAfterDraft = 'changed_after_draft';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Transformed => __('Transformed'),
            self::Duplicate => __('Duplicate'),
            self::Updated => __('Updated'),
            self::ChangedAfterDraft => __('Changed after draft'),
            self::Rejected => __('Rejected'),
        };
    }
}
