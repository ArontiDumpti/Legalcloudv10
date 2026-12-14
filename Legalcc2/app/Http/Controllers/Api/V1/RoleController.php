<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\RoleCatalog;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function index(Request $request, RoleCatalog $roles): JsonResponse
    {
        app(TenantContext::class)->assertOrganization($request->user()->organization_id);

        return response()->json(['data' => array_values($roles->all($request->user()->organization))]);
    }

    public function show(Request $request, string $roleId, RoleCatalog $roles): JsonResponse
    {
        app(TenantContext::class)->assertOrganization($request->user()->organization_id);

        return response()->json(['data' => $roles->find($roleId, $request->user()->organization)]);
    }

    public function update(Request $request, string $roleId, RoleCatalog $roles, AuditLogger $audit): JsonResponse
    {
        $this->ensureAdministrator($request);
        $organizationId = app(TenantContext::class)->assertOrganization($request->user()->organization_id);
        $data = $request->validate([
            'label' => ['required', 'string', 'min:2', 'max:80'],
            'organization_id' => ['prohibited'],
            'organizationId' => ['prohibited'],
        ]);
        $role = $roles->rename($request->user()->organization, $roleId, $data['label']);
        $audit->record($request, $request->user(), 'role.updated', 'role', $organizationId, ['role' => $roleId]);

        return response()->json(['data' => $role]);
    }

    public function syncPermissions(Request $request, string $roleId, RoleCatalog $roles, AuditLogger $audit): JsonResponse
    {
        $this->ensureAdministrator($request);
        $organizationId = app(TenantContext::class)->assertOrganization($request->user()->organization_id);
        $data = $request->validate([
            'permisos' => ['required', 'array'],
            'permisos.*' => ['string'],
            'organization_id' => ['prohibited'],
            'organizationId' => ['prohibited'],
        ]);
        $role = $roles->replacePermissions($request->user()->organization, $roleId, $data['permisos']);
        $audit->record($request, $request->user(), 'role.permissions_replaced', 'role', $organizationId, ['role' => $roleId]);

        return response()->json(['data' => $role]);
    }

    public function permissions(RoleCatalog $roles): JsonResponse
    {
        return response()->json(['data' => $roles->permissions()]);
    }

    private function ensureAdministrator(Request $request): void
    {
        abort_unless($request->user()->allows('users.manage'), 403);
    }
}
