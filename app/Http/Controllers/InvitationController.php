<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Users\AcceptInvitation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The link from the invitation email: the invitee chooses their first password.
 */
final class InvitationController extends Controller
{
    public function show(Request $request, string $token): View
    {
        return view('auth.accept-invitation', [
            'token' => $token,
            'email' => (string) $request->string('email'),
        ]);
    }

    public function store(Request $request, AcceptInvitation $acceptInvitation): RedirectResponse
    {
        $user = $acceptInvitation->handle($request->only('token', 'email', 'password', 'password_confirmation'));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
