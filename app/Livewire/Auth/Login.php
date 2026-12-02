<?php

namespace App\Livewire\Auth;

use App\Enums\LoginStatus;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Masuk')]
class Login extends Component
{
    public string $username = '';

    public string $password = '';

    public bool $remember = false;

    public string $error = '';

    public function mount(): void
    {
        $this->error = (string) session('login_error', '');
    }

    public function login(): void
    {
        $this->error = '';

        $this->validate([
            'username' => ['required', 'string', 'max:40'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $request = request();
        $username = Str::lower(trim($this->username));
        $limiterKey = sha1($username.'|'.$request->ip());
        $maxAttempts = (int) config('erp.login.max_attempts');

        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            LoginLog::record(LoginStatus::Locked, $username, null, $request);
            $this->error = __('auth.throttle', ['seconds' => RateLimiter::availableIn($limiterKey)]);

            return;
        }

        $user = User::where('username', $username)->first();

        if ($user !== null) {
            $passwordMatches = Hash::check($this->password, $user->password);
        } else {
            // Hash tetap dihitung walau user tidak ada, supaya waktu respons tidak membocorkan username.
            Hash::make($this->password);
            $passwordMatches = false;
        }

        if (! $user || ! $passwordMatches) {
            RateLimiter::hit($limiterKey, (int) config('erp.login.lockout_seconds'));
            LoginLog::record(LoginStatus::Failed, $username, $user, $request);
            $this->error = __('auth.failed');
            $this->reset('password');

            return;
        }

        // Status akun hanya diberitahukan setelah password benar, supaya username tidak bisa ditebak.
        if (! $user->is_active) {
            LoginLog::record(LoginStatus::Inactive, $username, $user, $request);
            $this->error = __('auth.inactive');
            $this->reset('password');

            return;
        }

        RateLimiter::clear($limiterKey);

        Auth::login($user, $this->remember);
        session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        LoginLog::record(LoginStatus::Success, $username, $user, $request);

        if ($user->must_change_password) {
            $this->redirectRoute('password.change');

            return;
        }

        $this->redirectIntended(route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
