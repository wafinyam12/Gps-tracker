<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()?->is_active) {
            if ($request->is('api', 'api/*')) {
                return response()->json([
                    'message' => 'Akun tidak aktif.',
                ], 403);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('crm.login')->withErrors([
                'username' => 'Akun tidak aktif. Hubungi administrator.',
            ]);
        }

        return $next($request);
    }
}
