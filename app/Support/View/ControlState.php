<?php

declare(strict_types=1);

namespace App\Support\View;

use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ComponentAttributeBag;

/**
 * Accessibility state for x-ui form controls, worked out on the server so it survives
 * Livewire re-renders: aria-describedby points at x-ui.field's hint, error and explanation
 * ({id}-hint, {id}-error, {id}-explanation), and aria-invalid follows the error bag.
 */
final readonly class ControlState
{
    private function __construct(
        public ComponentAttributeBag $attributes,
        public bool $invalid,
    ) {}

    public static function for(ComponentAttributeBag $attributes, bool $invalid, ViewErrorBag|MessageBag|null $errors): self
    {
        $errorKey = $attributes->get('name') ?? $attributes->wire('model')->value();
        $isInvalid = $invalid || (is_string($errorKey) && $errorKey !== '' && $errors?->has($errorKey) === true);

        $id = $attributes->get('id');
        if (is_string($id) && $id !== '' && ! $attributes->has('aria-describedby')) {
            $attributes = $attributes->merge(['aria-describedby' => "{$id}-hint {$id}-error {$id}-explanation"]);
        }

        if ($isInvalid) {
            $attributes = $attributes->merge(['aria-invalid' => 'true']);
        }

        return new self($attributes, $isInvalid);
    }
}
