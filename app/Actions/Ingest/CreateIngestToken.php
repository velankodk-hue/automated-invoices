<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Enums\AuditEvent;
use App\Models\Source;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * A Sanctum token for the source's service user with exactly one ability,
 * ingest:<source key>, and an expiry. The plain text is returned once and never stored.
 */
final readonly class CreateIngestToken
{
    public const int DEFAULT_DAYS = 365;

    public const int MAX_DAYS = 730;

    public function __construct(private EnsureSourceServiceUser $serviceUser) {}

    public static function ability(Source $source): string
    {
        return 'ingest:'.$source->key;
    }

    /**
     * @return string the plain-text token, shown to the admin once
     */
    public function handle(User $actor, Source $source, string $name, int $days = self::DEFAULT_DAYS): string
    {
        /** @var array{name: string, days: int} $validated */
        $validated = Validator::make(['name' => trim($name), 'days' => $days], [
            'name' => ['required', 'string', 'max:100'],
            'days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_DAYS],
        ])->validate();

        return DB::transaction(function () use ($actor, $source, $validated): string {
            $expiresAt = now()->addDays($validated['days']);
            $token = $this->serviceUser->handle($source)->createToken($validated['name'], [self::ability($source)], $expiresAt);

            Audit::record(AuditEvent::IngestTokenCreated, $source, [
                'token_name' => $validated['name'],
                'expires_at' => $expiresAt->toDateString(),
            ], $actor);

            return $token->plainTextToken;
        });
    }
}
