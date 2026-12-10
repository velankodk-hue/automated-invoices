<?php

declare(strict_types=1);

use App\Livewire\Pages\Account;
use App\Livewire\Pages\Settings;
use App\Support\Navigation\MainMenu;
use Symfony\Component\Finder\Finder;

/**
 * @return array<string, string>
 */
function translations(string $locale): array
{
    /** @var array<string, string> $lines */
    $lines = json_decode((string) file_get_contents(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);

    return $lines;
}

/**
 * Literal keys passed to __() in app/ and resources/views (the dev gallery is English-only).
 *
 * @return list<string>
 */
function usedTranslationKeys(): array
{
    $keys = [];
    $files = Finder::create()->files()->name('*.php')
        ->in([app_path(), resource_path('views')])
        ->notPath('#(^|/)(Dev|dev)/#');

    foreach ($files as $file) {
        preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $matches);
        foreach ($matches[1] as $key) {
            $keys[] = stripslashes($key);
        }
    }

    $menu = new MainMenu;
    foreach ([...$menu->main(), ...$menu->footer()] as $item) {
        $keys[] = $item->label;
    }

    return array_values(array_unique([...$keys, ...array_values(Settings::TABS), ...array_values(Account::TABS)]));
}

it('has the same keys in English and Danish', function (): void {
    expect(array_keys(translations('da')))->toEqualCanonicalizing(array_keys(translations('en')));
});

it('has a Danish translation for every string the app uses', function (): void {
    $danish = translations('da');
    $missing = array_values(array_filter(usedTranslationKeys(), fn (string $key): bool => ! array_key_exists($key, $danish)));

    expect($missing)->toBe([]);
});

it('has no empty Danish translations', function (): void {
    expect(array_filter(translations('da'), fn (string $line): bool => trim($line) === ''))->toBe([]);
});
