<?php

declare(strict_types=1);

namespace App\Services\Geo;

use App\Support\MatchText;
use Locale;
use ResourceBundle;
use RuntimeException;

/**
 * Builds the source of App\Services\Geo\CountryNames from ext-intl (ICU): every ISO 3166
 * country's name in English and the languages CDS addresses use, plus spellings ICU doesn't
 * give. Run by `php artisan geo:generate-country-names`; the output is committed, so the
 * resolver never depends on the ICU version of the server it runs on.
 */
final class CountryNamesGenerator
{
    /** English first: when two languages give one name different countries, the earlier language wins. */
    public const array LANGUAGES = ['en', 'da', 'nb', 'sv', 'fi', 'is', 'de', 'fr', 'nl', 'it', 'es', 'pt', 'pl', 'cs', 'hu', 'el'];

    /** Spellings ICU doesn't give, or gives differently; they win over ICU's names. */
    public const array EXTRAS = [
        'UK' => 'GB', 'U.K.' => 'GB', 'United Kingdom' => 'GB', 'Great Britain' => 'GB',
        'England' => 'GB', 'Scotland' => 'GB', 'Wales' => 'GB', 'Northern Ireland' => 'GB',
        'Holland' => 'NL', 'The Netherlands' => 'NL', 'Czechia' => 'CZ', 'Czech Republic' => 'CZ',
        'UAE' => 'AE', 'U.A.E.' => 'AE', 'USA' => 'US', 'U.S.A.' => 'US', 'United States' => 'US',
        'United States of America' => 'US', 'Turkey' => 'TR', 'Türkiye' => 'TR',
        'Hong Kong' => 'HK', 'Macao' => 'MO', 'Macau' => 'MO',
    ];

    /**
     * Two-letter codes in ICU's region list that are not countries: groupings (EU, EZ, UN, QO, ZZ),
     * the exceptionally reserved codes (AC, CP, CQ, DG, EA, IC, TA: parts of other countries, e.g.
     * the Canary Islands are Spain) and pseudo-locales (XA, XB). Kosovo (XK) stays.
     */
    private const array NOT_COUNTRIES = ['EU', 'EZ', 'UN', 'QO', 'ZZ', 'AC', 'CP', 'CQ', 'DG', 'EA', 'IC', 'TA', 'XA', 'XB'];

    /**
     * ICU names that are everyday words in the addresses we see, so they would resolve operator
     * notes: "inde" is French for India and Danish for "inside" ("inde i gården").
     */
    private const array IGNORED = ['inde'];

    /** Shorter names match too much ("Man", "Iran" is 4 and kept); the extras are exempt. */
    private const int MIN_LENGTH = 4;

    /** @var list<string> */
    private array $collisions = [];

    /**
     * @return list<string> ISO 3166-1 alpha-2 codes ICU knows as countries or territories
     */
    public function codes(): array
    {
        // ICU's region list holds current codes only; Locale::getDisplayRegion() also names
        // withdrawn ones (YU, SU, RH…), which would shadow the countries that replaced them.
        $bundle = ResourceBundle::create('en', 'ICUDATA-region');
        $countries = $bundle instanceof ResourceBundle ? $bundle->get('Countries') : null;

        if (! $countries instanceof ResourceBundle) {
            throw new RuntimeException('ext-intl has no region list (ICUDATA-region).');
        }

        $codes = [];

        foreach ($countries as $code => $name) {
            $code = (string) $code;

            if (preg_match('/^[A-Z]{2}$/', $code) === 1 && ! in_array($code, self::NOT_COUNTRIES, true)) {
                $codes[] = $code;
            }
        }

        sort($codes);

        return $codes;
    }

    /**
     * @return array<string, string> match-form name => code, sorted by name
     */
    public function names(): array
    {
        $this->collisions = [];
        $names = [];

        foreach (self::EXTRAS as $name => $code) {
            $names[MatchText::of($name)] = $code;
        }

        $extras = $names;

        foreach (self::LANGUAGES as $language) {
            foreach ($this->codes() as $code) {
                $displayName = Locale::getDisplayRegion('-'.$code, $language);

                if ($displayName === false) {
                    continue;
                }

                foreach ($this->variants($displayName) as $name) {
                    if (strlen(str_replace(' ', '', $name)) < self::MIN_LENGTH || in_array($name, self::IGNORED, true)) {
                        continue;
                    }

                    if (! array_key_exists($name, $names)) {
                        $names[$name] = $code;
                    } elseif ($names[$name] !== $code && ! array_key_exists($name, $extras)) {
                        $this->collisions[] = sprintf('"%s" (%s) is %s, not %s', $name, $language, $names[$name], $code);
                    }
                }
            }
        }

        ksort($names, SORT_STRING);

        return $names;
    }

    /**
     * Names that two languages give to different countries, from the last names() call.
     *
     * @return list<string>
     */
    public function collisions(): array
    {
        return array_values(array_unique($this->collisions));
    }

    public function source(): string
    {
        $names = $this->names();
        $codes = $this->codes();
        $maxWords = max(1, ...array_map(static fn (string $name): int => substr_count($name, ' ') + 1, array_keys($names)));

        $lines = array_map(
            static fn (string $name, string $code): string => sprintf("        '%s' => '%s',", $name, $code),
            array_keys($names),
            $names,
        );

        $codeLines = implode("\n", array_map(
            static fn (array $chunk): string => '        '.implode(' ', array_map(static fn (string $code): string => "'{$code}',", $chunk)),
            array_chunk($codes, 16),
        ));

        $languages = implode(', ', self::LANGUAGES);
        $icu = INTL_ICU_VERSION;
        $fingerprint = substr(hash('sha256', serialize($names)), 0, 16);
        $nameLines = implode("\n", $lines);

        return <<<PHP
            <?php

            declare(strict_types=1);

            namespace App\\Services\\Geo;

            /**
             * Country names in match form (App\\Support\\MatchText) => ISO 3166-1 alpha-2 code.
             *
             * GENERATED: do not edit by hand. Regenerate with `php artisan geo:generate-country-names`
             * (source: App\\Services\\Geo\\CountryNamesGenerator, ext-intl ICU {$icu}; languages: {$languages};
             * plus CountryNamesGenerator::EXTRAS). After regenerating, run `php artisan geo:resolve --all`:
             * the fingerprint changes, so cached rule results are recomputed.
             */
            final class CountryNames
            {
                public const string FINGERPRINT = '{$fingerprint}';

                /** The most words in one name, for matching word sequences. */
                public const int MAX_WORDS = {$maxWords};

                /** @var list<string> */
                public const array CODES = [
            {$codeLines}
                ];

                /** @var array<string, string> */
                public const array NAMES = [
            {$nameLines}
                ];

                public static function codeFor(string \$matchName): ?string
                {
                    return self::NAMES[\$matchName] ?? null;
                }

                public static function isCode(string \$code): bool
                {
                    return in_array(\$code, self::CODES, true);
                }

                /**
                 * The country's name in the given (or the current) locale, e.g. "Danmark" in Danish.
                 */
                public static function label(string \$code, ?string \$locale = null): string
                {
                    \$label = \\Locale::getDisplayRegion('-'.\$code, \$locale ?? app()->getLocale());

                    return \$label === false || \$label === '' ? \$code : \$label;
                }
            }

            PHP;
    }

    /**
     * ICU's name plus the forms addresses use: "Bosnia & Herzegovina" also as "Bosnia and
     * Herzegovina", "Myanmar (Burma)" also as "Myanmar" and "Burma".
     *
     * @return list<string> in match form
     */
    private function variants(string $name): array
    {
        $variants = [$name, str_replace('&', 'and', $name)];

        if (preg_match('/^(.*?)\s*\((.*)\)\s*$/u', $name, $matches) === 1) {
            $variants[] = $matches[1];
            $variants[] = $matches[2];
        }

        return array_values(array_unique(array_filter(array_map(MatchText::of(...), $variants), static fn (string $variant): bool => $variant !== '')));
    }
}
