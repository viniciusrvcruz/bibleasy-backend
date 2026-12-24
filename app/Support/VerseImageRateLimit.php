<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class VerseImageRateLimit
{
    public const string NAME = 'verse-images';

    public const int MAX_ATTEMPTS_PER_MINUTE = 30;

    public static function register(): void
    {
        RateLimiter::for(self::NAME, function (Request $request): Limit {
            $ip = (string) $request->ip();

            return Limit::perMinute(self::MAX_ATTEMPTS_PER_MINUTE)
                ->by($ip)
                ->response(function (Request $request, array $headers) use ($ip): JsonResponse {
                    Log::warning('Verse images rate limit exceeded', ['ip' => $ip]);

                    return new JsonResponse([
                        'message' => 'Too many requests. Please try again later.',
                    ], Response::HTTP_TOO_MANY_REQUESTS, $headers);
                });
        });
    }
}
