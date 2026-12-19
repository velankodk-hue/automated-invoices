<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AlertCondition;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\AlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A condition that needs a person, for one subject ("source:1", "item:42", "queue:economic").
 * Only one open alert per (condition, subject): the database enforces it through active_key.
 *
 * @property int $id
 * @property AlertCondition $condition
 * @property string $subject_key
 * @property array<string, int|string|null>|null $context what the notification names (a source, a hire ref…)
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $last_notified_at
 * @property CarbonImmutable|null $resolved_at
 */
#[Fillable(['condition', 'subject_key', 'context', 'opened_at', 'last_notified_at', 'resolved_at'])]
#[WithoutTimestamps]
final class Alert extends Model
{
    /** @use HasFactory<AlertFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'context' => null,
        'last_notified_at' => null,
        'resolved_at' => null,
    ];

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'condition' => AlertCondition::class,
            'context' => 'array',
            'opened_at' => 'immutable_datetime',
            'last_notified_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
