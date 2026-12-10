<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * @return array<string, string> path => contents of every Blade view
 */
function bladeViews(): array
{
    $views = [];
    foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        $views[$file->getRelativePathname()] = $file->getContents();
    }

    return $views;
}

it('uses no hard-coded colours in Blade views', function (): void {
    $offenders = [];
    foreach (bladeViews() as $path => $contents) {
        if (preg_match('/#[0-9a-fA-F]{3,8}\b(?![\w-])|\brgba?\(|\bhsla?\(/', $contents, $match) === 1) {
            $offenders[] = $path.': '.$match[0];
        }
    }

    expect($offenders)->toBe([]);
});

it('uses only Fjord colour tokens, not Tailwind palette or arbitrary colours', function (): void {
    $palette = 'slate|gray|zinc|neutral-[0-9]|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|black';
    $pattern = '/\b(?:bg|text|border|outline|ring|fill|stroke|from|to|via|divide|accent|decoration|placeholder)-(?:'.$palette.')(?:-\d{2,3})?\b|\b(?:bg|text|border|outline|ring|fill|stroke)-\[(?:#|rgb|hsl|color)/';

    $offenders = [];
    foreach (bladeViews() as $path => $contents) {
        if (preg_match($pattern, $contents, $match) === 1) {
            $offenders[] = $path.': '.$match[0];
        }
    }

    expect($offenders)->toBe([]);
});
