<?php

namespace App\Sso;

use App\Support\Auth\GoogleTeamAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

final class SsoSession
{
    public const string VIA = 'sso';

    public const string CONNECTION = 'auth.sso_connection';

    public const string TRACKED = 'auth.sso_session';

    public const string REMEMBER_COOKIE = 'serveros_sso_session';

    public const string PENDING = 'login.sso_connection';

    public const string FLOWS = 'sso.flows';

    public const int FLOW_SECONDS = 600;

    public static function rememberCookie(int $trackedId, int $userId): SymfonyCookie
    {
        return Cookie::make(
            self::REMEMBER_COOKIE,
            "{$trackedId}:{$userId}",
            60 * 24 * 400,
            config('session.path', '/'),
            config('session.domain'),
            config('session.secure'),
            true,
            false,
            config('session.same_site', 'lax'),
        );
    }

    /** @return array{0:int,1:int}|null */
    public static function parseRememberCookie(mixed $value): ?array
    {
        if (! is_string($value) || preg_match('/^(\d+):(\d+)$/', $value, $matches) !== 1) {
            return null;
        }

        return [(int) $matches[1], (int) $matches[2]];
    }

    public static function forgetRememberCookie(): SymfonyCookie
    {
        return Cookie::forget(self::REMEMBER_COOKIE, config('session.path', '/'), config('session.domain'));
    }

    public static function connectionId(Request $request): ?int
    {
        if (! $request->hasSession() || $request->session()->get(GoogleTeamAccess::VIA) !== self::VIA) {
            return null;
        }
        $id = $request->session()->get(self::CONNECTION);

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }

    /** @param  array<string, mixed>  $flow */
    public static function putFlow(Request $request, string $state, array $flow): void
    {
        $flows = self::flows($request);
        $flows[$state] = $flow + ['at' => now()->getTimestamp()];
        $request->session()->put(self::FLOWS, array_slice($flows, -5, null, true));
    }

    /** @return array<string, mixed>|null */
    public static function pullFlow(Request $request, string $state): ?array
    {
        if ($state === '') {
            return null;
        }
        $flows = self::flows($request);
        $flow = $flows[$state] ?? null;
        unset($flows[$state]);
        $request->session()->put(self::FLOWS, $flows);

        return is_array($flow) ? $flow : null;
    }

    /** @return array<string, mixed>|null */
    public static function pullSamlFlow(Request $request, int $connectionId, string $requestId): ?array
    {
        foreach (self::flows($request) as $state => $flow) {
            if (($flow['connection'] ?? null) === $connectionId && isset($flow['request_id']) && hash_equals((string) $flow['request_id'], $requestId)) {
                return self::pullFlow($request, (string) $state);
            }
        }

        return null;
    }

    /** @return array<string, array<string, mixed>> */
    private static function flows(Request $request): array
    {
        $flows = $request->session()->get(self::FLOWS, []);
        if (! is_array($flows)) {
            return [];
        }

        return array_filter($flows, fn ($flow) => is_array($flow) && (int) ($flow['at'] ?? 0) > now()->getTimestamp() - self::FLOW_SECONDS);
    }
}
