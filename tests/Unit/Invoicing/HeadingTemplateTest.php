<?php

declare(strict_types=1);

use App\Services\Invoicing\HeadingTemplate;

it('fills the placeholders', function (): void {
    expect(HeadingTemplate::fill('Hire {hire_ref} on {service_date} ({booking_ref})', ['hire_ref' => 'H1699', 'service_date' => '01.12.2026', 'booking_ref' => 'B12']))
        ->toBe('Hire H1699 on 01.12.2026 (B12)');
});

it('drops an optional group, separators included, when a placeholder in it is empty', function (?string $reference, string $heading): void {
    expect(HeadingTemplate::fill('Hire {hire_ref}[ · Your ref: {client_reference}]', ['hire_ref' => 'H1699', 'client_reference' => $reference]))->toBe($heading);
})->with([
    'with a reference' => ['PO-7', 'Hire H1699 · Your ref: PO-7'],
    'without' => [null, 'Hire H1699'],
    'blank' => ['  ', 'Hire H1699'],
]);

it('accepts a valid template', function (string $template): void {
    expect(HeadingTemplate::problems($template))->toBe([]);
})->with(['Hire {hire_ref}', 'Hire {hire_ref}[ · Your ref: {client_reference}][ · {service_date}]', '']);

it('refuses a broken template', function (string $template, string $problem): void {
    expect(HeadingTemplate::problems($template))->toHaveCount(1)
        ->and(HeadingTemplate::problems($template)[0])->toStartWith($problem);
})->with([
    'unknown placeholder' => ['Hire {hire_number}', 'Unknown placeholder: {hire_number}.'],
    'unpaired bracket' => ['Hire {hire_ref}[ · {client_reference}', 'Square brackets must come in pairs'],
    'nested brackets' => ['[a [b {hire_ref}]]', 'Square brackets must come in pairs'],
    'stray brace' => ['Hire {hire_ref} }', 'Curly braces are only for placeholders'],
    'too long' => [str_repeat('x', 200).' {client_reference}', 'The heading would be longer than 250 characters.'],
]);

it('cuts a filled heading at 250 characters and returns null when nothing is left', function (): void {
    $item = new App\Models\BillableItem([
        'external_ref' => 'H1699',
        'client_reference' => str_repeat('R', 300),
        'service_started_at' => '2026-11-30 23:30:00',
    ]);

    expect(HeadingTemplate::forItem('{client_reference}', $item, 'Europe/Copenhagen'))->toHaveLength(250)
        ->and(HeadingTemplate::forItem('{service_date}', $item, 'Europe/Copenhagen'))->toBe('01.12.2026')
        ->and(HeadingTemplate::forItem('[{booking_ref}]', $item, 'Europe/Copenhagen'))->toBeNull();
});
