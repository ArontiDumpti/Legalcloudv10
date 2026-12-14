<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Domain\Platform\TenantProvisioner;
use App\Domain\Tenancy\BelongsToOrganizationWhenResolvedScope;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class TenantController extends Controller
{
    public function index(): View
    {
        $tenants = Organization::query()
            ->withCount([
                'users' => fn ($query) => $query->withoutGlobalScope(BelongsToOrganizationWhenResolvedScope::NAME),
            ])
            ->latest()
            ->simplePaginate(20);

        return view('superadmin.tenants.index', compact('tenants'));
    }

    public function create(): View
    {
        return view('superadmin.tenants.create');
    }

    public function store(Request $request, TenantProvisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'organization' => ['required', 'string', 'min:2', 'max:180'],
            'admin_name' => ['required', 'string', 'min:2', 'max:160'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
            'status' => ['nullable', 'in:active,suspended'],
            'plan' => ['required', 'in:free,pro,enterprise'],
        ]);

        try {
            $result = $provisioner->create([
                'organization' => $data['organization'],
                'admin_name' => $data['admin_name'],
                'admin_email' => $data['admin_email'],
                'admin_password' => $data['admin_password'],
                'status' => $data['status'] ?? 'active',
                'plan' => $data['plan'],
            ]);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['organization' => $exception->getMessage()]);
        }

        return redirect()
            ->route('superadmin.tenants.show', $result['organization'])
            ->with('status', 'Tenant creado con su administrador inicial.');
    }

    public function show(Organization $organization): View
    {
        $organization->loadCount([
            'users' => fn ($query) => $query->withoutGlobalScope(BelongsToOrganizationWhenResolvedScope::NAME),
            'cases',
            'documents',
        ]);

        $users = $organization->users()
            ->withoutGlobalScope(BelongsToOrganizationWhenResolvedScope::NAME)
            ->latest()
            ->get();

        return view('superadmin.tenants.show', compact('organization', 'users'));
    }

    public function updatePlan(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', 'in:free,pro,enterprise'],
        ]);

        $organization->forceFill(['plan' => $data['plan']])->save();

        return back()->with('status', 'Plan actualizado a '.$organization->planLabel().'.');
    }

    public function suspend(Organization $organization): RedirectResponse
    {
        $organization->forceFill(['status' => 'suspended'])->save();

        return back()->with('status', 'Tenant suspendido. Sus usuarios no podrán iniciar sesión.');
    }

    public function activate(Organization $organization): RedirectResponse
    {
        $organization->forceFill(['status' => 'active'])->save();

        return back()->with('status', 'Tenant reactivado.');
    }

    public function storeAdmin(Request $request, Organization $organization, TenantProvisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        try {
            $provisioner->createAdministrator($organization, $data);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['email' => $exception->getMessage()]);
        }

        return back()->with('status', 'Administrador del tenant creado.');
    }
}
