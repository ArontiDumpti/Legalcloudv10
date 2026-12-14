<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private SuperAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = SuperAdmin::query()->create([
            'name' => 'Platform Admin',
            'email' => 'root@legalcloud.platform',
            'password' => 'SuperAdmin-2026!',
            'status' => 'active',
        ]);
    }

    public function test_guest_is_redirected_to_superadmin_login(): void
    {
        $this->get('/superadmin')->assertRedirect(route('superadmin.login'));
    }

    public function test_superadmin_can_login_and_see_dashboard(): void
    {
        $this->post('/superadmin/login', [
            'email' => 'root@legalcloud.platform',
            'password' => 'SuperAdmin-2026!',
        ])->assertRedirect(route('superadmin.dashboard'));

        $this->get('/superadmin')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Tenants');
    }

    public function test_inactive_superadmin_cannot_login(): void
    {
        $this->admin->forceFill(['status' => 'suspended'])->save();

        $this->post('/superadmin/login', [
            'email' => 'root@legalcloud.platform',
            'password' => 'SuperAdmin-2026!',
        ])->assertRedirect()
            ->assertSessionHasErrors('email');
    }

    public function test_superadmin_can_create_tenant_with_administrator(): void
    {
        $this->actingAs($this->admin, 'superadmin')
            ->post('/superadmin/tenants', [
                'organization' => 'Despacho Norte',
                'admin_name' => 'Admin Norte',
                'admin_email' => 'admin@despacho-norte.test',
                'admin_password' => 'TenantAdmin-2026!',
                'admin_password_confirmation' => 'TenantAdmin-2026!',
                'status' => 'active',
                'plan' => 'pro',
            ])
            ->assertRedirect();

        $organization = Organization::query()->where('slug', 'despacho-norte')->firstOrFail();
        $this->assertSame('active', $organization->status);
        $this->assertSame('pro', $organization->plan);

        $user = User::queryWithoutTenant()
            ->where('email_hash', User::emailLookupHash('admin@despacho-norte.test'))
            ->firstOrFail();
        $this->assertSame($organization->id, $user->organization_id);
        $this->assertSame('administrator', $user->role);
    }

    public function test_superadmin_can_change_tenant_plan(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Cambio de plan',
            'slug' => 'cambio-de-plan',
            'status' => 'active',
            'plan' => 'free',
        ]);

        $this->actingAs($this->admin, 'superadmin')
            ->post(route('superadmin.tenants.plan', $organization), ['plan' => 'pro'])
            ->assertRedirect();

        $this->assertSame('pro', $organization->fresh()->plan);
    }

    public function test_superadmin_can_suspend_tenant(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Temporal',
            'slug' => 'temporal',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin, 'superadmin')
            ->post(route('superadmin.tenants.suspend', $organization))
            ->assertRedirect();

        $this->assertSame('suspended', $organization->fresh()->status);
    }

    public function test_superadmin_can_add_administrator_to_existing_tenant(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Existente',
            'slug' => 'existente',
            'status' => 'active',
            'plan' => 'pro',
        ]);

        $this->actingAs($this->admin, 'superadmin')
            ->post(route('superadmin.tenants.admins.store', $organization), [
                'name' => 'Segundo Admin',
                'email' => 'segundo@existente.test',
                'password' => 'SecondAdmin-2026!',
                'password_confirmation' => 'SecondAdmin-2026!',
            ])
            ->assertRedirect();

        $this->assertTrue(
            User::queryWithoutTenant()
                ->where('organization_id', $organization->id)
                ->where('email_hash', User::emailLookupHash('segundo@existente.test'))
                ->exists()
        );
    }

    public function test_pro_plan_blocks_eleventh_user_seat(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Pro Limit',
            'slug' => 'pro-limit',
            'status' => 'active',
            'plan' => 'pro',
        ]);

        for ($i = 1; $i <= 10; $i++) {
            User::queryWithoutTenant()->create([
                'organization_id' => $organization->id,
                'name' => "User {$i}",
                'email' => "user{$i}@pro-limit.test",
                'password' => 'SeatLimit-2026!',
                'role' => 'consultant',
                'status' => 'active',
            ]);
        }

        $this->actingAs($this->admin, 'superadmin')
            ->from(route('superadmin.tenants.show', $organization))
            ->post(route('superadmin.tenants.admins.store', $organization), [
                'name' => 'User Once',
                'email' => 'user11@pro-limit.test',
                'password' => 'SeatLimit-2026!',
                'password_confirmation' => 'SeatLimit-2026!',
            ])
            ->assertRedirect(route('superadmin.tenants.show', $organization))
            ->assertSessionHasErrors('email');

        $this->assertSame(10, User::queryWithoutTenant()->where('organization_id', $organization->id)->count());
    }
}
