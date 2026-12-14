<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('superadmin')->user();

        if ($admin === null || ! $admin->isActive()) {
            Auth::guard('superadmin')->logout();

            return redirect()
                ->route('superadmin.login')
                ->withErrors(['email' => 'Debes iniciar sesión como super administrador.']);
        }

        return $next($request);
    }
}
