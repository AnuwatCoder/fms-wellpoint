<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHealthProfileIsComplete
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->requires_health_profile) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'กรุณากรอกข้อมูลสุขภาพให้ครบก่อนใช้งาน'], 403);
            }

            return redirect()->route('health-profile.edit');
        }

        return $next($request);
    }
}
