<?php

declare(strict_types=1);

/**
 * @return array<string, string> token => hex, parsed from the Tailwind theme
 */
function colourTokens(): array
{
    preg_match_all('/--color-([a-z-]+):\s*(#[0-9a-f]{6});/i', (string) file_get_contents(resource_path('css/app.css')), $matches);

    return array_combine($matches[1], $matches[2]);
}

function relativeLuminance(string $hex): float
{
    $channels = array_map(
        static function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        },
        str_split(ltrim($hex, '#'), 2),
    );

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function contrastRatio(string $foreground, string $background): float
{
    $a = relativeLuminance($foreground);
    $b = relativeLuminance($background);

    return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
}

it('defines every token from the design direction', function (): void {
    expect(array_keys(colourTokens()))->toContain(
        'ink', 'ink-raised', 'ink-line', 'ink-text', 'ink-text-muted', 'ground', 'surface', 'surface-muted',
        'row-hover', 'border', 'border-strong', 'text', 'text-secondary', 'text-muted', 'accent', 'accent-hover',
        'done-bg', 'done-text', 'attention-bg', 'attention-text', 'attention-panel', 'attention-border',
        'attention-title', 'attention-badge', 'attention-badge-text', 'danger', 'danger-border', 'queued-bg',
        'queued-text', 'neutral-bg', 'neutral-text', 'scrim',
    );
});

it('meets WCAG AA (4.5:1) for every text and background pair the components use', function (string $text, string $background): void {
    $tokens = colourTokens();

    expect(contrastRatio($tokens[$text], $tokens[$background]))->toBeGreaterThanOrEqual(4.5);
})->with([
    'body on ground' => ['text', 'ground'],
    'body on surface' => ['text', 'surface'],
    'secondary on surface' => ['text-secondary', 'surface'],
    'secondary on row hover' => ['text-secondary', 'row-hover'],
    'muted on surface' => ['text-muted', 'surface'],
    'muted on ground' => ['text-muted', 'ground'],
    'muted on table header' => ['text-muted', 'surface-muted'],
    'accent link on surface' => ['accent', 'surface'],
    'white on accent' => ['white', 'accent'],
    'white on accent hover' => ['white', 'accent-hover'],
    'sidebar text on ink' => ['ink-text', 'ink'],
    'sidebar muted on ink' => ['ink-text-muted', 'ink'],
    'white on active item' => ['white', 'ink-raised'],
    'white on avatar' => ['white', 'ink-avatar'],
    'muted count on selected pill' => ['ink-text', 'ink'],
    'done pill' => ['done-text', 'done-bg'],
    'attention pill' => ['attention-text', 'attention-bg'],
    'banner title' => ['attention-title', 'attention-panel'],
    'banner text' => ['attention-text', 'attention-panel'],
    'count badge' => ['attention-badge-text', 'attention-badge'],
    'danger text on surface' => ['danger', 'surface'],
    'danger pill' => ['danger', 'danger-bg'],
    'white on danger button' => ['white', 'danger'],
    'queued pill' => ['queued-text', 'queued-bg'],
    'neutral pill' => ['neutral-text', 'neutral-bg'],
]);
