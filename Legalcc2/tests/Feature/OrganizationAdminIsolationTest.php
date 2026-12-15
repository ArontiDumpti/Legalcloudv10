<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Paso 7/8: administración de organizaciones, usuarios, roles y anti-escalada.
 */
class OrganizationAdminIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    private User $adminB;

    private User $consultantA;

    private string $tokenAdminA;

    private string $tokenAdminB;

    private string $tokenConsultantA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
    }

    public function test_admin_lists_only_users_from_own_organization(): void
    {
        $response = $this->api($this->tokenAdminA)->getJson('/api/v1/usuarios')->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($this->adminA->public_id, $ids);
        $this->assertContains($this->consultantA->public_id, $ids);
        $this->assertNotContains($this->adminB->public_id, $ids);
    }

    public function test_admin_cannot_show_update_suspend_or_role_foreign_users(): void
    {
        $this->api($this->tokenAdminA)->getJson('/api/v1/usuarios/'.$this->adminB->public_id)->assertNotFound();
        $this->api($this->tokenAdminA)->patchJson('/api/v1/usuarios/'.$this->adminB->public_id, [
            'role' => 'consultant',
        ])->assertNotFound();
        $this->api($this->tokenAdminA)->postJson('/api/v1/usuarios/'.$this->adminB->public_id.'/suspender')->assertNotFound();
        $this->api($this->tokenAdminA)->putJson('/api/v1/usuarios/'.$this->adminB->public_id.'/roles', [
            'roles' => ['consultant'],
        ])->assertNotFound();
        $this->api($this->tokenAdminA)->deleteJson('/api/v1/users/'.$this->adminB->public_id)->assertNotFound();

        $this->adminB->refresh();
        $this->assertSame('administrator', $this->adminB->role);
        $this->assertSame('active', $this->adminB->status);
        $this->assertSame($this->orgB->id, $this->adminB->organization_id);
    }

    public function test_creating_user_ignores_foreign_organization_id_and_stays_in_caller_tenant(): void
    {
        $created = $this->api($this->tokenAdminA)->postJson('/api/v1/usuarios', [
            'name' => 'Nuevo Alpha',
            'email' => 'nuevo-alpha-'.fake()->unique()->numerify('###').'@example.test',
            'password' => 'correct-horse-battery',
            'role' => 'consultant',
            'organization_id' => $this->orgB->id,
            'organizationId' => $this->orgB->id,
        ])->assertStatus(422);

        $this->assertArrayHasKey('organization_id', $created->json('errors') ?? []);

        $ok = $this->api($this->tokenAdminA)->postJson('/api/v1/usuarios', [
            'name' => 'Nuevo Alpha',
            'email' => 'nuevo-alpha-ok-'.fake()->unique()->numerify('###').'@example.test',
            'password' => 'correct-horse-battery',
            'role' => 'consultant',
        ])->assertCreated();

        $user = User::query()->where('public_id', $ok->json('data.id'))->firstOrFail();
        $this->assertSame($this->orgA->id, $user->organization_id);
    }

    public function test_cannot_transfer_user_to_another_organization_via_update_or_model(): void
    {
        $this->api($this->tokenAdminA)->patchJson('/api/v1/usuarios/'.$this->consultantA->public_id, [
            'organization_id' => $this->orgB->id,
        ])->assertStatus(422);

        $this->expectException(\RuntimeException::class);
        $this->consultantA->forceFill(['organization_id' => $this->orgB->id])->save();
    }

    public function test_consultant_cannot_manage_users_or_roles_privilege_escalation(): void
    {
        $this->api($this->tokenConsultantA)->getJson('/api/v1/usuarios')->assertForbidden();
        $this->api($this->tokenConsultantA)->postJson('/api/v1/usuarios', [
            'name' => 'Intruso',
            'email' => 'intruso@example.test',
            'password' => 'correct-horse-battery',
            'role' => 'administrator',
        ])->assertForbidden();
        $this->api($this->tokenConsultantA)->putJson('/api/v1/usuarios/'.$this->consultantA->public_id.'/roles', [
            'roles' => ['administrator'],
        ])->assertForbidden();
        $this->api($this->tokenConsultantA)->patchJson('/api/v1/roles/consultant', [
            'label' => 'Hack',
        ])->assertForbidden();
        $this->api($this->tokenConsultantA)->putJson('/api/v1/roles/consultant/permisos', [
            'permisos' => ['users.manage'],
        ])->assertForbidden();
        $this->api($this->tokenConsultantA)->patchJson('/api/v1/organizacion', [
            'name' => 'Org secuestrada',
        ])->assertForbidden();
        $this->api($this->tokenConsultantA)->postJson('/api/v1/organizacion/desactivar')->assertForbidden();

        $this->consultantA->refresh();
        $this->assertSame('consultant', $this->consultantA->role);
    }

    public function test_organization_endpoints_only_expose_caller_tenant(): void
    {
        $shown = $this->api($this->tokenAdminA)->getJson('/api/v1/organizacion')->assertOk();
        $this->assertSame($this->orgA->id, $shown->json('data.id'));
        $this->assertSame($this->orgA->name, $shown->json('data.name'));

        $this->api($this->tokenAdminA)->patchJson('/api/v1/organizacion', [
            'name' => 'Fiscalía Alpha Renombrada',
            'organization_id' => $this->orgB->id,
            'slug' => 'hack-slug',
            'status' => 'suspended',
        ])->assertStatus(422);

        $this->api($this->tokenAdminA)->patchJson('/api/v1/organizacion', [
            'name' => 'Fiscalía Alpha Renombrada',
        ])->assertOk()->assertJsonPath('data.name', 'Fiscalía Alpha Renombrada');

        $this->orgB->refresh();
        $this->assertSame('Fiscalía Beta', $this->orgB->name);
        $this->assertSame('active', $this->orgB->status);
    }

    public function test_deactivating_own_organization_blocks_further_api_access(): void
    {
        $this->api($this->tokenAdminA)->postJson('/api/v1/organizacion/desactivar')
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->orgA->refresh();
        $this->assertSame('suspended', $this->orgA->status);

        $this->api($this->tokenAdminA)->getJson('/api/v1/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'organization_unavailable');

        $this->postJson('/api/v1/auth/login', [
            'email' => $this->adminA->email,
            'password' => 'correct-horse-battery',
        ])->assertUnauthorized();

        // Org B remains operational.
        $this->api($this->tokenAdminB)->getJson('/api/v1/organizacion')
            ->assertOk()
            ->assertJsonPath('data.id', $this->orgB->id);
    }

    public function test_administrator_can_change_the_tenant_icon(): void
    {
        $this->api($this->tokenConsultantA)->patchJson('/api/v1/organizacion', [
            'icon' => 'balance',
        ])->assertForbidden();

        $this->api($this->tokenAdminA)->patchJson('/api/v1/organizacion', [
            'icon' => 'not-an-icon',
        ])->assertStatus(422);

        $this->api($this->tokenAdminA)->patchJson('/api/v1/organizacion', [
            'icon' => 'balance',
        ])->assertOk()
            ->assertJsonPath('data.icon', 'balance')
            ->assertJsonPath('data.name', $this->orgA->name);

        $this->assertSame('balance', $this->orgA->fresh()->icon);
        $this->assertSame('building', $this->orgB->fresh()->iconKey());

        $this->postJson('/api/v1/auth/login', [
            'email' => $this->adminA->email,
            'password' => 'correct-horse-battery',
        ])->assertOk()->assertJsonPath('organization.icon', 'balance');
    }

    public function test_registration_creates_new_organization_and_rejects_join_attempts(): void
    {
        $this->postJson('/api/v1/auth/registrar', [
            'organization' => 'Bufete Nuevo',
            'name' => 'Ana Admin',
            'email' => 'ana-nueva-'.fake()->unique()->numerify('###').'@example.test',
            'password' => 'correct-horse-battery',
            'organization_id' => $this->orgA->id,
        ])->assertStatus(422);

        $registered = $this->postJson('/api/v1/auth/registrar', [
            'organization' => 'Bufete Nuevo',
            'name' => 'Ana Admin',
            'email' => 'ana-nueva-ok-'.fake()->unique()->numerify('###').'@example.test',
            'password' => 'correct-horse-battery',
        ])->assertCreated();

        $user = User::query()->where('public_id', $registered->json('data.id'))->firstOrFail();
        $this->assertNotSame($this->orgA->id, $user->organization_id);
        $this->assertNotSame($this->orgB->id, $user->organization_id);
        $this->assertSame('administrator', $user->role);
        $this->assertSame('free', $user->organization->plan);

        $this->postJson('/api/v1/auth/registrar', [
            'organization' => 'Bufete Pro',
            'name' => 'Ana Admin',
            'email' => 'ana-pro-'.fake()->unique()->numerify('###').'@example.test',
            'password' => 'correct-horse-battery',
            'plan' => 'pro',
        ])->assertStatus(422);
    }

    public function test_spoofed_organization_headers_do_not_switch_admin_tenant(): void
    {
        $response = $this->api($this->tokenAdminA)
            ->withHeaders([
                'X-Organization-Id' => $this->orgB->id,
                'X-Tenant-Id' => $this->orgB->id,
            ])
            ->getJson('/api/v1/usuarios')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertNotContains($this->adminB->public_id, $ids);
        $this->assertContains($this->adminA->public_id, $ids);
    }

    public function test_role_permission_changes_stay_inside_caller_organization(): void
    {
        $this->api($this->tokenAdminA)->putJson('/api/v1/roles/consultant/permisos', [
            'permisos' => ['cases.read', 'documents.read'],
            'organization_id' => $this->orgB->id,
        ])->assertStatus(422);

        $this->api($this->tokenAdminA)->putJson('/api/v1/roles/consultant/permisos', [
            'permisos' => ['cases.read', 'documents.read', 'categories.read', 'search.use', 'assistant.use', 'notifications.read'],
        ])->assertOk();

        $this->orgA->refresh();
        $this->orgB->refresh();
        $this->assertNotNull($this->orgA->role_permissions);
        $this->assertNull($this->orgB->role_permissions);
    }

    private function seedTenants(): void
    {
        $this->orgA = Organization::query()->create([
            'name' => 'Fiscalía Alpha',
            'slug' => 'fiscalia-alpha-admin-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);
        $this->orgB = Organization::query()->create([
            'name' => 'Fiscalía Beta',
            'slug' => 'fiscalia-beta-admin-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);

        $this->adminA = $this->makeUser($this->orgA, 'administrator', 'admin-a');
        $this->consultantA = $this->makeUser($this->orgA, 'consultant', 'consultor-a');
        $this->adminB = $this->makeUser($this->orgB, 'administrator', 'admin-b');

        $this->tokenAdminA = app(ApiTokenService::class)->issue($this->adminA)['plainTextToken'];
        $this->tokenAdminB = app(ApiTokenService::class)->issue($this->adminB)['plainTextToken'];
        $this->tokenConsultantA = app(ApiTokenService::class)->issue($this->consultantA)['plainTextToken'];
    }

    private function makeUser(Organization $organization, string $role, string $label): User
    {
        return User::query()->create([
            'organization_id' => $organization->id,
            'name' => ucfirst($role).' '.$label,
            'email' => $label.'-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function api(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
