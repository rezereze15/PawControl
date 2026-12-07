<?php

namespace App\Http\Controllers;

use App\Support\RegistrationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Set up your new password": the first screen for a pet owner account a clerk created
 * during an emergency walk-in (must_change_password). The owner replaces the default
 * password and, since they never saw the sign-up form, accepts the Terms and Privacy Policy.
 */
class PasswordSetupController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->mustChangePassword()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('SetupPassword', [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'needsTerms' => $user->terms_accepted_at === null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->mustChangePassword()) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validate([
            ...RegistrationRules::password(),
            ...($user->terms_accepted_at === null ? RegistrationRules::terms() : []),
        ], RegistrationRules::messages());

        if (Hash::check($validated['password'], $user->password)) {
            return back()->withErrors(['password' => 'Choose a password different from the default password you were given.']);
        }

        $user->forceFill([
            'password' => $validated['password'],
            'must_change_password' => false,
            // Invalidates any "remember me" cookie issued while on the default password.
            'remember_token' => Str::random(60),
            ...($user->terms_accepted_at === null ? [
                'terms_accepted_at' => now(),
                'terms_version' => config('app.terms_version'),
            ] : []),
        ])->save();

        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', 'Your new password is saved. Welcome to PawControl!');
    }
}
