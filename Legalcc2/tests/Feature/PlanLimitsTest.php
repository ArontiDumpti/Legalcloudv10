<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PlanLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_plan_hides_pro_features_from_the_session(): void
    {
        $user = $this->user('free');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertOk();

        $permissions = $login->json('user.permissions');
        $this->assertContains('documents.write', $permissions);
        $this->assertNotContains('documents.process', $permissions);
        $this->assertNotContains('search.use', $permissions);
        $this->assertNotContains('assistant.use', $permissions);
        $this->assertNotContains('audit.read', $permissions);
        $this->assertSame('free', $login->json('user.plan'));
    }

    public function test_free_plan_blocks_search_assistant_audit_and_ocr(): void
    {
        $user = $this->user('free');
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $this->withToken($token)->postJson('/api/v1/search', [
            'query' => 'plazo',
            'mode' => 'keyword',
        ])->assertForbidden();

        $this->withToken($token)->postJson('/api/v1/queries', [
            'question' => '¿Cuál es el plazo?',
        ])->assertForbidden();

        $this->withToken($token)->getJson('/api/v1/audit-events')->assertForbidden();
        $this->withToken($token)->putJson('/api/v1/roles/consultant/permisos', [
            'permisos' => ['cases.read'],
        ])->assertStatus(422);
    }

    public function test_free_upload_stores_the_file_without_ocr(): void
    {
        Queue::fake();
        $user = $this->user('free');
        $case = LegalCase::query()->create([
            'organization_id' => $user->organization_id,
            'reference' => 'EXP-FREE-1',
            'title' => 'Expediente free',
            'status' => 'open',
        ]);
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $this->withToken($token)->post('/api/v1/documentos/archivo', [
            'caseId' => $case->id,
            'title' => 'Contrato',
            'file' => UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $document = Document::queryWithoutTenant()->where('organization_id', $user->organization_id)->firstOrFail();
        $this->assertSame('stored', $document->status);
        Queue::assertNothingPushed();
    }

    public function test_free_plan_rejects_storage_above_one_gigabyte(): void
    {
        $user = $this->user('free');
        $case = LegalCase::query()->create([
            'organization_id' => $user->organization_id,
            'reference' => 'EXP-FREE-2',
            'title' => 'Expediente lleno',
            'status' => 'open',
        ]);
        Document::queryWithoutTenant()->create([
            'organization_id' => $user->organization_id,
            'case_id' => $case->id,
            'title' => 'Archivo grande',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1_073_741_824,
            'status' => 'stored',
        ]);
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $this->withToken($token)->post('/api/v1/documentos/archivo', [
            'caseId' => $case->id,
            'title' => 'Otro',
            'file' => UploadedFile::fake()->create('otro.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'plan_storage_limit');
    }

    public function test_pro_plan_keeps_search_and_assistant_permissions(): void
    {
        $user = $this->user('pro');

        $permissions = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertOk()->json('user.permissions');

        $this->assertContains('search.use', $permissions);
        $this->assertContains('assistant.use', $permissions);
        $this->assertContains('documents.process', $permissions);
        $this->assertContains('audit.read', $permissions);
    }

    private function user(string $plan): User
    {
        $organization = Organization::query()->create([
            'name' => 'Plan '.$plan,
            'slug' => 'plan-'.$plan.'-'.fake()->unique()->numerify('###'),
            'status' => 'active',
            'plan' => $plan,
        ]);

        return User::queryWithoutTenant()->create([
            'organization_id' => $organization->id,
            'name' => 'Admin '.$plan,
            'email' => $plan.'-'.fake()->unique()->numerify('###').'@plan.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);
    }
}
