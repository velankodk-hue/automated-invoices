<?php

declare(strict_types=1);

namespace App\Actions\Invoicing;

use App\Actions\Economic\MarkAgreementInvalid;
use App\Enums\AuditEvent;
use App\Enums\BlockerType;
use App\Enums\InvoiceStatus;
use App\Enums\Permission;
use App\Exceptions\InvoiceNotBuildable;
use App\Ingestion\Data\BillableItemData;
use App\Ingestion\RecordPreview;
use App\Ingestion\RecordProcessor;
use App\Ingestion\Support\CanonicalItemHash;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use App\Models\Invoice;
use App\Models\RawRecord;
use App\Models\User;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Data\DraftInvoiceResultData;
use App\Services\Economic\Exceptions\EconomicAuthenticationException;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Exceptions\EconomicNotFoundException;
use App\Services\Economic\Exceptions\EconomicRateLimitedException;
use App\Services\Economic\Exceptions\EconomicValidationException;
use App\Services\Economic\Resources\CustomersApi;
use App\Services\Economic\Resources\DraftInvoicesApi;
use App\Services\Invoicing\Data\DraftLines;
use App\Services\Invoicing\DraftChanges;
use App\Services\Invoicing\DraftInvoiceBuilder;
use App\Services\Invoicing\HeadingTemplate;
use App\Settings\InvoicingSettings;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * "Update draft in e-conomic": puts what the source changed after the draft into the existing
 * draft (PUT /invoices/drafts/{n}, verified on the test company), when the route, client and
 * currency are unchanged. Same rules as creating it: the customer is fetched fresh first, the
 * lines come from BuildInvoiceLines, and the PUT is sent once; after a timeout the person checks
 * e-conomic. Only when e-conomic accepted it does the hire take the new data and the invoice its
 * new snapshot (data hash included), and the changed-after-draft flag goes.
 */
final readonly class UpdateDraftInEconomic
{
    public function __construct(
        private DraftChanges $changes,
        private RecordPreview $preview,
        private RecordProcessor $processor,
        private BuildInvoiceLines $buildInvoiceLines,
        private DraftInvoiceBuilder $builder,
        private CustomersApi $customers,
        private DraftInvoicesApi $drafts,
        private MarkAgreementInvalid $markAgreementInvalid,
        private InvoicingSettings $settings,
    ) {}

    /**
     * @return bool true when a newer change arrived during the update and is still flagged
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, Invoice $invoice): bool
    {
        Gate::forUser($actor)->authorize(Permission::InvoicesRetry->value);

        $lock = Cache::lock('draft-invoice:'.$invoice->billable_item_id, CreateDraftInvoice::LOCK_SECONDS);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['draft' => __('This draft is being worked on right now. Try again in a minute.')]);
        }

        try {
            return $this->update($actor, $invoice);
        } finally {
            $lock->release();
        }
    }

    private function update(User $actor, Invoice $invoice): bool
    {
        $item = $invoice->billableItem()->with(['sourceClient', 'locations'])->firstOrFail();
        $record = $this->changes->latestRecord($item);
        $data = $record instanceof RawRecord ? $this->preview->data($record) : null;

        if ($invoice->status !== InvoiceStatus::DraftCreated || $invoice->economic_draft_number === null || $item->changed_after_draft_at === null || ! $record instanceof RawRecord || ! $data instanceof BillableItemData) {
            throw ValidationException::withMessages(['draft' => __('There is no change to put into this draft.')]);
        }

        if (EconomicAgreement::current()?->id !== $invoice->economic_agreement_id) {
            throw ValidationException::withMessages(['draft' => __('This draft belongs to an e-conomic agreement that is no longer connected.')]);
        }

        if (! $this->changes->canUpdateDraft($item, $data)) {
            throw ValidationException::withMessages(['draft' => __('The route, client or currency changed, so the draft can\'t simply be updated. Change it in e-conomic, then mark the change reviewed.')]);
        }

        // The hire as the source now has it, unsaved: the lines and heading are built from it.
        $changed = (clone $item)->forceFill($this->processor->itemAttributes($data));

        try {
            $lines = $this->buildInvoiceLines->handle($changed);
        } catch (InvoiceNotBuildable $exception) {
            throw ValidationException::withMessages(['draft' => __('The changed hire can\'t be invoiced as it is: :reasons', [
                'reasons' => implode(', ', array_map(static fn (BlockerType $type): string => $type->label(), $exception->reasons)),
            ])]);
        }

        $diff = $this->changes->diff($invoice, $data);
        $next = (clone $invoice)->fill([
            'heading' => HeadingTemplate::forItem($this->settings->heading_template, $changed, (string) config('app.display_timezone')),
            'expected_net_minor' => $lines->totalMinor(),
        ]);

        $latestBefore = $item->latest_data_hash;
        $result = $this->send($invoice, $next, $changed, $lines);
        $dataHash = CanonicalItemHash::of($data);
        $newerChange = false;

        DB::transaction(function () use ($actor, $invoice, $item, $record, $data, $dataHash, $next, $lines, $result, $diff, $latestBefore, &$newerChange): void {
            $locked = BillableItem::query()->lockForUpdate()->findOrFail($item->id);
            $now = CarbonImmutable::now();
            // Ingestion doesn't take the draft lock: a record that came in during the PUT is
            // newer than what was sent, so it stays flagged for a person.
            $newerChange = $locked->latest_data_hash !== $latestBefore;

            $locked->fill([
                ...$this->processor->itemAttributes($data),
                'payload' => $record->payload,
                'data_hash' => $dataHash,
                ...($newerChange ? [] : ['latest_data_hash' => $dataHash, 'latest_amount_minor' => $data->amountMinor]),
            ])->forceFill(['changed_after_draft_at' => $newerChange ? $locked->changed_after_draft_at : null])->save();

            $invoice->fill([
                ...array_intersect_key($next->getAttributes(), array_flip([
                    'customer_name', 'heading', 'payment_terms_number', 'payment_terms_source', 'layout_number', 'layout_source',
                    'vat_zone_number', 'vat_zone_source', 'recipient_name', 'recipient_street', 'recipient_zip', 'recipient_city',
                    'recipient_country_code', 'expected_net_minor',
                ])),
                'data_hash' => $dataHash,
                'due_date' => $result->dueDate?->toDateString(),
                'net_minor' => $result->netAmountMinor,
                'vat_minor' => $result->vatAmountMinor,
                'gross_minor' => $result->grossAmountMinor,
                'total_mismatch_at' => $result->netAmountMinor !== $lines->totalMinor() ? $now : null,
                'vat_unexpected_at' => $result->vatAmountMinor !== 0 ? $now : null,
                'change_reviewed_at' => $now,
                'change_reviewed_by' => $actor->id,
                'change_review_note' => __('Draft updated in e-conomic'),
            ])->save();
            $this->builder->replaceLines($invoice, $lines);

            Audit::record(AuditEvent::DraftUpdated, $locked, [
                'invoice' => $invoice->ulid,
                'draft_number' => $invoice->economic_draft_number,
                'raw_record_id' => $record->id,
                'changes' => DraftChanges::summary($diff),
            ], $actor, withCorrelationId: true);
        });

        return $newerChange;
    }

    /**
     * @throws ValidationException every e-conomic refusal, shown in the sheet
     */
    private function send(Invoice $invoice, Invoice $next, BillableItem $changed, DraftLines $lines): DraftInvoiceResultData
    {
        try {
            $customer = $this->customers->find($invoice->economic_customer_number, $invoice);

            if (! $customer instanceof CustomerData || $customer->barred) {
                throw ValidationException::withMessages(['draft' => __('e-conomic customer :number is missing or barred. Relink the client first.', ['number' => $invoice->economic_customer_number])]);
            }

            $this->builder->applyCustomer($next, $changed, $customer);

            return $this->drafts->update((int) $invoice->economic_draft_number, $this->builder->payload($next, $lines), $invoice);
        } catch (EconomicValidationException $exception) {
            throw ValidationException::withMessages(['draft' => __('e-conomic refused the update: :message', ['message' => implode(' ', $exception->messages()) ?: $exception->getMessage()])]);
        } catch (EconomicNotFoundException) {
            throw ValidationException::withMessages(['draft' => __('Draft :number is no longer a draft in e-conomic (booked or deleted).', ['number' => $invoice->economic_draft_number])]);
        } catch (EconomicAuthenticationException $exception) {
            $this->markAgreementInvalid->handle(EconomicAgreement::current() ?? $invoice->economicAgreement, $exception);

            throw ValidationException::withMessages(['draft' => __('e-conomic refused the token. Reconnect in Settings.')]);
        } catch (EconomicRateLimitedException) {
            // Refused before or instead of the PUT: nothing changed in e-conomic.
            throw ValidationException::withMessages(['draft' => __('e-conomic is busy, so nothing was sent. Try again in a minute.')]);
        } catch (EconomicException) {
            throw ValidationException::withMessages(['draft' => __('e-conomic did not answer, so the update may or may not have been made. Check draft :number in e-conomic before trying again.', ['number' => $invoice->economic_draft_number])]);
        }
    }
}
