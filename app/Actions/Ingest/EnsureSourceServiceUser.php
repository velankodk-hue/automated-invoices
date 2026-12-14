<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The source's service user (e.g. "cds-scheduler"), created on the first token. It has no
 * role and a random password nobody knows; web login refuses it anyway.
 */
final class EnsureSourceServiceUser
{
    public function handle(Source $source): User
    {
        return DB::transaction(function () use ($source): User {
            $existing = User::query()->where('service_source_id', $source->id)->lockForUpdate()->first();

            if ($existing instanceof User) {
                return $existing;
            }

            $user = new User([
                'name' => $source->key.'-scheduler',
                'email' => $source->key.'-scheduler@service.invalid',
                'password' => Str::password(64),
            ]);
            $user->forceFill(['service_source_id' => $source->id])->save();

            return $user;
        });
    }
}
