<?php

declare(strict_types=1);

namespace App\Livewire\Hires;

use App\Actions\Blockers\OverrideBlocker;
use App\Actions\Blockers\RecordMerchantChargeDecision;
use App\Actions\Clients\UpdateSourceClientFlags;
use App\Actions\Customers\RequestCustomerLookup;
use App\Actions\Duplicates\RequestDuplicateCheck;
use App\Actions\Invoicing\BuildInvoiceLines;
use App\Actions\Invoicing\CreateDraftsNow;
use App\Actions\Invoicing\RetryInvoices;
use App\Actions\Items\ExcludeItem;
use App\Actions\Items\RecheckItems;
use App\Actions\Items\SetAdhocRecipient;
use App\Actions\Items\SetLocationCountry;
use App\Actions\Items\UnexcludeItem;
use App\Blockers\BlockerEngine;
use App\Enums\BlockerKind;
use App\Enums\BlockerType;
use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Enums\Tone;
use App\Exceptions\InvoiceNotBuildable;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\ApiLog;
use App\Models\BillableItem;
use App\Models\Invoice;
use App\Models\ItemBlocker;
use App\Models\ItemLocation;
use App\Models\MerchantChargeDecision;
use App\Models\RawRecord;
use App\Models\User;
use App\Services\Invoicing\Data\DraftLines;
use App\Services\Invoicing\Data\PostalAddress;
use App\Settings\InvoicingSettings;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

/**
 * One hire in the bottom sheet (spec §3.2): its blockers first, with a fix for each the user
 * may resolve; then tabs. Every fix goes through an Action (authorize, validate, audit), which
 * checks this hire again at once; the list is told to refresh.
 *
 * @property-read BillableItem $item
 * @property-read MerchantChargeDecision|null $decision
 * @property-read Collection<int, ItemBlocker> $blockers
 * @property-read array<string, ItemBlocker> $blockedFields
 * @property-read DraftLines|InvoiceNotBuildable $preview
 */
final class HireSheet extends Component
{
    use DispatchesToasts;

    public const array TABS = ['hire', 'client', 'chauffeur', 'pricing', 'preview', 'history'];

    /** CDS report fields shown in the Pricing tab, keyed by field, valued by label key. */
    public const array PRICE_PARTS = [
        'timeRevenue' => 'Time',
        'distanceRevenue' => 'Distance',
        'fixedRevenue' => 'Fixed price',
        'waitingRevenue' => 'Waiting',
        'expenseRevenue' => 'Expenses',
        'parkingRevenue' => 'Parking',
        'gratuityRevenue' => 'Gratuity',
        'ftdwRevenue' => 'Flight delay',
        'discountValue' => 'Discount',
        'fullRevenue' => 'Total excl. tax',
        'taxValue' => 'Tax',
        'fullRevenueIncTax' => 'Total incl. tax',
    ];

    #[Locked]
    public string $ulid;

    #[Url(as: 'tab', except: 'hire')]
    public string $tab = 'hire';

    public bool $showCountry = false;

    #[Locked]
    public ?int $countryLocationId = null;

    public string $countryCode = '';

    public bool $rememberForAddress = true;

    public bool $showMerchant = false;

    public string $merchantAnswer = '';

    public string $merchantLinkSentOn = '';

    public string $merchantNote = '';

    public bool $showRecipient = false;

    public string $recipientName = '';

    public string $recipientStreet = '';

    public string $recipientZip = '';

    public string $recipientCity = '';

    public string $recipientCountryCode = '';

    public bool $showExclude = false;

    public string $excludeReason = '';

    public bool $showOverride = false;

    #[Locked]
    public ?int $overrideBlockerId = null;

    public string $overrideNote = '';

    public bool $showExcludeClient = false;

    /** Every request, not only the first: a role can lose the permission while the sheet is open. */
    public function boot(): void
    {
        $this->authorize(Permission::ItemsView->value);
    }

    public function mount(string $ulid): void
    {
        $this->ulid = BillableItem::normalizeUlid($ulid);
        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'hire';
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'hire';
    }

    #[Computed]
    public function item(): BillableItem
    {
        return BillableItem::query()
            ->with([
                'source',
                'sourceClient.activeMapping',
                'locations' => fn ($query) => $query->orderBy('sequence'),
                'openBlockers',
                'excludedBy:id,name',
                'invoice.lines' => fn ($query) => $query->orderBy('line_number'),
            ])
            ->where('ulid', $this->ulid)
            ->firstOrFail();
    }

    #[Computed]
    public function decision(): ?MerchantChargeDecision
    {
        $item = $this->item;

        return MerchantChargeDecision::query()->with('decider:id,name')->where('source_id', $item->source_id)->where('external_ref', $item->external_ref)->first();
    }

    /**
     * Open blockers in the sheet's order: System → Customer → Product → Pricing → Amount.
     *
     * @return Collection<int, ItemBlocker>
     */
    #[Computed]
    public function blockers(): Collection
    {
        return $this->item->openBlockers->sortBy(static fn (ItemBlocker $blocker): int => $blocker->type->severity())->values();
    }

    /**
     * Field paths the open blockers point at, for highlighting.
     *
     * @return array<string, ItemBlocker>
     */
    #[Computed]
    public function blockedFields(): array
    {
        return $this->blockers->filter(static fn (ItemBlocker $blocker): bool => $blocker->field !== null)->keyBy('field')->all();
    }

    #[Computed]
    public function preview(): DraftLines|InvoiceNotBuildable
    {
        try {
            return app(BuildInvoiceLines::class)->handle($this->item);
        } catch (InvoiceNotBuildable $exception) {
            return $exception;
        }
    }

    /**
     * The History tab, loaded only when it is open.
     *
     * @return array{activity: Collection<int, Activity>, blockers: Collection<int, ItemBlocker>, records: Collection<int, RawRecord>, calls: Collection<int, ApiLog>}
     */
    #[Computed]
    public function history(): array
    {
        $item = $this->item;
        $decisionId = $this->decision?->id;

        return [
            'activity' => Activity::query()
                ->with('causer')
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $own) => $own->where('subject_type', $item->getMorphClass())->where('subject_id', $item->id))
                    ->when($decisionId !== null, fn (Builder $decision) => $decision->orWhere(fn (Builder $own) => $own->where('subject_type', (new MerchantChargeDecision)->getMorphClass())->where('subject_id', $decisionId))))
                ->latest('id')
                ->limit(50)
                ->get(),
            'blockers' => ItemBlocker::query()->with('resolver:id,name')->where('billable_item_id', $item->id)->latest('id')->limit(50)->get(),
            'records' => RawRecord::query()->with('importBatch:id,ulid,started_at')->where('billable_item_id', $item->id)->latest('id')->limit(20)->get(['id', 'import_batch_id', 'status', 'reason_code', 'received_at', 'transformer_version']),
            'calls' => ApiLog::query()
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $own) => $own->where('loggable_type', $item->getMorphClass())->where('loggable_id', $item->id))
                    ->when($item->invoice instanceof Invoice, fn (Builder $invoice) => $invoice->orWhere(fn (Builder $own) => $own->where('loggable_type', (new Invoice)->getMorphClass())->where('loggable_id', $item->invoice?->id))))
                ->latest('id')
                ->limit(20)
                ->get(),
        ];
    }

    /**
     * What fixes a blocker here: a button (method to call), a link, or nothing yet.
     *
     * @return array{label: string, call?: string, href?: string}|null
     */
    public function fixFor(ItemBlocker $blocker): ?array
    {
        $linkCall = "\$dispatch('link-customer', { clientId: ".$this->item->source_client_id.' })';

        if ($blocker->type === BlockerType::CustomerInvalidInEconomic) {
            return ['label' => __('Relink'), 'call' => $linkCall];
        }

        if ($blocker->type === BlockerType::EconomicRejected) {
            return ['label' => __('Retry'), 'call' => 'retry'];
        }

        if ($blocker->kind === BlockerKind::Raised) {
            return ['label' => __('Override'), 'call' => 'openOverride('.$blocker->id.')'];
        }

        $locationId = is_array($blocker->context) && is_int($blocker->context['location_id'] ?? null) ? $blocker->context['location_id'] : null;

        return match ($blocker->type) {
            BlockerType::TripScopeUnresolved => $locationId === null ? null : ['label' => __('Choose country'), 'call' => 'openCountry('.$locationId.')'],
            BlockerType::CustomerNotLinked => ['label' => __('Link customer'), 'call' => $linkCall],
            BlockerType::MerchantChargeUnanswered => ['label' => __('Answer'), 'call' => 'openMerchant'],
            BlockerType::AdhocRecipientMissing => ['label' => __('Enter recipient'), 'call' => 'openRecipient'],
            BlockerType::AmountInvalid, BlockerType::BeforeCutOver, BlockerType::StatusNotImportable => ['label' => __('Exclude'), 'call' => 'openExclude'],
            BlockerType::EconomicConnectionFailed, BlockerType::CurrencyNotEnabled => ['label' => __('Open settings'), 'href' => route('settings', ['tab' => 'economic'])],
            BlockerType::SettingsIncomplete => ['label' => __('Open settings'), 'href' => route('settings', ['tab' => 'invoicing'])],
            default => null,
        };
    }

    /** Whether the current user may use the blocker's fix; raised blockers need a super admin. */
    public function canFix(ItemBlocker $blocker): bool
    {
        // Relinking is the fix for rule 11 and Retry the fix for rule 13, so they need their own
        // permission, not a super admin.
        if ($blocker->kind === BlockerKind::Raised && ! in_array($blocker->type, [BlockerType::CustomerInvalidInEconomic, BlockerType::EconomicRejected], true)) {
            return $this->actor()->isSuperAdmin();
        }

        return Gate::allows($blocker->type->permission()->value);
    }

    /** Inside the source's duplicate-check window and not checked yet: the engine waits for it. */
    public function duplicateCheckPending(): bool
    {
        $item = $this->item;

        return $item->duplicate_checked_at === null && $item->source->coversDuplicateCheck($item);
    }

    /** "Check again" for the duplicate check: in the window or with a match, and no draft yet. */
    public function canCheckDuplicateAgain(): bool
    {
        $item = $this->item;

        return ! $item->status->hasDraft()
            && $item->status !== ItemStatus::Excluded
            && ($item->source->duplicate_check_until !== null || $this->blockers->contains('type', BlockerType::PossibleDuplicateInvoice))
            && Gate::allows(Permission::ItemsExclude->value);
    }

    public function checkDuplicateAgain(RequestDuplicateCheck $requestDuplicateCheck): void
    {
        try {
            $requestDuplicateCheck->handle($this->actor(), $this->item);
        } catch (ValidationException $exception) {
            $this->toastRefusal($exception);

            return;
        }

        $this->toast(__('Duplicate check queued. The hire updates when it is done.'));
    }

    public function searchCustomersAgain(RequestCustomerLookup $requestCustomerLookup): void
    {
        try {
            $queued = $requestCustomerLookup->handle($this->actor(), $this->item->sourceClient);
        } catch (ValidationException $exception) {
            $this->toastRefusal($exception);

            return;
        }

        $this->toast($queued > 0 ? __('Customer lookup queued. Suggestions appear when it is done.') : __('This client needs no lookup.'));
    }

    /** A client was linked in the customer modal: this hire is checked now if it is that client's. */
    #[On('client-linked')]
    public function clientLinked(int $clientId, BlockerEngine $engine): void
    {
        if ($this->item->source_client_id !== $clientId) {
            return;
        }

        // A link is no fix on this hire alone, so a failed hire stays for a person to retry.
        $engine->evaluate([$this->item->id]);
        unset($this->item, $this->decision, $this->blockers, $this->blockedFields, $this->preview, $this->history);
        $this->dispatch('hire-updated');
    }

    public function recheck(RecheckItems $recheckItems): void
    {
        $recheckItems->handle($this->actor(), [$this->item->id]);
        $this->changed(__('Checked again.'));
    }

    public function openCountry(int $locationId): void
    {
        $this->authorize(BlockerType::TripScopeUnresolved->permission()->value);
        $location = $this->item->locations->firstWhere('id', $locationId);

        if (! $location instanceof ItemLocation || $location->is_placeholder) {
            return;
        }

        $this->resetValidation();
        $this->countryLocationId = $location->id;
        $this->countryCode = $location->country_code ?? '';
        $this->rememberForAddress = true;
        $this->showCountry = true;
    }

    public function saveCountry(SetLocationCountry $setLocationCountry): void
    {
        $location = $this->item->locations->firstWhere('id', $this->countryLocationId);

        if (! $location instanceof ItemLocation) {
            $this->showCountry = false;

            return;
        }

        $others = $setLocationCountry->handle($this->actor(), $location, $this->countryCode, $this->rememberForAddress);
        $this->showCountry = false;
        $this->changed($this->rememberForAddress
            ? trans_choice('Country saved for the address. :count other hire will be checked again.|Country saved for the address. :count other hires will be checked again.', max(0, $others - 1), ['count' => max(0, $others - 1)])
            : __('Country saved for this hire only.'));
    }

    public function openMerchant(): void
    {
        $this->authorize(Permission::BlockersResolveMerchantCharge->value);
        $decision = $this->decision;
        $this->resetValidation();
        $this->merchantAnswer = $decision === null ? '' : ($decision->applies ? 'yes' : 'no');
        $this->merchantLinkSentOn = $decision?->payment_link_sent_at?->toDateString() ?? '';
        $this->merchantNote = $decision->note ?? '';
        $this->showMerchant = true;
    }

    public function saveMerchant(RecordMerchantChargeDecision $recordDecision): void
    {
        $this->validate(['merchantAnswer' => ['required', 'in:yes,no']], ['merchantAnswer.required' => __('Answer Yes or No.')]);

        $item = $this->item;
        $recordDecision->handle($this->actor(), $item->source, $item->external_ref, $this->merchantAnswer === 'yes', $this->merchantLinkSentOn, $this->merchantNote);
        $this->showMerchant = false;
        $this->changed(__('Answer saved.'));
    }

    /** The 1007 line a Yes adds, for the modal; null without an amount. */
    public function merchantChargePreview(): ?int
    {
        $amount = $this->item->amount_minor;

        return $amount === null ? null : Money::percentageOfMinor($amount, $this->decision->rate_bps ?? app(InvoicingSettings::class)->merchant_charge_rate_bps);
    }

    public function openRecipient(): void
    {
        $this->authorize(Permission::ItemsEdit->value);
        $this->resetValidation();
        $item = $this->item;
        $this->recipientName = $item->recipient_name ?? '';
        $this->recipientStreet = $item->recipient_street ?? '';
        $this->recipientZip = $item->recipient_zip ?? '';
        $this->recipientCity = $item->recipient_city ?? '';
        $this->recipientCountryCode = $item->recipient_country_code ?? '';
        $this->showRecipient = true;
    }

    public function saveRecipient(SetAdhocRecipient $setAdhocRecipient): void
    {
        $setAdhocRecipient->handle(
            $this->actor(),
            $this->item,
            $this->recipientName,
            PostalAddress::of($this->recipientStreet, $this->recipientZip, $this->recipientCity, $this->recipientCountryCode),
        );
        $this->showRecipient = false;
        $this->changed(__('Recipient saved.'));
    }

    /** Retry: a failed hire, or one e-conomic rejected (the person fixed the cause). */
    public function canRetry(): bool
    {
        $item = $this->item;

        return Gate::allows(Permission::InvoicesRetry->value)
            && ($item->status === ItemStatus::Failed || ($item->status === ItemStatus::Blocked && $this->blockers->contains('type', BlockerType::EconomicRejected)));
    }

    public function retry(RetryInvoices $retryInvoices): void
    {
        $queued = $retryInvoices->handle($this->actor(), [$this->item->id]);
        $this->changed($queued === [] ? __('Retried, but the hire still has blockers.') : __('Queued for a new draft.'));
    }

    /** "Create draft now" for a queued hire while drafts are paused. */
    public function canCreateDraftNow(): bool
    {
        return $this->item->status === ItemStatus::Queued
            && ! app(InvoicingSettings::class)->auto_create_drafts
            && Gate::allows(Permission::InvoicesRetry->value);
    }

    public function createDraftNow(CreateDraftsNow $createDraftsNow): void
    {
        $count = $createDraftsNow->handle($this->actor(), [$this->item->id]);
        $this->changed($count > 0 ? __('The draft is being created. The hire updates when it is done.') : __('This hire is not queued any more.'));
    }

    public function openExclude(): void
    {
        $this->authorize(Permission::ItemsExclude->value);
        $this->resetValidation();
        $this->excludeReason = '';
        $this->showExclude = true;
    }

    public function exclude(ExcludeItem $excludeItem): void
    {
        $excludeItem->handle($this->actor(), $this->item, $this->excludeReason);
        $this->showExclude = false;
        $this->changed(__('Hire excluded.'));
    }

    public function unexclude(UnexcludeItem $unexcludeItem): void
    {
        $unexcludeItem->handle($this->actor(), $this->item);
        $this->changed(__('Hire included again.'));
    }

    public function openOverride(int $blockerId): void
    {
        abort_unless($this->actor()->isSuperAdmin(), 403);
        $this->resetValidation();
        $this->overrideBlockerId = $this->blockers->firstWhere('id', $blockerId)?->id;
        $this->overrideNote = '';
        $this->showOverride = $this->overrideBlockerId !== null;
    }

    public function override(OverrideBlocker $overrideBlocker): void
    {
        $blocker = $this->blockers->firstWhere('id', $this->overrideBlockerId);

        if (! $blocker instanceof ItemBlocker) {
            $this->showOverride = false;

            return;
        }

        $overrideBlocker->handle($this->actor(), $blocker, $this->overrideNote);
        $this->showOverride = false;
        $this->changed(__('Blocker overridden.'));
    }

    /**
     * A client flag switched in the Client tab. Excluding the client asks first.
     */
    public function setClientFlag(string $flag, bool $value, UpdateSourceClientFlags $updateFlags): void
    {
        if (! in_array($flag, UpdateSourceClientFlags::FLAGS, true)) {
            return;
        }

        if ($flag === 'is_excluded' && $value) {
            $this->authorize(Permission::CustomersLink->value);
            $this->authorize(Permission::ItemsExclude->value);
            $this->showExcludeClient = true;

            return;
        }

        $updateFlags->handle($this->actor(), $this->item->sourceClient, [$flag => $value], $this->item);
        $this->changed(__('Client updated.'));
    }

    public function confirmExcludeClient(UpdateSourceClientFlags $updateFlags): void
    {
        $updateFlags->handle($this->actor(), $this->item->sourceClient, ['is_excluded' => true], $this->item);
        $this->showExcludeClient = false;
        $this->changed(__('Client excluded. Its open hires are excluded too.'));
    }

    /**
     * The source's price parts, as the source sent them (major units), for the Pricing tab.
     *
     * @return array<string, string>
     */
    public function priceParts(): array
    {
        $row = $this->item->payload['report_row'] ?? null;

        if (! is_array($row)) {
            return [];
        }

        $parts = [];

        foreach (self::PRICE_PARTS as $key => $label) {
            $value = $row[$key] ?? null;

            if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
                $parts[__($label)] = (string) $value;
            }
        }

        return $parts;
    }

    public function canUnexclude(): bool
    {
        $item = $this->item;

        return $item->status === ItemStatus::Excluded && $item->exclusion_kind === ExclusionKind::Manual && Gate::allows(Permission::ItemsExclude->value);
    }

    public function render(): View
    {
        return view('livewire.hires.hire-sheet');
    }

    private function changed(string $message): void
    {
        unset($this->item, $this->decision, $this->blockers, $this->blockedFields, $this->preview, $this->history);
        $this->dispatch('hire-updated');
        $this->toast($message, $this->item->status === ItemStatus::Blocked ? Tone::Attention : Tone::Done);
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
