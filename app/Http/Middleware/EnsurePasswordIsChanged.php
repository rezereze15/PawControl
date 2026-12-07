<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accounts a clerk created with a default password (must_change_password) can only reach
 * the "Set up your new password" page and log out until they choose their own password.
 * Enforced on the server, so skipping the page in the browser unlocks nothing.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->mustChangePassword()) {
            return $next($request);
        }

        $message = 'Please set up your new password to continue.';

        // Plain API/fetch calls get a 403; Inertia/page visits go to the setup page.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('password.setup');
    }
}
