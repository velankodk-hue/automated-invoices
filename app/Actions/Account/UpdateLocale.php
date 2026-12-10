<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\Locale;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class UpdateLocale
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user, mixed $locale): Locale
    {
        // mixed: the value comes straight from a request and is validated here.
        Validator::make(['locale' => $locale], [
            'locale' => ['required', 'string', Rule::enum(Locale::class)],
        ])->validate();

        $user->locale = Locale::from((string) $locale);
        $user->save();

        return $user->locale;
    }
}
