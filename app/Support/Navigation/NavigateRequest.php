<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use Illuminate\Http\Request;

/**
 * Recognises the page fetches wire:navigate makes (and its hover prefetches).
 */
final class NavigateRequest
{
    public const string HEADER = 'X-Livewire-Navigate';

    public static function is(Request $request): bool
    {
        return $request->hasHeader(self::HEADER);
    }
}
