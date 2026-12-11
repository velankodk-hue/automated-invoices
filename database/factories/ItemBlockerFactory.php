<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\ItemBlocker;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemBlocker>
 */
final class ItemBlockerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'billable_item_id' => BillableItem::factory(),
            'type' => BlockerType::CustomerNotLinked,
            'kind' => fn (array $attributes): string => BlockerType::from($attributes['type'] instanceof BlockerType ? $attributes['type']->value : $attributes['type'])->kind()->value,
            'field' => 'client.code',
            'message_key' => 'Client not linked',
            'detected_at' => now(),
        ];
    }

    public function ofType(BlockerType $type, ?string $field = null): static
    {
        return $this->state(['type' => $type, 'field' => $field, 'message_key' => $type->labelKey()]);
    }

    public function raised(): static
    {
        return $this->ofType(BlockerType::EconomicRejected, 'invoice');
    }

    public function resolved(BlockerResolution $resolution = BlockerResolution::Fixed): static
    {
        return $this->state([
            'resolved_at' => now(),
            'resolved_by' => User::factory(),
            'resolution' => $resolution,
        ]);
    }
}
