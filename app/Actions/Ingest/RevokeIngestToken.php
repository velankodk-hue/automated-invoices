<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Enums\AuditEvent;
use App\Models\Source;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Deletes one of the source's MCP tokens; the next call with it gets 401.
 */
final class RevokeIngestToken
{
    /**
     * @throws ValidationException when the token isn't one of this source's
     */
    public function handle(User $actor, Source $source, int $tokenId): void
    {
        DB::transaction(function () use ($actor, $source, $tokenId): void {
            $token = PersonalAccessToken::query()
                ->whereKey($tokenId)
                ->where('tokenable_type', (new User)->getMorphClass())
                ->whereIn('tokenable_id', User::query()->where('service_source_id', $source->id)->select('id'))
                ->first();

            if (! $token instanceof PersonalAccessToken) {
                throw ValidationException::withMessages(['token' => __('This token no longer exists.')]);
            }

            $token->delete();

            Audit::record(AuditEvent::IngestTokenRevoked, $source, ['token_name' => $token->name], $actor);
        });
    }
}
