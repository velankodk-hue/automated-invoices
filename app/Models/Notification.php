<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Laravel's database notification, stored with microseconds: one alert check sends its
 * notifications within the same second, and the bell lists them in the order they were sent.
 *
 * @property string $id
 * @property string $type
 * @property array<string, mixed> $data
 * @property CarbonInterface|null $read_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable(['id', 'type', 'data', 'read_at'])]
// Guarded like every model here: the parent unguards everything; the channel fills only these.
#[Guarded(['*'])]
final class Notification extends DatabaseNotification
{
    use StoresMicroseconds;
}
