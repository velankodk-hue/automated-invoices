{{-- EN/DA switch. Props via @include: $dark (bool) for the sidebar. --}}
@php
    $current = app()->getLocale();
    $dark ??= false;
@endphp

<form method="POST" action="{{ route('locale.update') }}" class="inline-flex" aria-label="{{ __('Language') }}">
    @csrf
    <div @class([
        'inline-flex rounded-control border p-0.5',
        'border-ink-line' => $dark,
        'border-border-strong bg-surface' => ! $dark,
    ])>
        @foreach (\App\Enums\Locale::cases() as $locale)
            <button
                aria-label="{{ $locale->label() }}"
                type="submit"
                name="locale"
                value="{{ $locale->value }}"
                lang="{{ $locale->value }}"
                title="{{ $locale->label() }}"
                aria-pressed="{{ $current === $locale->value ? 'true' : 'false' }}"
                @class([
                    'rounded-chip px-2.5 py-1 text-xs font-semibold uppercase transition-colors',
                    'bg-ink-raised text-white' => $dark && $current === $locale->value,
                    'text-ink-text-muted hover:text-white' => $dark && $current !== $locale->value,
                    'bg-ink text-white' => ! $dark && $current === $locale->value,
                    'text-text-muted hover:text-text' => ! $dark && $current !== $locale->value,
                ])
            >{{ $locale->value }}</button>
        @endforeach
    </div>
</form>
