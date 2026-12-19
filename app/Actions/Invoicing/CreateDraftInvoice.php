<?php

declare(strict_types=1);

namespace App\Actions\Invoicing;

use App\Actions\Economic\MarkAgreementInvalid;
use App\Actions\Ingest\ApplyPendingUpdate;
use App\Blockers\BlockerEngine;
use App\Blockers\RaisedBlockers;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Enums\DraftOutcome;
use App\Enums\InvoiceStatus;
use App\Enums\ItemStatus;
use App\Exceptions\InvoiceNotBuildable;
use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Data\DraftInvoiceResultData;
use App\Services\Economic\Exceptions\EconomicAuthenticationException;
use App\Services\Economic\Exceptions\EconomicNotConnectedException;
use App\Services\Economic\Exceptions\EconomicNotFoundException;
use App\Services\Economic\Exceptions\EconomicValidationException;
use App\Services\Economic\Resources\CustomersApi;
use App\Services\Economic\Resources\DraftInvoicesApi;
use App\Services\Economic\Resources\InvoicesApi;
use App\Services\Invoicing\DraftInvoiceBuilder;
use App\Settings\InvoicingSettings;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * One queued hire → exactly one e-conomic draft (spec §1.6, decisions log phases 4, 7a and 8).
 *
 * 1. Under a per-hire lock, the blocker engine runs again; the hire continues only if it is
 *    still queued with no open blockers, its route is resolved and its duplicate check has run
 *    when its source's window covers it. It becomes creating_draft and the invoice snapshot
 *    (customer, date, heading, recipient, lines, data hash) is stored. A run that finds the hire
 *    already in creating_draft resumes it (a retry after a timeout or a killed worker).
 * 2. GET /customers/{n}, fresh: missing or barred → rule 11, the hire blocked. Its VAT zone,
 *    payment terms and layout (or the defaults) go on the snapshot.
 * 3. Before every POST, the first included, findByReference: a draft with our reference, customer
 *    and net (after an earlier POST: our lines) is adopted; one with other data blocks the hire (economic_rejected). After an earlier
 *    try this comes before step 2, and a booked invoice with our reference blocks the hire too.
 *    A resumed draft whose agreement is no longer the current one fails for a person to check.
 * 4. The attempt is stored, then the POST is sent once. A timeout or 5xx is thrown for the job
 *    to retry, and that retry starts again at 3; it never re-sends blindly.
 *
 * Every e-conomic call is logged with the invoice as its target.
 */
final readonly class CreateDraftInvoice
{
    public const array MESSAGES = [
        'customer_missing' => 'e-conomic customer :number does not exist (any more).',
        'customer_barred' => 'e-conomic customer :number is barred from invoicing.',
        'rejected' => 'e-conomic refused the draft: :message',
        'existing_draft' => 'A draft with reference :ref already exists in e-conomic with different data: draft :number.',
        'existing_booked' => 'Invoice :number with reference :ref is already booked in e-conomic.',
        'agreement_changed' => 'The e-conomic agreement changed while this draft was being created. Look in the old company for a draft with reference :ref, then retry.',
        'token_refused' => 'e-conomic refused the token. Reconnect in Settings.',
        'not_connected' => 'e-conomic is not connected. Connect it in Settings → e-conomic connection.',
        'unavailable_status' => 'e-conomic answered HTTP :status and the tries are used up. Retry once e-conomic works again; the app looks for the draft first.',
        'unreachable' => 'e-conomic could not be reached and the tries are used up. Retry later; the app looks for the draft first.',
        'rate_limited' => 'e-conomic kept answering "too many calls" and the tries are used up. Retry later.',
        'stopped' => 'The draft job stopped unexpectedly. Retry; if it fails again, an administrator can check the API log.',
    ];

    /** Longer than the job's timeout, so a killed worker's lock is gone before the retry. */
    public const int LOCK_SECONDS = 150;

    public function __construct(
        private BlockerEngine $engine,
        private RaisedBlockers $raisedBlockers,
        private BuildInvoiceLines $buildInvoiceLines,
        private DraftInvoiceBuilder $builder,
        private CustomersApi $customers,
        private DraftInvoicesApi $drafts,
        private InvoicesApi $invoices,
        private MarkAgreementInvalid $markAgreementInvalid,
        private ApplyPendingUpdate $applyPendingUpdate,
        private InvoicingSettings $settings,
    ) {}

    /**
     * @param  bool  $manual  a person asked ("Create drafts now"): runs while the switch is off
     *
     * @throws \App\Services\Economic\Exceptions\EconomicException transient errors, for the job to retry
     */
    public function handle(int $itemId, bool $manual = false): DraftOutcome
    {
        $lock = Cache::lock('draft-invoice:'.$itemId, self::LOCK_SECONDS);

        if (! $lock->get()) {
            return DraftOutcome::Skipped;
        }

        try {
            return $this->run($itemId, $manual);
        } finally {
            $lock->release();
        }
    }

    /**
     * The job gave up (attempts used up, or an unexpected error): the hire waits for a person.
     *
     * @param  string  $errorKey  a MESSAGES value, shown translated
     * @param  array<string, string|int>  $params
     * @param  string|null  $detail  the original error (English), kept in last_error for the log
     */
    public function markFailed(int $itemId, string $errorKey, array $params = [], ?string $detail = null): void
    {
        $item = DB::transaction(function () use ($itemId, $errorKey, $params, $detail): ?BillableItem {
            $item = BillableItem::query()->with('invoice')->lockForUpdate()->find($itemId);

            if (! $item instanceof BillableItem || $item->status !== ItemStatus::CreatingDraft) {
                return null;
            }

            $item->invoice?->recordError($errorKey, $params, $detail)->forceFill(['status' => InvoiceStatus::Failed])->save();
            $item->transitionTo(ItemStatus::Failed);

            return $item;
        });

        if ($item instanceof BillableItem) {
            $this->applyPendingUpdate->handle($item);
        }
    }

    private function run(int $itemId, bool $manual): DraftOutcome
    {
        $this->settings->refresh();

        if (BillableItem::query()->whereKey($itemId)->where('status', ItemStatus::Queued)->exists()) {
            // The second guard: the rules again, right before anything is sent.
            $this->engine->evaluate([$itemId]);
        }

        $invoice = $this->claim($itemId, $manual);

        if (! $invoice instanceof Invoice) {
            return DraftOutcome::Skipped;
        }

        $item = $invoice->billableItem;
        $postSent = false;

        // A resumed draft belongs to the agreement it was started on; the client only talks to
        // the current one, where our reference means nothing.
        if (EconomicAgreement::current()?->id !== $invoice->economic_agreement_id) {
            $this->markFailed($item->id, self::MESSAGES['agreement_changed'], ['ref' => $invoice->reference]);

            return DraftOutcome::Failed;
        }

        // An earlier try may have posted: what e-conomic already holds decides first, so our own
        // draft is adopted even if the customer was barred or relinked since.
        $resumed = $invoice->attempts > 0;

        try {
            if ($resumed && ($settled = $this->settleExisting($item, $invoice, withBooked: true)) instanceof DraftOutcome) {
                return $settled;
            }

            $customer = $this->customers->find($invoice->economic_customer_number, $invoice);

            if (! $customer instanceof CustomerData || $customer->barred) {
                return $this->blockCustomer($item, $invoice, $customer instanceof CustomerData ? 'customer_barred' : 'customer_missing');
            }

            $this->builder->applyCustomer($invoice, $item, $customer);
            $invoice->save();

            if (! $resumed && ($settled = $this->settleExisting($item, $invoice, withBooked: false)) instanceof DraftOutcome) {
                return $settled;
            }

            // Stored and committed before the request leaves, so a worker killed mid-POST still
            // left a trace; findByReference above is what prevents a second draft.
            $invoice->forceFill(['attempts' => $invoice->attempts + 1, 'last_attempt_at' => CarbonImmutable::now()])->save();
            $postSent = true;

            return $this->succeed($item, $invoice, $this->drafts->create($this->builder->payload($invoice), $invoice), DraftOutcome::Created);
        } catch (EconomicValidationException $exception) {
            return $this->block($item, $invoice, BlockerType::EconomicRejected, self::MESSAGES['rejected'], [
                'message' => implode(' ', $exception->messages()) ?: $exception->getMessage(),
            ], [
                'messages' => $exception->messages(),
                'log_id' => $exception->logId,
            ]);
        } catch (EconomicNotFoundException) {
            return $this->blockCustomer($item, $invoice, 'customer_missing');
        } catch (EconomicAuthenticationException $exception) {
            // The invoice's agreement is the current one (checked above), so it is the one that refused.
            $this->markAgreementInvalid->handle($invoice->economicAgreement, $exception);

            return $this->requeue($item, $invoice, $postSent, self::MESSAGES['token_refused']);
        } catch (EconomicNotConnectedException) {
            return $this->requeue($item, $invoice, $postSent, self::MESSAGES['not_connected']);
        }
    }

    /**
     * Before a POST: a draft with our reference is adopted when it is ours, and blocks the hire
     * when it isn't. After an earlier try, a booked invoice with our reference blocks it too (our
     * draft may have been booked meanwhile; findByReference sees only drafts).
     */
    private function settleExisting(BillableItem $item, Invoice $invoice, bool $withBooked): ?DraftOutcome
    {
        $existing = $this->drafts->findByReference($invoice->reference, $invoice);

        if ($existing instanceof DraftInvoiceResultData) {
            return $this->matches($invoice, $existing)
                ? $this->succeed($item, $invoice, $existing, DraftOutcome::Adopted)
                : $this->blockExisting($item, $invoice, $existing);
        }

        $booked = $withBooked ? $this->invoices->bookedNumberByReference($invoice->reference, $invoice) : null;

        if ($booked === null) {
            return null;
        }

        return $this->block($item, $invoice, BlockerType::EconomicRejected, self::MESSAGES['existing_booked'], [
            'ref' => $invoice->reference,
            'number' => $booked,
        ], [
            'reason' => 'an invoice with this reference is already booked',
            'booked_number' => $booked,
        ]);
    }

    /**
     * Step 1 in one transaction with the hire locked: the guard, creating_draft and the snapshot.
     */
    private function claim(int $itemId, bool $manual): ?Invoice
    {
        return DB::transaction(function () use ($itemId, $manual): ?Invoice {
            $item = BillableItem::query()->with(['source', 'sourceClient', 'locations', 'invoice'])->lockForUpdate()->find($itemId);

            if (! $item instanceof BillableItem) {
                return null;
            }

            $invoice = $item->invoice;

            if ($item->status === ItemStatus::CreatingDraft) {
                return $invoice?->status === InvoiceStatus::Creating ? $invoice->setRelation('billableItem', $item) : null;
            }

            if (! $this->mayStart($item, $manual) || $invoice?->status === InvoiceStatus::DraftCreated) {
                return null;
            }

            $agreement = EconomicAgreement::current();
            $mapping = $agreement instanceof EconomicAgreement && $agreement->isConnected() ? CustomerMapping::query()
                ->where('source_client_id', $item->source_client_id)
                ->where('economic_agreement_id', $agreement->id)
                ->whereNull('invalidated_at')
                ->first() : null;

            if (! $agreement instanceof EconomicAgreement || ! $mapping instanceof CustomerMapping) {
                return null;
            }

            try {
                $lines = $this->buildInvoiceLines->handle($item);
            } catch (InvoiceNotBuildable) {
                return null;
            }

            $item->transitionTo(ItemStatus::CreatingDraft);

            $invoice ??= new Invoice;
            $this->builder->snapshot($invoice, $item, $agreement, $mapping, $lines);
            $invoice->forceFill(['status' => InvoiceStatus::Creating])->save();
            $this->builder->replaceLines($invoice, $lines);

            return $invoice->setRelation('billableItem', $item);
        });
    }

    private function mayStart(BillableItem $item, bool $manual): bool
    {
        return $item->status === ItemStatus::Queued
            && $item->open_blocker_count === 0
            && $item->trip_scope_resolved_at !== null
            && ($item->duplicate_checked_at !== null || ! $item->source->coversDuplicateCheck($item))
            && ($manual || $this->settings->auto_create_drafts)
            && $this->settings->default_payment_terms_number !== null
            && $this->settings->default_layout_number !== null
            && $this->settings->default_vat_zone_number !== null;
    }

    /**
     * A draft found by our reference is ours only if it is for the same customer and currency,
     * and either has our total or, once we have posted (attempts > 0), our lines: e-conomic may
     * compute another total for a draft we did post (kept and flagged, as on a 201), and after a
     * lost response that draft must still be adopted rather than block every retry.
     */
    private function matches(Invoice $invoice, DraftInvoiceResultData $draft): bool
    {
        if ($draft->reference !== $invoice->reference
            || $draft->customerNumber !== $invoice->economic_customer_number
            || $draft->currency !== $invoice->currency) {
            return false;
        }

        if ($draft->netAmountMinor === $invoice->expected_net_minor) {
            return true;
        }

        if ($invoice->attempts === 0) {
            return false;
        }

        // Lists carry no lines: the draft's own GET has them.
        $lines = $this->drafts->find($draft->draftInvoiceNumber, $invoice)->lines ?? [];
        $ours = $invoice->lines()->orderBy('line_number')->get()->map(static fn (InvoiceLine $line): array => [
            'product' => $line->product_number,
            'quantity' => number_format((float) $line->quantity, 2, '.', ''),
            'unitNetPriceMinor' => $line->unit_net_price_minor,
        ])->all();

        return $lines !== [] && $lines === $ours;
    }

    private function succeed(BillableItem $item, Invoice $invoice, DraftInvoiceResultData $draft, DraftOutcome $outcome): DraftOutcome
    {
        DB::transaction(function () use ($item, $invoice, $draft): void {
            $locked = BillableItem::query()->lockForUpdate()->findOrFail($item->id);
            $now = CarbonImmutable::now();

            $invoice->forceFill([
                'status' => InvoiceStatus::DraftCreated,
                'economic_draft_number' => $draft->draftInvoiceNumber,
                'due_date' => $draft->dueDate?->toDateString(),
                'net_minor' => $draft->netAmountMinor,
                'vat_minor' => $draft->vatAmountMinor,
                'gross_minor' => $draft->grossAmountMinor,
                // Kept either way: a person compares it with e-conomic (Invoices → Total mismatch).
                'total_mismatch_at' => $draft->netAmountMinor !== $invoice->expected_net_minor ? $now : null,
                // The products should carry no VAT; the product setup in e-conomic decides that.
                'vat_unexpected_at' => $draft->vatAmountMinor !== 0 ? $now : null,
                'draft_created_at' => $now,
                'last_error' => null,
                'last_error_key' => null,
                'last_error_params' => null,
            ])->save();

            $locked->transitionTo(ItemStatus::DraftCreated);

            foreach ([BlockerType::EconomicRejected, BlockerType::CustomerInvalidInEconomic] as $type) {
                $this->raisedBlockers->clear([$locked->id], $type, BlockerResolution::AutoCleared);
            }

            $locked->forceFill(['open_blocker_count' => $locked->openBlockers()->count()])->save();
        });

        $this->applyPendingUpdate->handle($item);

        return $outcome;
    }

    private function blockCustomer(BillableItem $item, Invoice $invoice, string $reason): DraftOutcome
    {
        $message = self::MESSAGES[$reason];

        return $this->block($item, $invoice, BlockerType::CustomerInvalidInEconomic, $message, [
            'number' => $invoice->economic_customer_number,
        ], [
            'customer_number' => $invoice->economic_customer_number,
            'reason' => $reason,
        ]);
    }

    private function blockExisting(BillableItem $item, Invoice $invoice, DraftInvoiceResultData $draft): DraftOutcome
    {
        return $this->block($item, $invoice, BlockerType::EconomicRejected, self::MESSAGES['existing_draft'], [
            'ref' => $invoice->reference,
            'number' => $draft->draftInvoiceNumber,
        ], [
            'reason' => 'a draft with this reference already exists with different data',
            'draft_number' => $draft->draftInvoiceNumber,
            'customer_number' => $draft->customerNumber,
            'net' => Money::fromMinor($draft->netAmountMinor, $draft->currency)->getAmount()->__toString(),
            'currency' => $draft->currency,
        ]);
    }

    /**
     * A raised blocker the job can't fix: the invoice failed, the hire blocked until a person acts.
     *
     * @param  array<string, string|int>  $params
     * @param  array<string, mixed>  $context
     */
    private function block(BillableItem $item, Invoice $invoice, BlockerType $type, string $messageKey, array $params, array $context): DraftOutcome
    {
        DB::transaction(function () use ($item, $invoice, $type, $messageKey, $params, $context): void {
            $locked = BillableItem::query()->lockForUpdate()->findOrFail($item->id);
            $this->raisedBlockers->raise($locked, $type, $type === BlockerType::CustomerInvalidInEconomic ? 'client.code' : null, $messageKey, $params, $context);
            $invoice->recordError($messageKey, $params)->forceFill(['status' => InvoiceStatus::Failed])->save();
            $locked->transitionTo(ItemStatus::Blocked, ['open_blocker_count' => max(1, $locked->open_blocker_count)]);
        });

        $this->applyPendingUpdate->handle($item);
        $this->engine->evaluate([$item->id]);

        return DraftOutcome::Blocked;
    }

    /**
     * The token was refused (or the agreement is gone): nothing about this hire is wrong, so it
     * goes back to queued and the attempt doesn't count. The connection rule blocks it next.
     */
    private function requeue(BillableItem $item, Invoice $invoice, bool $postSent, string $errorKey): DraftOutcome
    {
        DB::transaction(function () use ($item, $invoice, $postSent, $errorKey): void {
            $locked = BillableItem::query()->lockForUpdate()->findOrFail($item->id);
            $invoice->recordError($errorKey)->forceFill([
                'status' => InvoiceStatus::Pending,
                'attempts' => $postSent ? max(0, $invoice->attempts - 1) : $invoice->attempts,
            ])->save();
            $locked->transitionTo(ItemStatus::Queued);
        });

        $this->applyPendingUpdate->handle($item);
        $this->engine->evaluate([$item->id]);

        return DraftOutcome::Requeued;
    }
}
