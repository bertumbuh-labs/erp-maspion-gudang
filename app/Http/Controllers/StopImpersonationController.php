<?php

namespace App\Http\Controllers;

use App\Services\Impersonation;
use Illuminate\Http\RedirectResponse;

class StopImpersonationController extends Controller
{
    public function __invoke(Impersonation $impersonation): RedirectResponse
    {
        abort_unless(Impersonation::isActive(), 403);

        if (! $impersonation->stop()) {
            return redirect()->route('login');
        }

        return redirect()->route('admin.users')->with('status', 'Anda kembali ke akun sendiri.');
    }
}
