<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Invoicing\RetryInvoices;
use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Enums\Tone;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Invoices (spec §3.4): the drafts created in e-conomic and the ones that failed, plus the
 * drafts that need a look (changed after draft, total mismatch, unexpected VAT). The selected
 * invoice opens in the sheet (?invoice=<ulid>). Nothing here calls e-conomic on render.
 *
 * @property-read LengthAwarePaginator<int, Invoice> $invoices
 * @property-read array<string, int> $counts
 * @property-read list<string> $currencies
 * @property-read string|null $selectedRef
 */
final class Invoices extends Component
{
    use DispatchesToasts;
    use WithPagination;

    public const int PER_PAGE = 50;

    public const array TABS = ['draft', 'failed', 'changed', 'mismatch', 'vat'];

    #[Url]
    public string $tab = 'draft';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $currency = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(as: 'invoice', except: '')]
    public string $selectedInvoice = '';

    public bool $showSheet = false;

    /** @var list<string> invoice ulids */
    public array $selected = [];

    public bool $selectAll = false;

    /**
     * The route checks this too; repeating it keeps the component safe wherever it is mounted.
     */
    public function mount(): void
    {
        $this->authorize(Permission::InvoicesView->value);

        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'draft';
        $this->from = $this->validDate($this->from);
        $this->to = $this->validDate($this->to);

        if ($this->selectedInvoice !== '') {
            $this->openInvoice($this->selectedInvoice);
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'draft';
        $this->reset('selected', 'selectAll');
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'currency', 'from', 'to'], true)) {
            $this->from = $this->validDate($this->from);
            $this->to = $this->validDate($this->to);
            $this->reset('selected', 'selectAll');
            $this->resetPage();
        }
    }

    public function updatedSelectAll(bool $value): void
    {
        $this->selected = $value ? array_values(array_map(strval(...), array_map(static fn (Invoice $invoice): string => $invoice->ulid, $this->invoices->items()))) : [];
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'currency', 'from', 'to', 'selected', 'selectAll');
        $this->resetPage();
    }

    public function openInvoice(string $ulid): void
    {
        $ulid = Invoice::normalizeUlid($ulid);

        if (! Invoice::query()->where('ulid', $ulid)->exists()) {
            $this->closeSheet();

            return;
        }

        $this->selectedInvoice = $ulid;
        $this->showSheet = true;
        unset($this->selectedRef);
    }

    public function updatedShowSheet(bool $open): void
    {
        if (! $open) {
            $this->closeSheet();
        }
    }

    #[On('invoice-updated')]
    public function refreshList(): void
    {
        unset($this->invoices, $this->counts);
    }

    /** Retry for the selected failed invoices' hires. */
    public function retrySelected(RetryInvoices $retryInvoices): void
    {
        $this->authorize(Permission::InvoicesRetry->value);

        $itemIds = array_values(array_map(intval(...), Invoice::query()->whereIn('ulid', $this->selected)->pluck('billable_item_id')->all()));

        if ($itemIds === []) {
            $this->toast(__('Select the invoices to retry first.'), Tone::Attention);

            return;
        }

        $queued = $retryInvoices->handle($this->actor(), $itemIds);
        $this->reset('selected', 'selectAll');
        $this->refreshList();
        $this->toast(trans_choice(':count hire queued for a new draft.|:count hires queued for a new draft.', count($queued), ['count' => count($queued)]));
    }

    /**
     * @return LengthAwarePaginator<int, Invoice>
     */
    #[Computed]
    public function invoices(): LengthAwarePaginator
    {
        return $this->filtered()
            ->tap(fn (Builder $query) => $this->applyTab($query, $this->tab))
            ->with(['billableItem:id,ulid,external_ref,changed_after_draft_at'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Invoices per tab with the filters applied.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        $row = $this->filtered()
            ->toBase()
            ->leftJoin('billable_items', 'billable_items.id', '=', 'invoices.billable_item_id')
            ->selectRaw('sum(invoices.status = ?) as draft', [InvoiceStatus::DraftCreated->value])
            ->selectRaw('sum(invoices.status = ?) as failed', [InvoiceStatus::Failed->value])
            ->selectRaw('sum(invoices.status = ? and billable_items.changed_after_draft_at is not null) as changed', [InvoiceStatus::DraftCreated->value])
            ->selectRaw('sum(invoices.total_mismatch_at is not null) as mismatch')
            ->selectRaw('sum(invoices.vat_unexpected_at is not null) as vat')
            ->first();

        return array_combine(self::TABS, array_map(static fn (string $tab): int => (int) ($row->{$tab} ?? 0), self::TABS));
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function currencies(): array
    {
        return array_values(array_map(strval(...), Invoice::query()->distinct()->orderBy('currency')->pluck('currency')->all()));
    }

    #[Computed]
    public function selectedRef(): ?string
    {
        $reference = Invoice::query()->where('ulid', $this->selectedInvoice)->value('reference');

        return is_string($reference) ? $reference : null;
    }

    public static function statusTone(InvoiceStatus $status): Tone
    {
        return match ($status) {
            InvoiceStatus::DraftCreated => Tone::Done,
            InvoiceStatus::Failed => Tone::Danger,
            InvoiceStatus::Creating, InvoiceStatus::Pending => Tone::Queued,
        };
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.pages.invoices', [
            'tabs' => [
                'draft' => __('Draft created'),
                'failed' => __('Failed'),
                'changed' => __('Changed after draft'),
                'mismatch' => __('Total mismatch'),
                'vat' => __('Unexpected VAT'),
            ],
        ])->title(__('Invoices'));
    }

    /**
     * Search, currency and date filters (the tabs come on top).
     *
     * @return Builder<Invoice>
     */
    private function filtered(): Builder
    {
        $search = trim($this->search);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return Invoice::query()
            ->when($this->currency !== '', fn (Builder $query) => $query->where('invoices.currency', $this->currency))
            ->when($this->from !== '', fn (Builder $query) => $query->where('invoices.invoice_date', '>=', $this->from))
            ->when($this->to !== '', fn (Builder $query) => $query->where('invoices.invoice_date', '<=', $this->to))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $where) => $where
                ->whereLike('invoices.reference', mb_strtoupper($like))
                ->orWhereLike('invoices.recipient_name', $like)
                ->orWhereLike('invoices.customer_name', $like)
                ->when(ctype_digit($search), fn (Builder $number) => $number
                    ->orWhere('invoices.economic_draft_number', (int) $search)
                    ->orWhere('invoices.economic_customer_number', (int) $search))));
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    private function applyTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'failed' => $query->where('status', InvoiceStatus::Failed),
            'changed' => $query->where('status', InvoiceStatus::DraftCreated)->whereHas('billableItem', fn (Builder $item) => $item->whereNotNull('changed_after_draft_at')),
            'mismatch' => $query->whereNotNull('total_mismatch_at'),
            'vat' => $query->whereNotNull('vat_unexpected_at'),
            default => $query->where('status', InvoiceStatus::DraftCreated),
        };
    }

    private function validDate(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : '';
    }

    private function closeSheet(): void
    {
        $this->selectedInvoice = '';
        $this->showSheet = false;
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
