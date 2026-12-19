<?php

declare(strict_types=1);

namespace App\Actions\Invoicing;

use App\Enums\AuditEvent;
use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Models\BillableItem;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Invoicing\DraftChanges;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * "Mark reviewed": a person has seen what the source changed after the draft (and fixed the
 * draft in e-conomic if needed). The flag goes; the note and the change are audited. The draft
 * and the hire's data stay as they were.
 */
final readonly class MarkDraftChangeReviewed
{
    public function __construct(private DraftChanges $changes) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, Invoice $invoice, string $note): void
    {
        Gate::forUser($actor)->authorize(Permission::InvoicesRetry->value);

        $note = trim($note);
        Validator::make(['note' => $note], ['note' => ['required', 'string', 'max:1000']])->validate();

        // The same lock as "Update draft in e-conomic": a review can't land in the middle of a PUT.
        $lock = Cache::lock('draft-invoice:'.$invoice->billable_item_id, CreateDraftInvoice::LOCK_SECONDS);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['note' => __('This draft is being worked on right now. Try again in a minute.')]);
        }

        try {
            $this->review($actor, $invoice->refresh(), $note);
        } finally {
            $lock->release();
        }
    }

    private function review(User $actor, Invoice $invoice, string $note): void
    {
        if ($invoice->status !== InvoiceStatus::DraftCreated) {
            throw ValidationException::withMessages(['note' => __('Nothing changed after this draft, or someone reviewed it already.')]);
        }

        $diff = $this->changes->diff($invoice);

        DB::transaction(function () use ($actor, $invoice, $note, $diff): void {
            $item = BillableItem::query()->lockForUpdate()->findOrFail($invoice->billable_item_id);

            if ($item->changed_after_draft_at === null) {
                throw ValidationException::withMessages(['note' => __('Nothing changed after this draft, or someone reviewed it already.')]);
            }

            $item->forceFill(['changed_after_draft_at' => null])->save();
            $invoice->forceFill([
                'change_reviewed_at' => CarbonImmutable::now(),
                'change_reviewed_by' => $actor->id,
                'change_review_note' => $note,
            ])->save();

            Audit::record(AuditEvent::DraftChangeReviewed, $item, [
                'invoice' => $invoice->ulid,
                'draft_number' => $invoice->economic_draft_number,
                'note' => $note,
                'changes' => DraftChanges::summary($diff),
            ], $actor);
        });
    }
}
