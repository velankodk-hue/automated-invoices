<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Actions\Ingest\CreateIngestToken;
use App\Models\Source;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Mcp\Request;

/**
 * Every ingest tool acts for one source, and only with a bearer token of that source's
 * service user holding ingest:<source key> (sanctum.guard is empty, so a browser session
 * never authenticates here and every user arrives with a token). The answer is the same whether the source
 * doesn't exist or the token isn't for it, so tokens can't probe for sources.
 */
trait AuthorizesSourceIngest
{
    /**
     * @throws AuthorizationException
     */
    protected function authorizedSource(Request $request, bool $mustBeActive = true): Source
    {
        $key = $request->get('source');
        $key = is_string($key) ? trim($key) : '';
        $user = $request->user();
        $source = $key === '' ? null : Source::query()->where('key', $key)->first();

        if (! $source instanceof Source
            || ! $user instanceof User
            || ! $user->is_active
            || $user->service_source_id !== $source->id
            || ! $user->tokenCan(CreateIngestToken::ability($source))) {
            throw new AuthorizationException(sprintf('This token may not ingest for source "%s".', $key));
        }

        if ($mustBeActive && ! $source->is_active) {
            throw new AuthorizationException(sprintf('Source "%s" is not active; an administrator can activate it in Settings → Sources.', $key));
        }

        return $source;
    }
}
