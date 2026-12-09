<?php

namespace App\Providers;

use App\Support\InternalApiToken;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Apple\AppleExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        Event::listen(SocialiteWasCalled::class, [AppleExtendSocialite::class, 'handle']);

        RateLimiter::for('api', fn (Request $request) => InternalApiToken::matches($request)
            ? Limit::none()
            : Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('auth', function (Request $request) {
            $login = (string) $request->input('login', $request->input('email', ''));

            return Limit::perMinute(5)->by(InternalApiToken::clientIp($request).'|'.$login);
        });

        RateLimiter::for('otp-send', function (Request $request) {
            $target = (string) ($request->input('email') ?? $request->input('phone_number') ?? $request->input('phone') ?? '');

            return [
                Limit::perMinutes(10, 3)->by(InternalApiToken::clientIp($request)),
                Limit::perMinutes(10, 3)->by($target),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            $target = (string) ($request->input('email') ?? $request->input('phone_number') ?? $request->input('phone') ?? '');

            return Limit::perMinutes(10, 5)->by(InternalApiToken::clientIp($request).'|'.$target);
        });

        RateLimiter::for('public-write', fn (Request $request) => Limit::perMinute(10)->by(InternalApiToken::clientIp($request)));

        RateLimiter::for('invoice-tracking', fn (Request $request) => Limit::perMinute(10)->by(InternalApiToken::clientIp($request)));
    }
}
