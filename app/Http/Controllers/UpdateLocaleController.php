<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Account\UpdateLocale;
use App\Enums\Locale;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class UpdateLocaleController extends Controller
{
    public function __invoke(Request $request, UpdateLocale $updateLocale): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $updateLocale->handle($user, $request->input('locale'));

            return back();
        }

        /** @var array{locale: string} $validated */
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::enum(Locale::class)],
        ]);

        $request->session()->put(SetLocale::SESSION_KEY, $validated['locale']);

        return back();
    }
}
