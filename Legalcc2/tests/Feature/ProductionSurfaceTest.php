<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionSurfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_seven_days_of_activity(): void
    {
        $organization = Organization::query()->create(['name' => 'Grafica', 'slug' => 'grafica', 'plan' => 'pro']);
        $admin = $this->user($organization, 'grafica@legalcloud.test');
        $case = LegalCase::query()->create([
            'organization_id' => $organization->id,
            'reference' => 'EXP-GRAF',
            'title' => 'Contrato',
            'matter' => 'civil',
            'status' => 'open',
        ]);
        Document::query()->create([
            'organization_id' => $organization->id,
            'case_id' => $case->id,
            'title' => 'Clausula',
            'mime_type' => 'application/pdf',
            'size_bytes' => 12,
            'status' => 'stored',
        ]);

        $activity = $this->withToken($this->token($admin))->getJson('/api/v1/dashboard')
            ->assertOk()
            ->json('activity');

        $this->assertCount(7, $activity);
        $this->assertSame(now()->toDateString(), $activity[6]['date']);
        $this->assertSame(1, $activity[6]['documents']);
        $this->assertSame(0, $activity[0]['documents']);
    }

    public function test_upload_streams_back_from_the_configured_disk(): void
    {
        Storage::fake('s3');
        config(['legalcloud.documents.disk' => 's3']);
        Queue::fake();

        $organization = Organization::query()->create(['name' => 'Archivo', 'slug' => 'archivo', 'plan' => 'pro']);
        $admin = $this->user($organization, 'archivo@legalcloud.test');
        $case = LegalCase::query()->create([
            'organization_id' => $organization->id,
            'reference' => 'EXP-S3',
            'title' => 'Arrendamiento',
            'matter' => 'civil',
            'status' => 'open',
        ]);
        $contents = '%PDF-1.4 plazo para contestar';
        $file = UploadedFile::fake()->createWithContent('plazo.pdf', $contents);

        $created = $this->withToken($this->token($admin))->post('/api/v1/documentos/archivo', [
            'file' => $file,
            'caseId' => $case->id,
            'title' => 'Plazo para contestar',
        ], ['Accept' => 'application/json'])->assertCreated();

        $document = Document::queryWithoutTenant()->findOrFail($created->json('data.id'));
        $version = DocumentVersion::queryWithoutTenant()->findOrFail($document->current_version_id);
        $this->assertSame('s3', $version->disk);
        Storage::disk('s3')->assertExists($version->path);
        $this->assertStringNotContainsString($contents, Storage::disk('s3')->get($version->path));

        $this->withToken($this->token($admin))
            ->get('/api/v1/documentos/'.$document->id.'/versiones/'.$version->id.'/descarga')
            ->assertOk()
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertSame($contents, $this->withToken($this->token($admin))
            ->get('/api/v1/documentos/'.$document->id.'/versiones/'.$version->id.'/descarga')
            ->streamedContent());
    }

    public function test_removed_web_duplicates_are_not_api_endpoints(): void
    {
        $this->postJson('/ocr/documento-1')->assertNotFound();
        $this->getJson('/documentos/demo/archivo')->assertNotFound();
        $this->postJson('/notificaciones/aviso/leer')->assertNotFound();
    }

    private function user(Organization $organization, string $email): User
    {
        return User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Admin',
            'email' => $email,
            'password' => 'correct-horse-battery',
            'role' => 'administrator',
            'status' => 'active',
        ]);
    }

    private function token(User $user): string
    {
        return app(ApiTokenService::class)->issue($user)['plainTextToken'];
    }
}
