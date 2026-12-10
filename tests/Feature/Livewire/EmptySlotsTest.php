<?php

declare(strict_types=1);

use Livewire\Component;
use Livewire\Livewire;

/*
 * Livewire wraps @foreach/@if in marker comments, so a loop over nothing is not an
 * empty slot. The components must still show their empty states.
 */
it('shows the table empty state when a Livewire loop renders no rows', function (): void {
    $component = new class extends Component
    {
        /** @var list<string> */
        public array $rows = [];

        public function render(): string
        {
            return <<<'BLADE'
                <div>
                    <x-ui.table label="Hires">
                        <x-slot:head><x-ui.table.th>Hire</x-ui.table.th></x-slot:head>
                        @foreach ($rows as $row)
                            <x-ui.table.tr wire:key="{{ $row }}"><x-ui.table.td>{{ $row }}</x-ui.table.td></x-ui.table.tr>
                        @endforeach
                        <x-slot:empty>Nothing to show</x-slot:empty>
                    </x-ui.table>
                    <x-ui.empty-state title="Empty">
                        @if (false) Hidden text @endif
                    </x-ui.empty-state>
                </div>
                BLADE;
        }
    };

    Livewire::test($component::class)
        ->assertSee('Nothing to show')
        ->assertDontSeeHtml('<p class="max-w-md text-base text-text-muted">');
});
