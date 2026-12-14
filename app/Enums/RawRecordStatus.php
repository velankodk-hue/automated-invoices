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
    /** Arrived while a draft was being created; applied by ApplyPendingUpdate once the draft job finishes. */
    case Deferred = 'deferred';

    /**
     * The import_batches counter this result adds to; null while still pending.
     */
    public function batchCounter(): ?string
    {
        return match ($this) {
            self::Pending => null,
            self::Transformed => 'accepted_count',
            self::Duplicate => 'duplicate_count',
            self::Updated => 'updated_count',
            self::ChangedAfterDraft => 'changed_after_draft_count',
            self::Deferred => 'deferred_count',
            self::Rejected => 'rejected_count',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Transformed => __('Transformed'),
            self::Duplicate => __('Duplicate'),
            self::Updated => __('Updated'),
            self::ChangedAfterDraft => __('Changed after draft'),
            self::Rejected => __('Rejected'),
            self::Deferred => __('Deferred'),
        };
    }
}
