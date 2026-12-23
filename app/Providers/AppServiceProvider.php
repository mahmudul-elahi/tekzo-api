<?php

namespace App\Providers;

use App\Services\Order\OrderAttemptService;
use App\Support\InternalApiToken;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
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
        $this->app->scoped(OrderAttemptService::class);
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

        // Per token as well as per IP, because many mobile customers share one public IP.
        RateLimiter::for('token-refresh', fn (Request $request) => Limit::perMinute(10)
            ->by(InternalApiToken::clientIp($request).'|'.hash('sha256', (string) $request->string('refresh_token'))));

        // Per number: stops one phone or inbox being flooded with codes. Per
        // visitor IP: looser, because many mobile customers share one public IP.
        RateLimiter::for('otp-send', function (Request $request) {
            $target = (string) ($request->input('email') ?? $request->input('phone_number') ?? $request->input('phone') ?? '');

            return [
                Limit::perMinutes(10, 10)->by(InternalApiToken::clientIp($request))
                    ->response(fn (Request $request, array $headers) => $this->tooManyOtpRequests($headers, 'from this connection')),
                Limit::perMinutes(10, 3)->by($target)
                    ->response(fn (Request $request, array $headers) => $this->tooManyOtpRequests($headers, 'for this number')),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            $target = (string) ($request->input('email') ?? $request->input('phone_number') ?? $request->input('phone') ?? '');

            return Limit::perMinutes(10, 5)->by(InternalApiToken::clientIp($request).'|'.$target)
                ->response(fn (Request $request, array $headers) => response()->json([
                    'message' => 'Too many wrong codes. Please wait '.$this->minutesUntilRetry($headers).' and try again, or request a new code.',
                ], 429, $headers));
        });

        RateLimiter::for('public-write', fn (Request $request) => Limit::perMinute(10)->by(InternalApiToken::clientIp($request)));

        RateLimiter::for('invoice-tracking', fn (Request $request) => Limit::perMinute(10)->by(InternalApiToken::clientIp($request)));
    }

    /** @param  array<string, mixed>  $headers */
    private function tooManyOtpRequests(array $headers, string $scope): JsonResponse
    {
        return response()->json([
            'message' => "Too many OTP requests {$scope}. Please wait {$this->minutesUntilRetry($headers)} and try again.",
        ], 429, $headers);
    }

    /** @param  array<string, mixed>  $headers */
    private function minutesUntilRetry(array $headers): string
    {
        $minutes = max(1, (int) ceil(((int) ($headers['Retry-After'] ?? 60)) / 60));

        return $minutes === 1 ? '1 minute' : "{$minutes} minutes";
    }
}
