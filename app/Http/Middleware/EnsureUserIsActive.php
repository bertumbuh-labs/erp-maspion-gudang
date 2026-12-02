<?php

namespace App\Http\Middleware;

use App\Enums\LoginStatus;
use App\Models\LoginLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * User yang dinonaktifkan saat sedang login langsung keluar pada request berikutnya.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            LoginLog::record(LoginStatus::Inactive, (string) $user->username, $user, $request);

            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->header('X-Livewire') !== null || $request->expectsJson()) {
                abort(401);
            }

            return redirect()->route('login')->with('login_error', __('auth.inactive'));
        }

        return $next($request);
    }
}
