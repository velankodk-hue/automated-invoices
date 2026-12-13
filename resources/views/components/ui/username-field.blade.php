{{--
    Hidden username for a form that only asks for the signed-in user's password (step-up,
    two-factor, change password). Password managers need it to know which account the
    password belongs to; without it Chrome warns "Password forms should have username fields".
    Not for API tokens or other secrets that aren't the user's password.
--}}
@php
    $username = auth()->user()?->email;
@endphp

<input
    type="text"
    name="username"
    autocomplete="username"
    value="{{ is_string($username) ? $username : '' }}"
    class="sr-only"
    readonly
    tabindex="-1"
    aria-hidden="true"
>
