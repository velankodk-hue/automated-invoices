<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Blockers\RecordMerchantChargeDecision;
use App\Enums\Permission;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\BillableItem;
use App\Models\MerchantChargeDecision;
use App\Models\Source;
use App\Models\User;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Payment links (spec §3.3): the register of which hires were paid by payment link, and a form
 * to record an answer by source + hire ref, also before the hire is imported. The pipeline
 * links the answer to the hire when it arrives; rule 10 looks it up by (source, ref).
 *
 * @property-read Collection<int, Source> $sources
 */
final class PaymentLinks extends Component
{
    use DispatchesToasts;
    use WithPagination;

    public const int PER_PAGE = 25;

    #[Url(except: '')]
    public string $search = '';

    public bool $showForm = false;

    public string $formSource = '';

    public string $formRef = '';

    public string $formAnswer = '';

    public string $formLinkSentOn = '';

    public string $formNote = '';

    /**
     * The route checks this too; repeating it keeps the component safe wherever it is mounted.
     */
    public function mount(): void
    {
        $this->authorize(Permission::BlockersResolveMerchantCharge->value);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openForm(?int $decisionId = null): void
    {
        $this->authorize(Permission::BlockersResolveMerchantCharge->value);
        $this->resetValidation();
        $decision = $decisionId === null ? null : MerchantChargeDecision::query()->with('source:id,key')->find($decisionId);

        $this->formSource = $decision->source->key ?? ($this->sources->count() === 1 ? (string) $this->sources->first()?->key : '');
        $this->formRef = $decision->external_ref ?? '';
        $this->formAnswer = $decision === null ? '' : ($decision->applies ? 'yes' : 'no');
        $this->formLinkSentOn = $decision?->payment_link_sent_at?->toDateString() ?? '';
        $this->formNote = $decision->note ?? '';
        $this->showForm = true;
    }

    public function save(RecordMerchantChargeDecision $recordDecision): void
    {
        $this->validate([
            'formSource' => ['required', 'string'],
            'formAnswer' => ['required', 'in:yes,no'],
        ], [
            'formSource.required' => __('Choose the source.'),
            'formAnswer.required' => __('Answer Yes or No.'),
        ]);

        $source = Source::query()->where('key', $this->formSource)->first();

        if (! $source instanceof Source) {
            throw ValidationException::withMessages(['formSource' => __('Choose the source.')]);
        }

        $decision = $recordDecision->handle($this->actor(), $source, $this->formRef, $this->formAnswer === 'yes', $this->formLinkSentOn, $this->formNote);

        $this->showForm = false;
        unset($this->decisions);
        $this->toast($decision->billable_item_id === null
            ? __('Saved. It applies when :ref is imported.', ['ref' => $decision->external_ref])
            : __('Saved for :ref.', ['ref' => $decision->external_ref]));
    }

    /**
     * @return LengthAwarePaginator<int, MerchantChargeDecision>
     */
    #[Computed]
    public function decisions(): LengthAwarePaginator
    {
        $search = strtoupper(trim($this->search));

        return MerchantChargeDecision::query()
            ->with([
                'source:id,name',
                'decider:id,name',
                'billableItem:id,ulid,source_client_id,amount_minor,currency,status',
                'billableItem.sourceClient:id,name,external_code',
            ])
            ->when($search !== '', fn (Builder $query) => $query->whereLike('external_ref', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%'))
            ->latest('decided_at')
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * @return Collection<int, Source>
     */
    #[Computed]
    public function sources(): Collection
    {
        return Source::query()->orderBy('name')->get(['id', 'key', 'name']);
    }

    /** The charge a Yes adds for an imported hire; null before import or without an amount. */
    public static function charge(MerchantChargeDecision $decision): ?int
    {
        $amount = $decision->billableItem?->amount_minor;

        return $decision->applies && $amount !== null ? Money::percentageOfMinor($amount, $decision->rate_bps) : null;
    }

    public static function isLocked(MerchantChargeDecision $decision): bool
    {
        return $decision->billableItem instanceof BillableItem && $decision->billableItem->status->hasDraft();
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.pages.payment-links')->title(__('Payment links'));
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
