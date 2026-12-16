<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Ingest\RetransformRawRecord;
use App\Enums\ImportBatchStatus;
use App\Enums\Permission;
use App\Enums\RawRecordStatus;
use App\Enums\Tone;
use App\Enums\TripScope;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\EconomicAgreement;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use App\Models\Source;
use App\Services\Invoicing\EconomicInvoiceIndex;
use App\Support\Format;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Imports: every batch received from a source, newest first, with per-record results in a
 * bottom sheet. Rejected records that failed on data can be transformed again (items.edit).
 */
final class Imports extends Component
{
    use DispatchesToasts;
    use WithPagination;

    public const int PER_PAGE = 25;

    public const int RECORDS_PER_PAGE = 50;

    #[Url(as: 'source', except: '')]
    public string $sourceFilter = '';

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'batch', except: '')]
    public string $selectedBatch = '';

    public bool $showSheet = false;

    /**
     * The route checks this too; repeating it keeps the component safe wherever it is mounted.
     */
    public function mount(): void
    {
        $this->authorize(Permission::ItemsView->value);

        $this->statusFilter = ImportBatchStatus::tryFrom($this->statusFilter) instanceof ImportBatchStatus ? $this->statusFilter : '';

        if ($this->selectedBatch !== '') {
            $this->openBatch($this->selectedBatch);
        }
    }

    public function updatedSourceFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openBatch(string $ulid): void
    {
        $this->authorize(Permission::ItemsView->value);
        $ulid = ImportBatch::normalizeUlid($ulid);

        if (! ImportBatch::query()->where('ulid', $ulid)->exists()) {
            $this->closeSheet();

            return;
        }

        $this->selectedBatch = $ulid;
        $this->showSheet = true;
        $this->resetPage('records');
        unset($this->batch);
    }

    public function updatedShowSheet(bool $open): void
    {
        if (! $open) {
            $this->closeSheet();
        }
    }

    public function retransform(int $rawRecordId, RetransformRawRecord $retransformRawRecord): void
    {
        $this->authorize(Permission::ItemsEdit->value);

        $record = RawRecord::query()
            ->whereKey($rawRecordId)
            ->whereHas('importBatch', fn (Builder $query) => $query->where('ulid', $this->selectedBatch))
            ->firstOrFail();

        $status = $retransformRawRecord->handle($record);

        unset($this->batch);
        $this->toast(__('Transformed again: :result.', ['result' => $status->label()]), $status === RawRecordStatus::Rejected ? Tone::Attention : Tone::Done);
    }

    /**
     * @return LengthAwarePaginator<int, ImportBatch>
     */
    #[Computed]
    public function batches(): LengthAwarePaginator
    {
        return ImportBatch::query()
            ->with('source:id,key,name,default_currency')
            ->when($this->sourceFilter !== '', fn (Builder $query) => $query->whereHas('source', fn (Builder $query) => $query->where('key', $this->sourceFilter)))
            ->when(ImportBatchStatus::tryFrom($this->statusFilter), fn (Builder $query, ImportBatchStatus $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    #[Computed]
    public function batch(): ?ImportBatch
    {
        return $this->selectedBatch === ''
            ? null
            : ImportBatch::query()->with(['source:id,key,name,default_currency', 'creator:id,name'])->where('ulid', $this->selectedBatch)->first();
    }

    /**
     * The selected batch's records, in the order they arrived; the payload stays unloaded.
     *
     * @return LengthAwarePaginator<int, RawRecord>
     */
    #[Computed]
    public function records(): LengthAwarePaginator
    {
        return RawRecord::query()
            ->with('billableItem:id,trip_scope,trip_scope_resolved_at')
            ->select(['id', 'import_batch_id', 'batch_index', 'external_ref', 'status', 'reason_code', 'errors', 'received_at', 'billable_item_id'])
            ->where('import_batch_id', $this->batch()->id ?? 0)
            ->orderBy('id')
            ->paginate(self::RECORDS_PER_PAGE, pageName: 'records');
    }

    /**
     * @return Collection<int, Source>
     */
    #[Computed]
    public function sources(): Collection
    {
        return Source::query()->orderBy('name')->get(['id', 'key', 'name']);
    }

    public static function statusTone(ImportBatchStatus $status): Tone
    {
        return match ($status) {
            ImportBatchStatus::Completed => Tone::Done,
            ImportBatchStatus::CompletedWithErrors => Tone::Attention,
            ImportBatchStatus::Failed => Tone::Danger,
            ImportBatchStatus::Processing => Tone::Queued,
        };
    }

    /**
     * A batch from ingest:replay or an older run has no window: shown as empty, never half.
     */
    public static function windowLabel(ImportBatch $batch): string
    {
        if (! $batch->window_start instanceof CarbonInterface || ! $batch->window_end instanceof CarbonInterface) {
            return Format::EMPTY;
        }

        return Format::date($batch->window_start).' – '.Format::date($batch->window_end);
    }

    /** The x-ui.scope-chip value for a trip scope. */
    public static function scopeChip(TripScope $scope): string
    {
        return match ($scope) {
            TripScope::Domestic => 'dk',
            TripScope::International => 'intl',
            TripScope::Unresolved => 'unknown',
        };
    }

    public static function recordTone(RawRecord $record): Tone
    {
        return match ($record->status) {
            RawRecordStatus::Transformed, RawRecordStatus::Updated => Tone::Done,
            RawRecordStatus::Rejected => $record->reason_code?->isDataError() === false ? Tone::Neutral : Tone::Danger,
            RawRecordStatus::ChangedAfterDraft, RawRecordStatus::Deferred => Tone::Attention,
            RawRecordStatus::Pending => Tone::Queued,
            RawRecordStatus::Duplicate => Tone::Neutral,
        };
    }

    /**
     * The duplicate-check index of e-conomic invoices: progress of a run, or the last one.
     * Null while no source is inside its duplicate-check window.
     *
     * @return array{running: bool, fetched: int, total: int, finished_at: string|null, last_count: int|null, last_seconds: int|null}|null
     */
    #[Computed]
    public function invoiceIndex(): ?array
    {
        $index = app(EconomicInvoiceIndex::class);
        $agreement = EconomicAgreement::current();

        if (! $agreement instanceof EconomicAgreement || $index->windowStart() === null) {
            return null;
        }

        $state = $index->state($agreement);

        return array_intersect_key($state, array_flip(['running', 'fetched', 'total', 'finished_at', 'last_count', 'last_seconds']));
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.pages.imports', [
            'statuses' => collect(ImportBatchStatus::cases())->mapWithKeys(fn (ImportBatchStatus $status): array => [$status->value => $status->label()])->all(),
        ])->title(__('Imports'));
    }

    private function closeSheet(): void
    {
        $this->showSheet = false;
        $this->selectedBatch = '';
        unset($this->batch);
    }
}
