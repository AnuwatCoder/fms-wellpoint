<?php

namespace App\Http\Middleware;

use App\Services\WalkingFeature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureWalkingIsEnabled
{
    public function __construct(private readonly WalkingFeature $walkingFeature) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->walkingFeature->isEnabled()) {
            $message = 'ผู้ดูแลระบบปิดการเริ่มเดินชั่วคราว กรุณาลองใหม่ภายหลัง';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                ], Response::HTTP_FORBIDDEN, [
                    'Cache-Control' => 'private, no-store, max-age=0',
                ]);
            }

            return to_route('dashboard')->with('walking_unavailable', $message);
        }

        return $next($request);
    }
}
