<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\LocationRole;
use App\Enums\TripScope;
use App\Enums\TripScopeMethod;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\ItemLocation;
use App\Models\Source;
use App\Models\SourceClient;
use App\Models\User;
use App\Support\PlaceholderAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BillableItem>
 */
final class BillableItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ref = fake()->unique()->numerify('H#####');
        $payload = ['hire' => ['hire_ref' => $ref, 'hire_status' => 'Hire Complete']];

        return [
            'source_id' => Source::factory(),
            'external_ref' => $ref,
            'booking_ref' => fake()->numerify('B####'),
            'import_batch_id' => fn (array $attributes): int => ImportBatch::factory()->create(['source_id' => $attributes['source_id']])->id,
            'source_client_id' => fn (array $attributes): int => SourceClient::factory()->create(['source_id' => $attributes['source_id']])->id,
            'status' => ItemStatus::Received,
            'status_in_source' => 'Hire Complete',
            'service_type' => 'Transfer',
            'service_started_at' => now()->subDays(2),
            'source_time_zone' => 'Europe/Copenhagen',
            'source_city' => 'Copenhagen',
            'pickup_address' => 'Copenhagen Airport, Kastrup, Denmark, 2770',
            'dropoff_address' => 'Nyhavn 1, Copenhagen, Denmark, 1051',
            'trip_scope' => TripScope::Domestic,
            'currency' => 'EUR',
            'amount_minor' => 42_500,
            'payload' => $payload,
            'data_hash' => fake()->sha256(),
        ];
    }

    /**
     * Everything on the item (batch, client) belongs to $source.
     */
    public function forSource(Source $source): static
    {
        return $this->state(['source_id' => $source->id]);
    }

    public function blocked(int $openBlockers = 1): static
    {
        return $this->state(['status' => ItemStatus::Blocked, 'open_blocker_count' => $openBlockers]);
    }

    public function queued(): static
    {
        return $this->state(['status' => ItemStatus::Queued]);
    }

    public function creatingDraft(): static
    {
        return $this->state(['status' => ItemStatus::CreatingDraft]);
    }

    public function draftCreated(): static
    {
        return $this->state(['status' => ItemStatus::DraftCreated]);
    }

    public function failed(): static
    {
        return $this->state(['status' => ItemStatus::Failed, 'retry_required_at' => now()]);
    }

    public function excluded(string $reason = 'Excluded in a test.'): static
    {
        return $this->state([
            'status' => ItemStatus::Excluded,
            'excluded_at' => now(),
            'excluded_by' => User::factory(),
            'excluded_reason' => $reason,
            'exclusion_kind' => ExclusionKind::Manual,
        ]);
    }

    /** Countries resolved, as the blocker engine needs before it checks a hire. */
    public function resolved(TripScope $scope = TripScope::Domestic): static
    {
        return $this->state(['trip_scope' => $scope, 'trip_scope_method' => $scope === TripScope::Unresolved ? null : TripScopeMethod::Locations, 'trip_scope_resolved_at' => now()]);
    }

    /** Countries not resolved yet, as right after ingest. */
    public function withoutTripScope(): static
    {
        return $this->state(['trip_scope' => TripScope::Unresolved, 'trip_scope_method' => null, 'trip_scope_resolved_at' => null]);
    }

    public function withoutAmount(): static
    {
        return $this->state(['amount_minor' => null]);
    }

    /**
     * Pickup, stops and drop-off in route order: the first address is the pickup, the last
     * the drop-off, everything between a stop.
     *
     * @param  list<string>  $addresses  at least two
     */
    public function withLocations(array $addresses): static
    {
        $last = count($addresses) - 1;

        return $this
            ->state(['pickup_address' => $addresses[0], 'dropoff_address' => $addresses[$last]])
            ->afterCreating(function (BillableItem $item) use ($addresses, $last): void {
                foreach ($addresses as $sequence => $address) {
                    ItemLocation::factory()->for($item)->create([
                        'sequence' => $sequence,
                        'role' => match ($sequence) {
                            0 => LocationRole::Pickup,
                            $last => LocationRole::Dropoff,
                            default => LocationRole::Stop,
                        },
                        'address' => $address,
                        'is_placeholder' => PlaceholderAddress::is($address),
                    ]);
                }
            });
    }
}
