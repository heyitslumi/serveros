<?php

namespace App\Sso\Http;

use App\Sso\SsoSession;
use App\Sso\SsoSessionTracker;
use App\Support\Mobile\NativeApp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class EndSsoSessionsEndedElsewhere
{
    public function handle(Request $request, Closure $next): Response
    {
        $tracked = $request->hasSession() ? $request->session()->get(SsoSession::TRACKED) : null;
        if (! is_int($tracked)) {
            $remembered = SsoSession::parseRememberCookie($request->cookie(SsoSession::REMEMBER_COOKIE));
            if ($remembered === null || ! Auth::check() || Auth::id() !== $remembered[1]) {
                return $next($request);
            }
            $tracked = $remembered[0];
        }
        if (! SsoSessionTracker::ended($tracked)) {
            return $next($request);
        }

        Auth::guard('web')->logoutCurrentDevice();
        Cookie::queue(Cookie::forget(Auth::guard('web')->getRecallerName(), config('session.path', '/'), config('session.domain')));
        Cookie::queue(SsoSession::forgetRememberCookie());
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $login = NativeApp::signedOutUrl($request);
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'You were signed out by your identity provider.'], 401);
        }

        return $request->header('X-Inertia') ? response('', 409, ['X-Inertia-Location' => $login]) : redirect()->away($login);
    }
}
