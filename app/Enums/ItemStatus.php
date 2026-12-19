<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Lifecycle of a billable item (billable_items.status, docs/database-schema.md §4).
 * Change a status only through BillableItem::transitionTo(), which enforces these rules
 * atomically. "Changed after draft" is a flag, not a status.
 */
enum ItemStatus: string
{
    use HasValues;

    case Received = 'received';
    case Blocked = 'blocked';
    case Queued = 'queued';
    case CreatingDraft = 'creating_draft';
    case DraftCreated = 'draft_created';
    case Failed = 'failed';
    case Excluded = 'excluded';

    public function label(): string
    {
        return match ($this) {
            self::Received => __('Received'),
            self::Blocked => __('Blocked'),
            self::Queued => __('Queued'),
            self::CreatingDraft => __('Creating draft'),
            self::DraftCreated => __('Draft created'),
            self::Failed => __('Failed'),
            self::Excluded => __('Excluded'),
        };
    }

    /**
     * Beyond the schema diagram: received → queued (zero blockers), creating_draft → blocked
     * (a fixable e-conomic error), failed → blocked (a re-check finds a blocker), queued →
     * excluded, and excluded → received so a mistaken exclusion can be undone (the next
     * re-check then decides blocked or queued). A created draft is final.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            // → failed: a hire that failed before has no blockers now, but only a person may retry it.
            self::Received => [self::Blocked, self::Queued, self::Excluded, self::Failed],
            self::Blocked => [self::Queued, self::Excluded, self::Failed],
            // queued → blocked: the source changed the data and it now has violations.
            // → received: back to waiting while its duplicate check is pending (window set later).
            self::Queued => [self::CreatingDraft, self::Blocked, self::Excluded, self::Received],
            // Back to queued only when e-conomic refused the token: the attempt never counted.
            self::CreatingDraft => [self::DraftCreated, self::Failed, self::Blocked, self::Queued],
            self::Failed => [self::Queued, self::Blocked, self::Excluded],
            self::Excluded => [self::Received],
            self::DraftCreated => [],
        };
    }

    /** A draft is being built or exists: the hire's data and decisions are fixed. */
    public function hasDraft(): bool
    {
        return $this === self::CreatingDraft || $this === self::DraftCreated;
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }
}
