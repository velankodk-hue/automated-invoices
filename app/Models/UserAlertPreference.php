<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AlertCondition;
use App\Enums\AlertDelivery;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's own choice for one alert condition. Without a row the condition's default applies.
 *
 * @property int $id
 * @property int $user_id
 * @property AlertCondition $condition
 * @property AlertDelivery $delivery
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'condition', 'delivery'])]
final class UserAlertPreference extends Model
{
    use StoresMicroseconds;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'condition' => AlertCondition::class,
            'delivery' => AlertDelivery::class,
        ];
    }
}
