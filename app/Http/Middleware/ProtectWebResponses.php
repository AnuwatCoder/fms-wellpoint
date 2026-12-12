<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ProtectWebResponses
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $id = (string) Str::uuid();
        $request->attributes->set('wellpoint_request_id', $id);
        Log::withContext(['request_id' => $id]);
        $actor = $request->user();
        if ($actor instanceof User && ($actor->status !== 'active' || $actor->approved_at === null)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $response = response('บัญชีนี้ไม่ได้เปิดใช้งาน', 403);
        } else {
            $response = $next($request);
        }
        $response->headers->set('X-Request-ID', $id);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', "base-uri 'self'; frame-ancestors 'none'; object-src 'none'");
        $response->headers->set('Permissions-Policy', 'accelerometer=(self), gyroscope=(self), geolocation=(), microphone=()');
        if ($actor || ! $request->isMethodSafe() || $response->headers->has('Set-Cookie') || str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        $duration = (int) ((hrtime(true) - $started) / 1000000);
        if ($duration >= config('wellpoint.slow_request_ms') || $response->isServerError()) {
            Log::warning('wellpoint.request', ['route' => $request->route()?->getName(), 'method' => $request->method(), 'status' => $response->getStatusCode(), 'duration_ms' => $duration]);
        }

        return $response;
    }
}
