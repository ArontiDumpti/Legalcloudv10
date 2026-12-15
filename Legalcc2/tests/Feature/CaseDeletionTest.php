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

class CaseDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_writer_can_delete_a_case_and_other_tenants_cannot_see_it(): void
    {
        $organization = Organization::query()->create(['name' => 'Navarro', 'slug' => 'navarro-delete']);
        $other = Organization::query()->create(['name' => 'Otra', 'slug' => 'otra-delete']);
        $admin = $this->user($organization, 'administrator', 'admin-delete@navarro.test');
        $consultant = $this->user($organization, 'consultant', 'consultant-delete@navarro.test');
        $stranger = $this->user($other, 'administrator', 'admin@otra.test');

        $created = $this->withToken($this->token($admin))->postJson('/api/v1/expedientes', [
            'reference' => 'EXP-DELETE',
            'title' => 'Expediente para eliminar',
            'matter' => 'civil',
        ])->assertCreated();
        $caseId = $created->json('data.id');

        Auth::forgetGuards();
        $this->withToken($this->token($consultant))->deleteJson('/api/v1/expedientes/'.$caseId)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($this->token($stranger))->deleteJson('/api/v1/expedientes/'.$caseId)->assertNotFound();
        Auth::forgetGuards();
        $this->withToken($this->token($admin))->deleteJson('/api/v1/expedientes/'.$caseId)->assertNoContent();

        $this->assertSoftDeleted(LegalCase::class, ['id' => $caseId]);
        $this->withToken($this->token($admin))->getJson('/api/v1/expedientes')
            ->assertOk()
            ->assertJsonMissing(['id' => $caseId]);
    }

    private function user(Organization $organization, string $role, string $email): User
    {
        return User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Usuario '.$role,
            'email' => $email,
            'password' => Hash::make('correct-horse-battery'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function token(User $user): string
    {
        return app(ApiTokenService::class)->issue($user)['plainTextToken'];
    }
}
