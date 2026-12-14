<?php

namespace Tests\Unit;

use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantContextUnavailable;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TenantContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_is_false_until_booted(): void
    {
        $context = new TenantContext;

        $this->assertFalse($context->check());
        $this->assertNull($context->organizationIdOrNull());
    }

    public function test_organization_id_fails_closed_when_absent(): void
    {
        $context = new TenantContext;

        $this->expectException(TenantContextUnavailable::class);
        $context->organizationId();
    }

    public function test_boot_from_user_uses_organization_id_only(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Fiscalía Unit',
            'slug' => 'fiscalia-unit-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);
        $user = User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Usuario Unit',
            'email' => 'unit-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('secret'),
            'role' => 'consultant',
            'status' => 'active',
        ]);

        $context = new TenantContext;
        $context->bootFromUser($user);

        $this->assertTrue($context->check());
        $this->assertSame($organization->id, $context->organizationId());
        $this->assertSame($organization->id, $context->organizationIdOrNull());
    }

    public function test_boot_from_user_rejects_missing_organization_id(): void
    {
        $user = User::query()->create([
            'organization_id' => null,
            'name' => 'Huérfano',
            'email' => 'orphan-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('secret'),
            'role' => 'consultant',
            'status' => 'active',
        ]);

        $context = new TenantContext;

        $this->expectException(TenantContextUnavailable::class);
        $context->bootFromUser($user);
    }

    public function test_clear_drops_tenant_state_for_worker_reuse(): void
    {
        $context = new TenantContext;
        $context->boot('org-alpha-uuid');
        $this->assertTrue($context->check());

        $context->clear();

        $this->assertFalse($context->check());
        $this->assertNull($context->organizationIdOrNull());
    }

    public function test_scoped_container_binding_does_not_leak_across_forget(): void
    {
        $first = app(TenantContext::class);
        $first->boot('tenant-a');
        $this->assertSame('tenant-a', $first->organizationId());

        // Simulate Octane / persistent worker ending a request cycle.
        app()->forgetScopedInstances();

        $second = app(TenantContext::class);
        $this->assertFalse($second->check());
        $this->assertNotSame($first, $second);

        $second->boot('tenant-b');
        $this->assertSame('tenant-b', $second->organizationId());
    }

    public function test_independent_instances_do_not_share_state(): void
    {
        $alpha = new TenantContext;
        $beta = new TenantContext;

        $alpha->boot('org-a');
        $beta->boot('org-b');

        $this->assertSame('org-a', $alpha->organizationId());
        $this->assertSame('org-b', $beta->organizationId());

        $alpha->clear();
        $this->assertFalse($alpha->check());
        $this->assertSame('org-b', $beta->organizationId());
    }
}
