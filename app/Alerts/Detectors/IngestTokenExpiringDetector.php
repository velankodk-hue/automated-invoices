<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Models\Source;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * An active source whose import (MCP) tokens all expire within token_expiry_warning_days, or
 * have expired. Per source, not per token: once a new token is made, the old one expiring
 * doesn't matter. A source without any token isn't reported (not set up yet).
 */
final class IngestTokenExpiringDetector implements AlertDetector
{
    public function condition(): AlertCondition
    {
        return AlertCondition::IngestTokenExpiring;
    }

    public function detect(): array
    {
        $warnFrom = CarbonImmutable::now()->addDays((int) config('operations.token_expiry_warning_days'));
        $subjects = [];

        $tokens = PersonalAccessToken::query()
            ->join('users', 'users.id', '=', 'personal_access_tokens.tokenable_id')
            ->where('personal_access_tokens.tokenable_type', (new User)->getMorphClass())
            ->whereNotNull('users.service_source_id')
            ->get(['users.service_source_id', 'personal_access_tokens.expires_at'])
            ->groupBy('service_source_id');

        $sources = Source::query()->where('is_active', true)->whereIn('id', $tokens->keys())->orderBy('id')->get(['id', 'name']);

        foreach ($sources as $source) {
            $expiries = $tokens->get($source->id)?->pluck('expires_at') ?? collect();

            // A token without an expiry never runs out.
            if ($expiries->contains(null)) {
                continue;
            }

            $latest = $expiries->map(static fn (DateTimeInterface $at): CarbonImmutable => CarbonImmutable::instance($at))->max();

            if ($latest instanceof CarbonImmutable && $latest->lessThan($warnFrom)) {
                $subjects[] = new AlertSubject('source:'.$source->id, [
                    'source' => $source->name,
                    'expires_at' => $latest->toIso8601String(),
                    'expired' => $latest->isPast() ? 1 : 0,
                ]);
            }
        }

        return $subjects;
    }
}
