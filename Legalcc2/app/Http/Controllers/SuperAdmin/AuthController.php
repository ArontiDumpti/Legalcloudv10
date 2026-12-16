<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin(): RedirectResponse
    {
        $admin = Auth::guard('superadmin')->user();

        if ($admin !== null && $admin->isActive()) {
            return redirect()->route('superadmin.dashboard');
        }

        Auth::guard('superadmin')->logout();

        return redirect('/');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('superadmin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
