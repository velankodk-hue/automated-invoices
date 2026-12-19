<?php

declare(strict_types=1);

use App\Livewire\Pages\Account;
use App\Livewire\Pages\Settings;
use App\Livewire\Settings\ApiLogs;
use App\Livewire\Settings\Users;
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
        preg_match_all("/(?:__|trans_choice)\\('((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $matches);
        foreach ($matches[1] as $key) {
            $keys[] = stripslashes($key);
        }

        // Keys with an apostrophe are written in double quotes.
        preg_match_all('/(?:__|trans_choice)\\("((?:[^"\\\\$]|\\\\.)*)"/', $file->getContents(), $matches);
        foreach ($matches[1] as $key) {
            $keys[] = stripcslashes($key);
        }
    }

    // Blocker messages are stored as keys and translated when shown (ItemBlocker::message()).
    foreach (Finder::create()->files()->name('*.php')->in(app_path('Blockers/Rules')) as $file) {
        preg_match_all('/new BlockerViolation\\((?:[^;]*?)\\)\\]?;/s', $file->getContents(), $calls);
        foreach ($calls[0] as $call) {
            preg_match_all("/'(?=[^']* )([A-Za-z](?:[^'\\\\]|\\\\.)*[.?])'/", $call, $matches);
            foreach ($matches[1] as $key) {
                $keys[] = stripslashes($key);
            }
        }
    }

    // Alert notifications are stored as keys and translated when shown (AlertMessage::render()):
    // a key followed by its values, and the per-hire titles (plural forms).
    $alertMessage = (string) file_get_contents(app_path('Alerts/AlertMessage.php'));
    preg_match_all("/\\[\\s*'((?:[^'\\\\]|\\\\.)*)',\\s*\\[/", $alertMessage, $alertKeys);
    preg_match_all("/=> '((?:[^'\\\\]|\\\\.)*\\|(?:[^'\\\\]|\\\\.)*)'/", $alertMessage, $alertChoices);
    array_push($keys, ...array_map(stripslashes(...), [...$alertKeys[1], ...$alertChoices[1]]));

    // Menu labels: read from the source, because MainMenu hides items the (absent) user can't open.
    preg_match_all("/new MenuItem\\('[^']+', '([^']+)'/", (string) file_get_contents(app_path('Support/Navigation/MainMenu.php')), $menuLabels);
    array_push($keys, ...$menuLabels[1]);

    return array_values(array_unique([
        ...$keys,
        ...array_values(Settings::TABS),
        ...array_values(Settings::USER_SECTIONS),
        ...array_values(Settings::LOG_SECTIONS),
        ...array_values(App\Livewire\Settings\Addresses::SECTIONS),
        ...App\Support\AuditEntryPresenter::translationKeys(),
        ...array_values(Account::TABS),
        ...array_values(Users::STATUSES),
        ...array_values(ApiLogs::OUTCOMES),
        ...array_values(App\Livewire\Hires\HireSheet::PRICE_PARTS),
        ...array_values(App\Actions\Duplicates\CheckDuplicateInvoice::MESSAGES),
        ...array_values(App\Actions\Invoicing\CreateDraftInvoice::MESSAGES),
    ]));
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
