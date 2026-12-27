<?php

namespace App\Http\Middleware;

use App\Http\Controllers\StaffAuth;

class Staff
{
    public function handle($request, $next, $required = null)
    {
        abort_unless(StaffAuth::valid() && in_array(session('role'), ['admin', 'operator', 'tv'], true), 401);
        if ($required === 'staff') {
            abort_unless(in_array(session('role'), ['admin', 'operator'], true), 403);
        } elseif ($required) {
            abort_if(session('role') !== $required, 403);
        }
        if ($request->isMethod('post')) {
            session(['activity' => time()]);
        }

        return $next($request);
    }
}
