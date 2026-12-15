<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The status filter pills on the Hires list. The default view is "Needs attention". "Changed
 * after draft" is a flag, not a status.
 */
enum HireFilter: string
{
    case All = 'all';
    case NeedsAttention = 'attention';
    case Queued = 'queued';
    case DraftCreated = 'draft';
    case Failed = 'failed';
    case Excluded = 'excluded';
    case ChangedAfterDraft = 'changed';

    public static function default(): self
    {
        return self::NeedsAttention;
    }

    public function label(): string
    {
        return match ($this) {
            self::All => __('All'),
            self::NeedsAttention => __('Needs attention'),
            self::Queued => __('Queued'),
            self::DraftCreated => __('Draft created'),
            self::Failed => __('Failed'),
            self::Excluded => __('Excluded'),
            self::ChangedAfterDraft => __('Changed after draft'),
        };
    }

    /** The item status the pill shows; null for All and for the changed-after-draft flag. */
    public function status(): ?ItemStatus
    {
        return match ($this) {
            self::NeedsAttention => ItemStatus::Blocked,
            self::Queued => ItemStatus::Queued,
            self::DraftCreated => ItemStatus::DraftCreated,
            self::Failed => ItemStatus::Failed,
            self::Excluded => ItemStatus::Excluded,
            self::All, self::ChangedAfterDraft => null,
        };
    }

    /**
     * Only the to-do list shows its count as an amber badge.
     */
    public function highlightsCount(): bool
    {
        return $this === self::NeedsAttention;
    }
}
