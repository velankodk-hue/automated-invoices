<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\Permission;
use App\Jobs\FindCustomerCandidatesJob;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * "Search again" for one client, or "Find candidates for all unlinked" (go-live matching):
 * queues the lookup job per client. Each requested client is stamped, so the screen can show
 * how many lookups have finished since.
 */
final readonly class RequestCustomerLookup
{
    /**
     * @param  SourceClient|null  $client  null: every unlinked client
     * @return int the lookups queued
     *
     * @throws ValidationException without a connected agreement
     */
    public function handle(User $actor, ?SourceClient $client = null): int
    {
        Gate::forUser($actor)->authorize(Permission::CustomersLink->value);

        $agreement = EconomicAgreement::current();

        if ($agreement?->isConnected() !== true) {
            throw ValidationException::withMessages(['lookup' => __('Connect e-conomic before searching for customers.')]);
        }

        $now = CarbonImmutable::now();
        $query = self::unlinked($agreement)->where('is_adhoc', false);

        if ($client instanceof SourceClient) {
            $query->whereKey($client->id);
        }

        $ids = array_values(array_map(intval(...), $query->pluck('id')->all()));

        if ($ids === []) {
            return 0;
        }

        if (! $client instanceof SourceClient) {
            // Go-live's progress counts this request; one client's "Search again" leaves it alone.
            SourceClient::query()->whereIn('id', $ids)->update(['candidates_requested_at' => $now]);
        }

        foreach ($ids as $id) {
            dispatch(new FindCustomerCandidatesJob($id));
        }

        return count($ids);
    }

    /**
     * Clients not excluded and without an active mapping on the agreement.
     *
     * @return Builder<SourceClient>
     */
    public static function unlinked(EconomicAgreement $agreement): Builder
    {
        return SourceClient::query()
            ->where('is_excluded', false)
            ->whereDoesntHave('customerMappings', static fn (Builder $mappings) => $mappings
                ->where('economic_agreement_id', $agreement->id)
                ->whereNull('invalidated_at'));
    }

    /**
     * Progress of the latest "find candidates for all": lookups done of those requested.
     *
     * @return array{done: int, total: int}|null null when none was requested
     */
    public static function progress(): ?array
    {
        $latest = SourceClient::query()->max('candidates_requested_at');

        // An hour on, lookups still not done have given up (their failures are logged): stop polling.
        if ($latest === null || CarbonImmutable::parse($latest)->lt(CarbonImmutable::now()->subHour())) {
            return null;
        }

        $requested = SourceClient::query()->where('candidates_requested_at', $latest);
        $total = (clone $requested)->count();
        $done = (clone $requested)->whereColumn('candidates_checked_at', '>=', 'candidates_requested_at')->count();

        return ['done' => $done, 'total' => $total];
    }
}
