<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $tenants = Organization::query()->latest()->limit(8)->get();

        return view('superadmin.dashboard', [
            'stats' => [
                'tenants' => Organization::query()->count(),
                'active' => Organization::query()->where('status', 'active')->count(),
                'suspended' => Organization::query()->where('status', 'suspended')->count(),
                'users' => User::queryWithoutTenant()->count(),
            ],
            'recentTenants' => $tenants,
        ]);
    }
}
