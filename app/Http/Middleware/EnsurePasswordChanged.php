<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * User dengan must_change_password = true selalu diarahkan ke /password/change.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password) {
            if ($request->header('X-Livewire') !== null) {
                abort(403);
            }

            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
