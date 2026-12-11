<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LocationRole;
use App\Models\BillableItem;
use App\Models\ItemLocation;
use App\Support\AddressHash;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemLocation>
 */
final class ItemLocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'billable_item_id' => BillableItem::factory(),
            'sequence' => 0,
            'role' => LocationRole::Pickup,
            'address' => fake()->streetAddress().', Copenhagen, Denmark, 1050',
            // From the final address, so overriding only 'address' keeps the hash right.
            'address_hash' => fn (array $attributes): string => AddressHash::of($attributes['address']),
            'is_placeholder' => false,
        ];
    }

    public function placeholder(string $text = 'As directed'): static
    {
        return $this->state(['address' => $text, 'is_placeholder' => true]);
    }
}
