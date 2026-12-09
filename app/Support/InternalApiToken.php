<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Identifies trusted server-to-server calls (Next.js SSR/ISR, admin panel) by the
 * `X-Internal-Token` header. The token must never be exposed to browsers.
 */
class InternalApiToken
{
    public const string HEADER = 'X-Internal-Token';

    /** The visitor IP the Next.js server forwards for calls it makes on a visitor's behalf. */
    public const string CLIENT_IP_HEADER = 'X-Client-IP';

    public static function matches(Request $request): bool
    {
        $expected = (string) config('services.internal_api.token');
        $given = (string) $request->header(self::HEADER, '');

        return $expected !== '' && $given !== '' && hash_equals($expected, $given);
    }

    /**
     * The IP to rate-limit by. Calls proxied by the Next.js server all arrive
     * from its own address, so it forwards the visitor's IP; that header is
     * trusted only together with a valid internal token, so browsers cannot
     * spoof it.
     */
    public static function clientIp(Request $request): string
    {
        if (self::matches($request)) {
            $forwarded = trim((string) $request->header(self::CLIENT_IP_HEADER, ''));

            if (filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
                return $forwarded;
            }
        }

        return (string) $request->ip();
    }
}
