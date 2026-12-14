<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\AuditLogger;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Administra únicamente la organización del caller (1 usuario = 1 organización).
 * No hay listado global ni acceso por id ajeno.
 */
class OrganizationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization($request);
        $this->authorize('view', $organization);

        return response()->json(['data' => $this->payload($organization)]);
    }

    public function update(Request $request, AuditLogger $audit): JsonResponse
    {
        $organization = $this->currentOrganization($request);
        $this->authorize('update', $organization);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:180'],
            'organization_id' => ['prohibited'],
            'organizationId' => ['prohibited'],
            'slug' => ['prohibited'],
            'status' => ['prohibited'],
        ]);

        $organization->forceFill(['name' => $data['name']])->save();
        $audit->record($request, $request->user(), 'organization.updated', 'organization', $organization->id, [
            'name' => $organization->name,
        ]);

        return response()->json(['data' => $this->payload($organization->refresh())]);
    }

    public function deactivate(Request $request, AuditLogger $audit): JsonResponse
    {
        $organization = $this->currentOrganization($request);
        $this->authorize('deactivate', $organization);

        $organization->forceFill(['status' => 'suspended'])->save();
        $audit->record($request, $request->user(), 'organization.deactivated', 'organization', $organization->id);

        return response()->json(['data' => $this->payload($organization->refresh())]);
    }

    private function currentOrganization(Request $request): Organization
    {
        $organizationId = app(TenantContext::class)->assertOrganization($request->user()->organization_id);

        return Organization::query()->whereKey($organizationId)->firstOrFail();
    }

    /** @return array{id: string, name: string, slug: string, status: string} */
    private function payload(Organization $organization): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'status' => $organization->status,
        ];
    }
}
