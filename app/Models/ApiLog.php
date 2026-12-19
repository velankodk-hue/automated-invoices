<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ApiService;
use App\Models\Concerns\StoresMicroseconds;
use App\Settings\RetentionSettings;
use Carbon\CarbonImmutable;
use Database\Factories\ApiLogFactory;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One call to an external API, without tokens. Pruned after RetentionSettings::$api_logs_days
 * (180 by default) by retention:prune.
 *
 * @property int $id
 * @property ApiService $service
 * @property string $method
 * @property string $endpoint
 * @property int|null $status_code
 * @property int|null $duration_ms
 * @property array<array-key, mixed>|null $request_body
 * @property array<array-key, mixed>|null $response_body
 * @property string|null $error
 * @property string|null $correlation_id
 * @property string|null $remote_log_id
 * @property int|null $user_id the signed-in user who caused the call; null for jobs and commands
 * @property string|null $loggable_type
 * @property int|null $loggable_id
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
#[Fillable(['service', 'method', 'endpoint', 'status_code', 'duration_ms', 'request_body', 'response_body', 'error', 'correlation_id', 'remote_log_id', 'user_id', 'loggable_type', 'loggable_id'])]
// Its own connection to the same database, so a log row survives when the transaction
// around the API call rolls back (config/database.php).
#[Connection('logs')]
final class ApiLog extends Model
{
    /** @use HasFactory<ApiLogFactory> */
    use HasFactory;

    use MassPrunable;
    use StoresMicroseconds;

    public const UPDATED_AT = null;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'status_code' => null,
        'duration_ms' => null,
        'request_body' => null,
        'response_body' => null,
        'error' => null,
        'correlation_id' => null,
        'remote_log_id' => null,
        'user_id' => null,
        'loggable_type' => null,
        'loggable_id' => null,
    ];

    /**
     * Rows older than the retention setting; none while that prune is switched off.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $settings = app(RetentionSettings::class);

        if (! $settings->api_logs_enabled) {
            return self::query()->whereRaw('1 = 0');
        }

        return self::query()->where('created_at', '<', CarbonImmutable::now()->subDays($settings->api_logs_days));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function loggable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Related models (the user) live on the default connection: through the logs
     * connection they would not see rows the current transaction has not committed yet.
     *
     * @template TRelatedModel of Model
     *
     * @param  class-string<TRelatedModel>  $class
     * @return TRelatedModel
     */
    protected function newRelatedInstance($class)
    {
        $instance = new $class;

        if ($instance->getConnectionName() === null) {
            $instance->setConnection((string) config('database.default'));
        }

        return $instance;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service' => ApiService::class,
            'status_code' => 'integer',
            'duration_ms' => 'integer',
            'request_body' => 'array',
            'response_body' => 'array',
            'user_id' => 'integer',
            'loggable_id' => 'integer',
        ];
    }
}
