<?php

declare(strict_types=1);

namespace App\Livewire\Invoices;

use App\Actions\Invoicing\MarkDraftChangeReviewed;
use App\Actions\Invoicing\RetryInvoices;
use App\Actions\Invoicing\UpdateDraftInEconomic;
use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Enums\Tone;
use App\Ingestion\Data\BillableItemData;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\ApiLog;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Invoicing\DraftChanges;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One invoice in the bottom sheet (spec §3.4): laid out like the e-conomic invoice, with the
 * draft's links (e-conomic, PDF), what changed after the draft and its actions, the last error
 * and the e-conomic calls made for it. Reads only our database on render.
 *
 * @property-read Invoice $invoice
 * @property-read BillableItemData|null $changedData
 * @property-read list<array{field: string, label: string, old: string, new: string}> $changes
 * @property-read Collection<int, ApiLog> $calls
 */
final class InvoiceSheet extends Component
{
    use DispatchesToasts;

    #[Locked]
    public string $ulid;

    public bool $showReview = false;

    public string $reviewNote = '';

    /** Every request: a role can lose the permission while the sheet is open. */
    public function boot(): void
    {
        $this->authorize(Permission::InvoicesView->value);
    }

    public function mount(string $ulid): void
    {
        $this->ulid = Invoice::normalizeUlid($ulid);
    }

    #[Computed]
    public function invoice(): Invoice
    {
        return Invoice::query()
            ->with([
                'lines' => fn ($query) => $query->orderBy('line_number'),
                'billableItem.sourceClient',
                'billableItem.locations' => fn ($query) => $query->orderBy('sequence'),
                'changeReviewedBy:id,name',
            ])
            ->where('ulid', $this->ulid)
            ->firstOrFail();
    }

    #[Computed]
    public function changedData(): ?BillableItemData
    {
        $invoice = $this->invoice;

        return $invoice->billableItem->changed_after_draft_at === null ? null : app(DraftChanges::class)->latestData($invoice->billableItem);
    }

    /**
     * @return list<array{field: string, label: string, old: string, new: string}>
     */
    #[Computed]
    public function changes(): array
    {
        $data = $this->changedData;

        return $data instanceof BillableItemData ? app(DraftChanges::class)->diff($this->invoice, $data) : [];
    }

    /**
     * @return Collection<int, ApiLog>
     */
    #[Computed]
    public function calls(): Collection
    {
        $invoice = $this->invoice;

        return ApiLog::query()->where('loggable_type', $invoice->getMorphClass())->where('loggable_id', $invoice->id)->latest('id')->limit(20)->get();
    }

    public function canRetry(): bool
    {
        return $this->invoice->status === InvoiceStatus::Failed && Gate::allows(Permission::InvoicesRetry->value);
    }

    public function canReview(): bool
    {
        return $this->invoice->billableItem->changed_after_draft_at !== null && Gate::allows(Permission::InvoicesRetry->value);
    }

    public function canUpdateDraft(): bool
    {
        $data = $this->changedData;

        return $this->canReview() && $data instanceof BillableItemData && app(DraftChanges::class)->canUpdateDraft($this->invoice->billableItem, $data);
    }

    public function retry(RetryInvoices $retryInvoices): void
    {
        $queued = $retryInvoices->handle($this->actor(), [$this->invoice->billable_item_id]);
        $this->changed($queued === [] ? __('Retried, but the hire still has blockers.') : __('Queued for a new draft.'));
    }

    public function openReview(): void
    {
        $this->authorize(Permission::InvoicesRetry->value);
        $this->resetValidation();
        $this->reviewNote = '';
        $this->showReview = true;
    }

    public function markReviewed(MarkDraftChangeReviewed $markReviewed): void
    {
        $markReviewed->handle($this->actor(), $this->invoice, $this->reviewNote);
        $this->showReview = false;
        $this->changed(__('Marked as reviewed.'));
    }

    public function updateDraft(UpdateDraftInEconomic $updateDraft): void
    {
        try {
            $newerChange = $updateDraft->handle($this->actor(), $this->invoice);
        } catch (ValidationException $exception) {
            $this->toastRefusal($exception);

            return;
        }

        $this->changed($newerChange
            ? __('Draft :number updated in e-conomic, but a newer change arrived meanwhile: check it again.', ['number' => $this->invoice->economic_draft_number])
            : __('Draft :number updated in e-conomic.', ['number' => $this->invoice->economic_draft_number]));
    }

    public function render(): View
    {
        return view('livewire.invoices.invoice-sheet');
    }

    private function changed(string $message): void
    {
        unset($this->invoice, $this->changedData, $this->changes, $this->calls);
        $this->dispatch('invoice-updated');
        $this->dispatch('hire-updated');
        $this->toast($message, Tone::Done);
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
