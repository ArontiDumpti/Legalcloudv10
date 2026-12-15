<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CaseMatterTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_case_keeps_one_of_the_legal_categories(): void
    {
        $organization = Organization::query()->create(['name' => 'UNS', 'slug' => 'uns-matter']);
        $admin = $this->user($organization);

        $created = $this->withToken($this->token($admin))->postJson('/api/v1/expedientes', [
            'reference' => 'EXP-MATTER',
            'title' => 'Reclamo laboral',
            'matter' => 'laborales',
        ])->assertCreated()
            ->assertJsonPath('data.matter', 'laborales');

        $caseId = $created->json('data.id');

        $this->withToken($this->token($admin))->postJson('/api/v1/expedientes', [
            'reference' => 'EXP-BAD',
            'title' => 'Sin tipo válido',
            'matter' => 'tributario',
        ])->assertUnprocessable()->assertJsonValidationErrors('matter');

        Auth::forgetGuards();
        $this->withToken($this->token($admin))->patchJson('/api/v1/expedientes/'.$caseId, [
            'matter' => 'penal',
        ])->assertOk()->assertJsonPath('data.matter', 'penal');

        $this->assertSame('penal', LegalCase::query()->withoutGlobalScopes()->find($caseId)?->matter);

        Auth::forgetGuards();
        $this->withToken($this->token($admin))->getJson('/api/v1/expedientes')
            ->assertOk()
            ->assertJsonPath('data.0.matter', 'penal');
    }

    public function test_dashboard_summarizes_expedientes_by_category(): void
    {
        $organization = Organization::query()->create(['name' => 'UNS', 'slug' => 'uns-summary']);
        $admin = $this->user($organization);
        $token = $this->token($admin);

        $closed = $this->withToken($token)->postJson('/api/v1/expedientes', [
            'reference' => 'EXP-CLOSED',
            'title' => 'Causa cerrada',
            'matter' => 'laborales',
        ])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/expedientes/'.$closed->json('data.id').'/transiciones', [
            'status' => 'closed',
        ])->assertOk();
        $this->withToken($token)->postJson('/api/v1/expedientes', [
            'reference' => 'EXP-OPEN-LABOR',
            'title' => 'Causa laboral abierta',
            'matter' => 'laborales',
        ])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/expedientes', [
            'reference' => 'EXP-PENAL',
            'title' => 'Causa penal',
            'matter' => 'penal',
        ])->assertCreated();

        $this->withToken($token)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('cases.total', 3)
            ->assertJsonPath('cases.active', 2)
            ->assertJsonFragment(['matter' => 'laborales', 'total' => 2, 'active' => 1])
            ->assertJsonFragment(['matter' => 'penal', 'total' => 1, 'active' => 1]);
    }

    private function user(Organization $organization): User
    {
        return User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Admin',
            'email' => 'admin-matter@uns.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);
    }

    private function token(User $user): string
    {
        return app(ApiTokenService::class)->issue($user)['plainTextToken'];
    }
}
