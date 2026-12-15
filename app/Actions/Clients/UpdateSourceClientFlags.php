<?php

declare(strict_types=1);

namespace App\Actions\Clients;

use App\Actions\Items\UnexcludeItem;
use App\Blockers\BlockerEngine;
use App\Enums\AuditEvent;
use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Events\SourceClientUpdated;
use App\Ingestion\RecordProcessor;
use App\Models\BillableItem;
use App\Models\SourceClient;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * A client's flags: may pay by link, ad hoc, excluded. Excluding the client excludes its open
 * hires (marked client_excluded); switching it off includes exactly those again, never a hire
 * a person excluded. All the client's open hires are checked again (queued); the hire on screen
 * is checked now.
 */
final readonly class UpdateSourceClientFlags
{
    public const array FLAGS = ['may_pay_by_link', 'is_adhoc', 'is_excluded'];

    public function __construct(private BlockerEngine $engine) {}

    /**
     * @param  array{may_pay_by_link?: bool, is_adhoc?: bool, is_excluded?: bool}  $flags
     */
    public function handle(User $actor, SourceClient $client, array $flags, ?BillableItem $onScreen = null): void
    {
        Gate::forUser($actor)->authorize(Permission::CustomersLink->value);

        // Switching the exclusion excludes or re-includes the client's hires in bulk.
        if (array_key_exists('is_excluded', $flags) && $flags['is_excluded'] !== $client->is_excluded) {
            Gate::forUser($actor)->authorize(Permission::ItemsExclude->value);
        }

        $changed = DB::transaction(function () use ($actor, $client, $flags): bool {
            $locked = SourceClient::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            $old = $locked->only(self::FLAGS);
            $locked->fill(array_intersect_key($flags, array_flip(self::FLAGS)));

            if (! $locked->isDirty(self::FLAGS)) {
                return false;
            }

            $locked->save();
            $new = $locked->only(self::FLAGS);
            $changedKeys = array_keys(array_diff_assoc($new, $old));

            $hires = [];

            if ($locked->wasChanged('is_excluded')) {
                $hires = $locked->is_excluded ? $this->excludeOpenItems($actor, $locked) : $this->includeClientExcludedItems($locked);
            }

            Audit::record(AuditEvent::ClientFlagsChanged, $locked, [
                'old' => array_intersect_key($old, array_flip($changedKeys)),
                'new' => array_intersect_key($new, array_flip($changedKeys)),
                ...($hires === [] ? [] : ['hires' => $hires]),
            ], $actor);

            SourceClientUpdated::dispatch($locked);
            $client->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($changed && $onScreen instanceof BillableItem) {
            // A client setting is no fix on this hire, so a failed hire stays for a person to retry.
            $this->engine->evaluate([$onScreen->id]);
        }
    }

    /**
     * @return list<string> the refs of the hires excluded
     */
    private function excludeOpenItems(User $actor, SourceClient $client): array
    {
        $items = BillableItem::query()
            ->where('source_client_id', $client->id)
            ->whereIn('status', BlockerEngine::OPEN_STATUSES)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($items as $item) {
            $item->transitionTo(ItemStatus::Excluded, [
                'excluded_at' => now(),
                'excluded_by' => $actor->id,
                'excluded_reason' => RecordProcessor::EXCLUDED_CLIENT_REASON,
                'exclusion_kind' => ExclusionKind::ClientExcluded,
            ]);
        }

        return array_values($items->map(static fn (BillableItem $item): string => $item->external_ref)->all());
    }

    /**
     * @return list<string> the refs of the hires included again
     */
    private function includeClientExcludedItems(SourceClient $client): array
    {
        $items = BillableItem::query()
            ->where('source_client_id', $client->id)
            ->where('status', ItemStatus::Excluded)
            ->where('exclusion_kind', ExclusionKind::ClientExcluded)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($items as $item) {
            $item->transitionTo(ItemStatus::Received, UnexcludeItem::cleared());
        }

        return array_values($items->map(static fn (BillableItem $item): string => $item->external_ref)->all());
    }
}
