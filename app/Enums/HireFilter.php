<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The status filter pills on the Hires list. The default view is "Needs attention".
 * Phase 3 maps these to item statuses.
 */
enum HireFilter: string
{
    case All = 'all';
    case NeedsAttention = 'attention';
    case Queued = 'queued';
    case DraftCreated = 'draft';
    case Failed = 'failed';
    case Excluded = 'excluded';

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
