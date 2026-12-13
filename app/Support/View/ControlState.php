<?php

declare(strict_types=1);

namespace App\Support\View;

use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ComponentAttributeBag;
use Livewire\Component;
use Livewire\Livewire;

/**
 * Accessibility state for x-ui form controls, worked out on the server so it survives
 * Livewire re-renders: aria-describedby points at x-ui.field's hint, error and explanation
 * ({id}-hint, {id}-error, {id}-explanation), and aria-invalid follows the error bag.
 *
 * Every control also gets an id and a name (browsers and autofill expect both). Without
 * explicit ones they come from the name or wire:model property, prefixed with the Livewire
 * component's name, so they stay the same on every render and differ between components.
 * Limits: two instances of one component on a page would repeat ids (none exist; pass an
 * explicit id then), and keys differing only in case (fooBar, foobar) share an id.
 */
final readonly class ControlState
{
    private function __construct(
        public ComponentAttributeBag $attributes,
        public bool $invalid,
    ) {}

    public static function for(ComponentAttributeBag $attributes, bool $invalid, ViewErrorBag|MessageBag|null $errors): self
    {
        $attributes = self::identify($attributes);
        $errorKey = $attributes->get('name');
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

    /**
     * The attributes with an id and a name added where they are missing.
     */
    public static function identify(ComponentAttributeBag $attributes): ComponentAttributeBag
    {
        $name = $attributes->get('name');
        $model = $attributes->wire('model')->value();
        $key = is_string($name) && $name !== '' ? $name : (is_string($model) && $model !== '' ? $model : null);

        $id = $attributes->get('id');
        if (! is_string($id) || $id === '') {
            $id = $key === null ? self::anonymousId() : self::idFor($key, $attributes);
        }

        return $attributes->merge(['id' => $id, 'name' => $key ?? $id]);
    }

    /**
     * For the rare control with neither a name nor a wire:model: numbered per Livewire component
     * instance, so a child component re-rendering alone can't repeat an id its parent used.
     */
    private static function anonymousId(): string
    {
        // A static local, because the class is readonly and can't hold a static property.
        static $counters = [];

        $component = Livewire::current();
        $scope = $component instanceof Component ? Str::slug($component->getId()) : '';
        $counters[$scope] = ($counters[$scope] ?? 0) + 1;

        return implode('-', array_filter(['control', $scope, (string) $counters[$scope]], fn (string $part): bool => $part !== ''));
    }

    private static function idFor(string $key, ComponentAttributeBag $attributes): string
    {
        $component = Livewire::current();
        $parts = [$component instanceof Component ? $component->getName() : null, $key];

        // Checkboxes bound to one array property (row selection) differ only by value.
        $value = $attributes->get('value');
        if (in_array($attributes->get('type'), ['checkbox', 'radio'], true) && is_scalar($value) && (string) $value !== '') {
            $parts[] = (string) $value;
        }

        $words = str_replace(['.', '_'], ' ', implode(' ', array_filter($parts, fn (?string $part): bool => $part !== null)));

        return Str::slug($words);
    }
}
