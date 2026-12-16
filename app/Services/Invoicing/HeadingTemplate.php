<?php

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Models\BillableItem;
use Carbon\CarbonImmutable;

/**
 * The draft's heading (notes.heading) from Settings → Invoicing defaults → heading template.
 *
 * Placeholders: {hire_ref}, {booking_ref}, {client_reference}, {service_date} (dd.mm.yyyy in
 * the display time zone). A part in [ … ] is optional: when a placeholder inside it has no
 * value, the whole group goes, separators included ("Hire {hire_ref}[ · Your ref:
 * {client_reference}]"). Groups don't nest. A placeholder without a value outside a group
 * becomes empty. e-conomic takes at most 250 characters; a longer filled heading is cut there.
 */
final class HeadingTemplate
{
    public const int MAX_LENGTH = 250;

    public const array PLACEHOLDERS = ['hire_ref', 'booking_ref', 'client_reference', 'service_date'];

    /**
     * What is wrong with a template, as translated messages; empty when it is fine.
     *
     * @return list<string>
     */
    public static function problems(string $template): array
    {
        $problems = [];
        $depth = 0;

        foreach (mb_str_split($template) as $character) {
            $depth += match ($character) {
                '[' => 1,
                ']' => -1,
                default => 0,
            };

            if ($depth < 0 || $depth > 1) {
                $problems[] = __('Square brackets must come in pairs and can\'t be nested.');

                break;
            }
        }

        if ($depth !== 0 && $problems === []) {
            $problems[] = __('Square brackets must come in pairs and can\'t be nested.');
        }

        preg_match_all('/\{([^{}]*)\}/u', $template, $matches);
        $unknown = array_values(array_unique(array_diff($matches[1], self::PLACEHOLDERS)));

        if ($unknown !== []) {
            $problems[] = __('Unknown placeholder: :names. Use :allowed.', [
                'names' => implode(', ', array_map(static fn (string $name): string => '{'.$name.'}', $unknown)),
                'allowed' => implode(', ', array_map(static fn (string $name): string => '{'.$name.'}', self::PLACEHOLDERS)),
            ]);
        }

        if (preg_match('/[{}]/u', (string) preg_replace('/\{[^{}]*\}/u', '', $template)) === 1) {
            $problems[] = __('Curly braces are only for placeholders such as {hire_ref}.');
        }

        if ($problems === [] && mb_strlen(self::fill($template, self::sampleValues())) > self::MAX_LENGTH) {
            $problems[] = __('The heading would be longer than :max characters.', ['max' => self::MAX_LENGTH]);
        }

        return $problems;
    }

    /**
     * The filled heading for a hire; null when nothing is left.
     */
    public static function forItem(string $template, BillableItem $item, string $displayTimeZone): ?string
    {
        $heading = self::fill($template, [
            'hire_ref' => $item->external_ref,
            'booking_ref' => $item->booking_ref,
            'client_reference' => $item->client_reference,
            'service_date' => CarbonImmutable::instance($item->service_started_at)->setTimezone($displayTimeZone)->format('d.m.Y'),
        ]);

        return $heading === '' ? null : mb_substr($heading, 0, self::MAX_LENGTH);
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public static function fill(string $template, array $values): string
    {
        $value = static function (string $name) use ($values): ?string {
            $value = $values[$name] ?? null;

            return $value === null || trim($value) === '' ? null : trim($value);
        };

        $replace = static fn (string $text): string => (string) preg_replace_callback(
            '/\{([a-z_]+)\}/',
            static fn (array $match): string => $value($match[1]) ?? '',
            $text,
        );

        $filled = (string) preg_replace_callback('/\[([^\[\]]*)\]/u', static function (array $group) use ($value, $replace): string {
            preg_match_all('/\{([a-z_]+)\}/', $group[1], $names);

            foreach ($names[1] as $name) {
                if ($value($name) === null) {
                    return '';
                }
            }

            return $replace($group[1]);
        }, $template);

        return trim((string) preg_replace('/\s+/u', ' ', $replace($filled)));
    }

    /**
     * Long but realistic values, to check a template's length when it is saved.
     *
     * @return array<string, string>
     */
    private static function sampleValues(): array
    {
        return [
            'hire_ref' => str_repeat('H', 12),
            'booking_ref' => str_repeat('B', 12),
            'client_reference' => str_repeat('R', 60),
            'service_date' => '31.12.2026',
        ];
    }
}
