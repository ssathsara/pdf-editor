<?php

namespace App\Providers;

use App\Listeners\RecordLoginActivity;
use App\Models\ApiKey;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Access\DocumentAccessService;
use App\Services\Pdf\FpdiPdfEngine;
use App\Services\Pdf\PdfEngine;
use App\Services\Processing\NativeTools;
use App\Services\Security\ClamAvScanner;
use App\Services\Security\MalwareScanner;
use App\Services\Security\NullMalwareScanner;
use App\Services\Tenancy\CurrentOrganization;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Per-request state (caches are reset between requests and queue jobs).
        $this->app->scoped(DocumentAccessService::class);
        $this->app->scoped(CurrentOrganization::class);

        $this->app->singleton(NativeTools::class);
        $this->app->bind(PdfEngine::class, FpdiPdfEngine::class);

        $this->app->singleton(MalwareScanner::class, fn () => match (config('docspace.malware.driver')) {
            'clamav' => new ClamAvScanner(config('docspace.malware.clamav.socket'), config('docspace.malware.clamav.timeout')),
            default => new NullMalwareScanner,
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Sanctum::usePersonalAccessTokenModel(ApiKey::class);

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(8)->letters()->numbers());

        // Super admins bypass every gate; everything else is explicit.
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        ResetPassword::createUrlUsing(fn (User $user, string $token) => url(config('docspace.frontend_path').'/reset-password?'.http_build_query([
            'token' => $token, 'email' => $user->getEmailForPasswordReset(),
        ])));

        Event::listen(Login::class, [RecordLoginActivity::class, 'login']);
        Event::listen(Logout::class, [RecordLoginActivity::class, 'logout']);
        Event::listen(Failed::class, [RecordLoginActivity::class, 'failed']);

        // Role changes take effect immediately, even later in the same request/job.
        $flushAccess = fn () => $this->app->make(DocumentAccessService::class)->flushCache();
        OrganizationMember::saved($flushAccess);
        OrganizationMember::deleted($flushAccess);

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->getKey() ?: $request->ip()));
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('email:'.strtolower((string) $request->input('email')).'|'.$request->ip()),
        ]);
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->getKey() ?: $request->ip()));
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->getKey() ?: $request->ip()));
        RateLimiter::for('public-links', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('link-passwords', fn (Request $request) => Limit::perMinute(10)->by($request->ip().'|'.$request->route('token')));
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(600)->by($request->user()?->currentAccessToken()?->getKey() ?: $request->ip()));
    }
}
