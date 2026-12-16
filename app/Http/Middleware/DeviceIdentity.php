<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DeviceIdentity
{
    public const COOKIE = 'sro_device_id';

    public const ATTRIBUTE = 'device_id';

    public function handle(Request $request, Closure $next): Response
    {
        $deviceId = $request->cookie(self::COOKIE);
        $isNew = ! is_string($deviceId) || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $deviceId);

        if ($isNew) {
            $deviceId = (string) Str::uuid();
        }

        $request->attributes->set(self::ATTRIBUTE, $deviceId);

        $response = $next($request);

        if ($isNew) {
            $response->headers->setCookie(cookie(
                self::COOKIE,
                $deviceId,
                60 * 24 * 365 * 5,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                'lax'
            ));
        }

        return $response;
    }
}
