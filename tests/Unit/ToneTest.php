<?php

declare(strict_types=1);

use App\Enums\Tone;

it('maps values and aliases to tones', function (Tone|string|null $value, Tone $tone): void {
    expect(Tone::coerce($value))->toBe($tone);
})->with([
    'enum' => [Tone::Danger, Tone::Danger],
    'value' => ['attention', Tone::Attention],
    'success alias' => ['success', Tone::Done],
    'warning alias' => ['warning', Tone::Attention],
    'info alias' => ['info', Tone::Queued],
    'typo stays neutral' => ['dangr', Tone::Neutral],
    'nothing' => [null, Tone::Neutral],
]);
