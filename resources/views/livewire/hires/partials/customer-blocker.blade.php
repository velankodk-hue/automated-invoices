{{-- Rule 7: the lookup's suggestions, stored in the blocker's context. --}}
@php($candidates = is_array($blocker->context['candidates'] ?? null) ? $blocker->context['candidates'] : [])
@if ($candidates !== [])
    <span class="mt-1 block text-text-muted">
        {{ __('Suggested: :customers', ['customers' => collect($candidates)->map(fn ($candidate) => ($candidate['number'] ?? '').' '.($candidate['name'] ?? '').(($candidate['exact'] ?? false) ? ' ('.__('exact').')' : '').(($candidate['barred'] ?? false) ? ' ('.__('barred').')' : ''))->implode(', ')]) }}
    </span>
@elseif ($client->candidates_checked_at)
    <span class="mt-1 block text-text-muted">{{ __('The lookup found no customer with this name or email.') }}</span>
@endif
