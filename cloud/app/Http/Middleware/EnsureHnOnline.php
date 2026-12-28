<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Temporarily close the e-mail-OTP based online HN / request forms while
 * keeping queue tracking and the public queue board up.
 */
final class EnsureHnOnline
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('flow.hn_online')) {
            return response()->json([
                'message' => 'ระบบขอ HN ออนไลน์และติดตามคำขอนี้ปิดให้บริการชั่วคราว กรุณาติดต่อจุดลงทะเบียน / เวชระเบียนที่โรงพยาบาล',
            ], 503);
        }

        return $next($request);
    }
}
