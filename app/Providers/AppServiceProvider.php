<?php

namespace App\Providers;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Services\AiHelp\KnowledgeBase;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use Spatie\Permission\Middleware\PermissionMiddleware;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(KnowledgeBase::class, fn (): KnowledgeBase => new KnowledgeBase(
            (string) config('erp.ai_help.knowledge_path'),
        ));
    }

    public function boot(): void
    {
        // "Ingat saya" berlaku 30 hari.
        $this->callAfterResolving('auth', function ($auth): void {
            $auth->guard('web')->setRememberDuration(config('erp.login.remember_minutes'));
        });

        // Request Livewire tidak melewati middleware rute secara penuh. Tanpa ini,
        // user yang dinonaktifkan atau belum ganti password masih bisa memakai
        // komponen yang sudah terbuka.
        Livewire::addPersistentMiddleware([
            EnsureUserIsActive::class,
            EnsurePasswordChanged::class,
            PermissionMiddleware::class,
        ]);

        // Konektor Claude (docs 06): halaman persetujuan OAuth dan batas 60 panggilan per menit per user.
        Passport::authorizationView('mcp.authorize');

        RateLimiter::for('mcp', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
    }
}
