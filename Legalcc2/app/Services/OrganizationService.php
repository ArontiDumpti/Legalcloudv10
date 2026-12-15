<?php

namespace App\Services;

use App\Domain\Audit\AuditLogger;
use App\Domain\Tenancy\TenantContext;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrganizationService
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly AuditLogger $audit,
    ) {}

    public function current(User $actor): Organization
    {
        $organizationId = $this->tenants->assertOrganization($actor->organization_id);

        return Organization::query()->whereKey($organizationId)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{id: string, name: string, slug: string, status: string, plan: string, icon: string}
     */
    public function update(Request $request, Organization $organization, array $data): array
    {
        if (! array_key_exists('name', $data) && ! array_key_exists('icon', $data)) {
            throw ValidationException::withMessages([
                'name' => 'Indica el nombre o el ícono del espacio.',
            ]);
        }

        $changes = array_intersect_key($data, array_flip(['name', 'icon']));
        $organization->forceFill($changes)->save();
        $this->audit->record($request, $request->user(), 'organization.updated', 'organization', $organization->id, $changes);

        return $this->payload($organization->refresh());
    }

    /** @return array{id: string, name: string, slug: string, status: string, plan: string, icon: string} */
    public function deactivate(Request $request, Organization $organization): array
    {
        $organization->forceFill(['status' => 'suspended'])->save();
        $this->audit->record($request, $request->user(), 'organization.deactivated', 'organization', $organization->id);

        return $this->payload($organization->refresh());
    }

    /** @return array{id: string, name: string, slug: string, status: string, plan: string, icon: string} */
    public function payload(Organization $organization): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'status' => $organization->status,
            'plan' => $organization->planKey(),
            'icon' => $organization->iconKey(),
        ];
    }
}
