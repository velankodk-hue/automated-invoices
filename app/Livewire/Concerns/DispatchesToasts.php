<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\Tone;
use Illuminate\Validation\ValidationException;

/**
 * Shows a toast through the x-ui.toasts stack in the layout.
 */
trait DispatchesToasts
{
    protected function toast(string $message, Tone $tone = Tone::Done): void
    {
        $this->dispatch('toast', message: $message, tone: $tone->value);
    }

    /** An action's refusal, for buttons that have no form to show it under. */
    protected function toastRefusal(ValidationException $exception): void
    {
        $this->toast((string) collect($exception->errors())->flatten()->first(), Tone::Danger);
    }
}
