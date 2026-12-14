{{--
    Livewire pagination (set as the component's paginationView()): previous / next and
    "Page x of y · n rows". Works for any page name, so one screen can page two lists.
    Receives $paginator from Livewire.
--}}
@php($pageName = $paginator->getPageName())

@if ($paginator->hasPages() || $paginator->total() > 0)
    <nav class="flex flex-wrap items-center justify-between gap-3 text-sm text-text-secondary" aria-label="{{ __('Page navigation') }}">
        <p class="tabular-nums" aria-live="polite">
            {{ __('Page :page of :pages · :total rows', ['page' => $paginator->currentPage(), 'pages' => $paginator->lastPage(), 'total' => $paginator->total()]) }}
        </p>

        @if ($paginator->hasPages())
            <div class="flex gap-2">
                <x-ui.button variant="secondary" size="sm" icon="chevron-left" wire:click="previousPage('{{ $pageName }}')" :disabled="$paginator->onFirstPage()">{{ __('Previous') }}</x-ui.button>
                <x-ui.button variant="secondary" size="sm" wire:click="nextPage('{{ $pageName }}')" :disabled="! $paginator->hasMorePages()">{{ __('Next') }}</x-ui.button>
            </div>
        @endif
    </nav>
@endif
