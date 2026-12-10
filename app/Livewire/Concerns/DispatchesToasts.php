<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\Tone;

/**
 * Shows a toast through the x-ui.toasts stack in the layout.
 */
trait DispatchesToasts
{
    protected function toast(string $message, Tone $tone = Tone::Done): void
    {
        $this->dispatch('toast', message: $message, tone: $tone->value);
    }
}
