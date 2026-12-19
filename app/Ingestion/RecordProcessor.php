<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\AuditEvent;
use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Enums\TripScope;
use App\Events\ItemIngested;
use App\Events\ItemUpdatedFromSource;
use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Data\ClientData;
use App\Ingestion\Data\Rejection;
use App\Ingestion\Exceptions\SourceConfigurationException;
use App\Ingestion\Support\CanonicalItemHash;
use App\Jobs\ResolveItemCountriesJob;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\MerchantChargeDecision;
use App\Models\RawRecord;
use App\Models\Source;
use App\Models\SourceClient;
use App\Support\AddressHash;
use App\Support\Audit;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Stage 2 for one raw record: transform → canonical rules → upsert the client and the item
 * → final status on the record and the batch counter, in one transaction. Rejections are
 * results, not failures: they never stop the batch.
 */
final readonly class RecordProcessor
{
    use DetectsConcurrencyErrors;
    use DetectsLostConnections;

    public const string EXCLUDED_CLIENT_REASON = 'client excluded';

    public function __construct(
        private SourceRegistry $registry,
        private CanonicalValidator $validator,
        private DeferredRecords $deferredRecords,
    ) {}

    /**
     * Processes the record if it is still pending; returns its status afterwards.
     */
    public function process(int $rawRecordId): ?RawRecordStatus
    {
        try {
            return DB::transaction(fn (): ?RawRecordStatus => $this->processLocked($rawRecordId));
        } catch (Throwable $exception) {
            if ($this->causedByConcurrencyError($exception) || $this->causedByLostConnection($exception)) {
                // Temporary: the record stays pending and the job retries it.
                throw $exception;
            }

            // A bug on one record must not stop the others; the record stays re-transformable
            // from Imports. Only where it failed is logged: a query exception's message holds
            // its bindings, which are the payload's personal data.
            Log::error('Ingest: a raw record could not be processed.', [
                'raw_record_id' => $rawRecordId,
                'exception' => $exception::class,
                'code' => $exception->getCode(),
                'at' => $exception->getFile().':'.$exception->getLine(),
            ]);

            return DB::transaction(fn (): ?RawRecordStatus => $this->rejectLocked(
                $rawRecordId,
                Rejection::single(RawRecordReason::TransformError, 'record', 'The record could not be processed: '.class_basename($exception).'.'),
            ));
        }
    }

    /**
     * The item columns a record sets (also used to put a change into an existing draft).
     *
     * @return array<string, mixed>
     */
    public function itemAttributes(BillableItemData $data): array
    {
        return [
            'booking_ref' => $data->bookingRef,
            'status_in_source' => $data->statusInSource,
            'service_type' => $data->serviceType,
            'service_started_at' => $data->serviceStartedAt,
            'service_time_tbc' => $data->serviceTimeTbc,
            'service_ended_at' => $data->serviceEndedAt,
            'completed_at' => $data->completedAt,
            'source_time_zone' => $data->sourceTimeZone,
            'source_city' => $data->sourceCity,
            'pickup_address' => $data->pickupAddress(),
            'dropoff_address' => $data->dropoffAddress(),
            'description' => $data->description,
            'vehicle_type' => $data->vehicleType,
            'chauffeur_name' => $data->chauffeurName,
            'partner_name' => $data->partnerName,
            'client_reference' => $data->clientReference,
            'currency' => $data->currency,
            'amount_minor' => $data->amountMinor,
            'revenue_ex_tax_minor' => $data->revenueExTaxMinor,
            'cost_minor' => $data->costMinor,
        ];
    }

    private function processLocked(int $rawRecordId): ?RawRecordStatus
    {
        $record = $this->lockPending($rawRecordId);

        if (! $record instanceof RawRecord) {
            return null;
        }

        $source = $record->source;

        if ($record->importBatch->source_id !== $source->id) {
            return $this->finish($record, RawRecordStatus::Rejected, rejection: Rejection::single(
                RawRecordReason::SourceMismatch, 'import_batch', 'The record and its import batch belong to different sources.',
            ));
        }

        try {
            $transformer = $this->registry->transformerFor($source);
        } catch (SourceConfigurationException $exception) {
            return $this->finish($record, RawRecordStatus::Rejected, rejection: Rejection::single(
                RawRecordReason::ConfigurationError, 'source.transformer', $exception->getMessage(),
            ));
        }

        $record->transformer_version = $transformer->version();
        $result = $transformer->transform($record);

        if (! $result->item instanceof BillableItemData) {
            return $this->finish($record, RawRecordStatus::Rejected, rejection: new Rejection(RawRecordReason::TransformError, $result->errors));
        }

        $data = $result->item;
        $rejection = $this->validator->validate($data, $source, $record->external_ref);

        if ($rejection instanceof Rejection) {
            return $this->finish($record, RawRecordStatus::Rejected, rejection: $rejection);
        }

        $client = $this->upsertClient($source, $data->client);

        return $this->upsertItem($record, $source, $client, $data);
    }

    private function upsertItem(RawRecord $record, Source $source, SourceClient $client, BillableItemData $data): RawRecordStatus
    {
        $item = $this->lockItem($source, $data->externalRef);

        if (! $item instanceof BillableItem) {
            $item = $this->createItem($record, $source, $client, $data);

            if ($item instanceof BillableItem) {
                // A payment-link answer recorded before the hire arrived now belongs to it.
                MerchantChargeDecision::query()->where('source_id', $source->id)->where('external_ref', $item->external_ref)->update(['billable_item_id' => $item->id]);
                $this->excludeIfClientExcluded($item, $client);
                ItemIngested::dispatch($item);

                return $this->finish($record, RawRecordStatus::Transformed, $item);
            }

            // Another process created it between the lookup and the insert: take that row.
            $item = $this->lockItem($source, $data->externalRef);

            if (! $item instanceof BillableItem) {
                throw new RuntimeException(sprintf('Item %s collided on insert but cannot be found.', $data->externalRef));
            }
        }

        if ($item->sourceClient->source_id !== $source->id || $item->importBatch->source_id !== $source->id) {
            return $this->finish($record, RawRecordStatus::Rejected, $item, Rejection::single(
                RawRecordReason::SourceMismatch, 'item', 'The existing item, its client or its batch belong to a different source.',
            ));
        }

        $dataHash = CanonicalItemHash::of($data);
        $latest = ['latest_data_hash' => $dataHash, 'latest_amount_minor' => $data->amountMinor];

        if ($item->data_hash === $dataHash) {
            // Also when the source went back to the data the item (or its draft) holds.
            $reverted = $this->revertToDraft($item, $record);
            $item->forceFill($latest);
            $this->refreshDetails($item, $record, $data);
            // The city isn't in the data hash, but a city-fallback scope depends on it.
            $cityChanged = $item->isDirty('source_city');
            $item->save();

            if ($cityChanged) {
                ResolveItemCountriesJob::dispatch($item->id)->afterCommit();
            }

            return $this->finish($record, RawRecordStatus::Duplicate, $item, reason: $reverted ? RawRecordReason::Reverted : null);
        }

        if ($item->latest_data_hash === $dataHash) {
            // A change already stored (deferred or changed after draft), sent again.
            return $this->finish($record, RawRecordStatus::Duplicate, $item);
        }

        if ($item->status === ItemStatus::CreatingDraft) {
            // The draft is being built from the current data: change nothing under it.
            // ApplyPendingUpdate applies this record once the draft job has finished.
            $item->forceFill([...$latest, 'pending_update_at' => now()])->save();

            return $this->finish($record, RawRecordStatus::Deferred, $item);
        }

        if ($item->status === ItemStatus::DraftCreated) {
            $item->forceFill([...$latest, 'changed_after_draft_at' => now()])->save();

            return $this->finish($record, RawRecordStatus::ChangedAfterDraft, $item);
        }

        $item->fill([...$this->itemAttributes($data), ...$latest, 'source_client_id' => $client->id, 'payload' => $record->payload, 'data_hash' => $dataHash])->save();
        $this->replaceLocations($item, $data);
        $this->excludeIfClientExcluded($item, $client);
        ItemUpdatedFromSource::dispatch($item);

        return $this->finish($record, RawRecordStatus::Updated, $item);
    }

    /**
     * The source went back to the data the draft is (being) built from. While the draft is
     * being built, the changes deferred meanwhile are dropped (ApplyPendingUpdate would apply
     * stale data). Once the draft exists, the changed-after-draft flag goes, but only when the
     * data equals the invoice's current data hash; a History entry says why it went.
     *
     * @return bool whether a pending change or the flag was cleared
     */
    private function revertToDraft(BillableItem $item, RawRecord $record): bool
    {
        if ($item->status === ItemStatus::CreatingDraft && $item->pending_update_at !== null) {
            $this->deferredRecords->close($item, RawRecordStatus::Duplicate, RawRecordReason::Reverted);
            $item->forceFill(['pending_update_at' => null]);

            return true;
        }

        if ($item->status !== ItemStatus::DraftCreated || $item->changed_after_draft_at === null) {
            return false;
        }

        if ($item->invoice?->data_hash !== $item->data_hash) {
            return false;
        }

        $item->forceFill(['changed_after_draft_at' => null]);
        Audit::record(AuditEvent::ChangeReverted, $item, ['raw_record_id' => $record->id, 'external_ref' => $item->external_ref]);

        return true;
    }

    /**
     * Null when the (source, external_ref) unique key collided with a concurrent insert;
     * the savepoint keeps the rest of the transaction usable.
     */
    private function createItem(RawRecord $record, Source $source, SourceClient $client, BillableItemData $data): ?BillableItem
    {
        try {
            $dataHash = CanonicalItemHash::of($data);

            return DB::transaction(function () use ($record, $source, $client, $data, $dataHash): BillableItem {
                $item = BillableItem::query()->create([
                    ...$this->itemAttributes($data),
                    'source_id' => $source->id,
                    'external_ref' => $data->externalRef,
                    'import_batch_id' => $record->import_batch_id,
                    'source_client_id' => $client->id,
                    'trip_scope' => TripScope::Unresolved,
                    'payload' => $record->payload,
                    'data_hash' => $dataHash,
                    'latest_data_hash' => $dataHash,
                    'latest_amount_minor' => $data->amountMinor,
                ]);

                $this->replaceLocations($item, $data);

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * The invoice data is unchanged (same data hash), but fields outside the hash (chauffeur,
     * vehicle, cost…) may have been corrected: take them over while no draft depends on
     * the item, so such a correction is never lost. Stays a duplicate, without an event.
     */
    private function refreshDetails(BillableItem $item, RawRecord $record, BillableItemData $data): void
    {
        if (in_array($item->status, [ItemStatus::CreatingDraft, ItemStatus::DraftCreated], true)) {
            return;
        }

        $item->fill($this->itemAttributes($data));

        if ($item->isDirty(array_keys($this->itemAttributes($data)))) {
            $item->payload = $record->payload;
        }
    }

    /**
     * Countries are resolved afterwards, in ResolveItemCountriesJob (queued by the ItemIngested /
     * ItemUpdatedFromSource listener): until then every location and the scope are unresolved,
     * and trip_scope_resolved_at is null ("not checked yet").
     */
    private function replaceLocations(BillableItem $item, BillableItemData $data): void
    {
        $item->locations()->delete();
        $item->forceFill(['trip_scope' => TripScope::Unresolved, 'trip_scope_method' => null, 'trip_scope_resolved_at' => null]);
        $item->save();

        foreach ($data->locations as $sequence => $location) {
            $item->locations()->create([
                'sequence' => $sequence,
                'role' => $location->role,
                'address' => $location->address,
                'address_hash' => AddressHash::of($location->address),
                'is_placeholder' => $location->isPlaceholder,
                'country_code' => null,
            ]);
        }
    }

    /**
     * Name, email and phone follow the source, but a value the source doesn't send never
     * clears one we have.
     */
    private function upsertClient(Source $source, ClientData $data): SourceClient
    {
        $client = $this->lockClient($source, $data->externalCode);

        if (! $client instanceof SourceClient) {
            try {
                return DB::transaction(fn (): SourceClient => SourceClient::query()->create([
                    'source_id' => $source->id,
                    'external_code' => $data->externalCode,
                    'name' => $data->name,
                    'email' => $data->email,
                    'phone' => $data->phone,
                    'address' => $data->address,
                    'registration_no' => $data->registrationNo,
                    'raw_payload' => $data->rawPayload,
                    'is_adhoc' => $data->isAdhoc,
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                ]));
            } catch (UniqueConstraintViolationException) {
                $client = $this->lockClient($source, $data->externalCode)
                    ?? throw new RuntimeException(sprintf('Client %s collided on insert but cannot be found.', $data->externalCode));
            }
        }

        $client->fill(array_filter([
            'name' => $data->name,
            'email' => $data->email,
            'phone' => $data->phone,
            'address' => $data->address,
            'registration_no' => $data->registrationNo,
        ], static fn (?string $value): bool => $value !== null));
        $client->fill(['raw_payload' => $data->rawPayload, 'last_seen_at' => now()])->save();

        return $client;
    }

    private function excludeIfClientExcluded(BillableItem $item, SourceClient $client): void
    {
        if (! $client->is_excluded || ! $item->status->canTransitionTo(ItemStatus::Excluded)) {
            return;
        }

        $item->transitionTo(ItemStatus::Excluded, [
            'excluded_at' => now(),
            'excluded_by' => null,
            'excluded_reason' => self::EXCLUDED_CLIENT_REASON,
            'exclusion_kind' => ExclusionKind::ClientExcluded,
        ]);
    }

    private function lockPending(int $rawRecordId): ?RawRecord
    {
        $record = RawRecord::query()->with(['source', 'importBatch'])->lockForUpdate()->find($rawRecordId);

        return $record instanceof RawRecord && $record->status === RawRecordStatus::Pending ? $record : null;
    }

    private function lockItem(Source $source, string $externalRef): ?BillableItem
    {
        return BillableItem::query()
            ->with(['sourceClient', 'importBatch'])
            ->where('source_id', $source->id)
            ->where('external_ref', $externalRef)
            ->lockForUpdate()
            ->first();
    }

    private function lockClient(Source $source, string $externalCode): ?SourceClient
    {
        return SourceClient::query()
            ->where('source_id', $source->id)
            ->where('external_code', $externalCode)
            ->lockForUpdate()
            ->first();
    }

    private function rejectLocked(int $rawRecordId, Rejection $rejection): ?RawRecordStatus
    {
        $record = $this->lockPending($rawRecordId);

        return $record instanceof RawRecord ? $this->finish($record, RawRecordStatus::Rejected, rejection: $rejection) : null;
    }

    private function finish(RawRecord $record, RawRecordStatus $status, ?BillableItem $item = null, ?Rejection $rejection = null, ?RawRecordReason $reason = null): RawRecordStatus
    {
        $record->fill([
            'status' => $status,
            'reason_code' => $rejection->reason ?? $reason,
            'errors' => $rejection?->errorsArray(),
            'billable_item_id' => $item instanceof BillableItem ? $item->id : $record->billable_item_id,
        ])->save();

        $counter = $status->batchCounter();

        if ($counter !== null) {
            ImportBatch::query()->whereKey($record->import_batch_id)->increment($counter);
        }

        return $status;
    }
}
