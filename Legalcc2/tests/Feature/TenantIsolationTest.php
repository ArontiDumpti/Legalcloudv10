<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Models\AssistantMessage;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\ProcessingJob;
use App\Models\SavedSearch;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Suite de aislamiento multitenant (Shared Schema / organization_id).
 * No altera lógica de producción: solo verifica el comportamiento actual.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    private User $adminB;

    private User $consultantA;

    private LegalCase $caseA;

    private LegalCase $caseB;

    private Document $docA;

    private Document $docB;

    private Category $categoryA;

    private Category $categoryB;

    private Conversation $conversationA;

    private Conversation $conversationB;

    private AssistantMessage $messageA;

    private ProcessingJob $jobB;

    private string $searchBId;

    private UserNotification $notificationB;

    private string $tokenA;

    private string $tokenB;

    private string $tokenConsultantA;

    private string $secretB = 'SECRETO-ORG-B-zeta-9-CONFIDENCIAL';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->seedTwoTenants();
    }

    public function test_listings_never_include_foreign_organization_resources(): void
    {
        $casesResponse = $this->api($this->tokenA)->getJson('/api/v1/expedientes');
        $casesResponse->assertOk();
        $caseIds = collect($casesResponse->json('data'))->pluck('id')->all();
        $this->assertContains($this->caseA->id, $caseIds);
        $this->assertNotContains($this->caseB->id, $caseIds);

        $documentsResponse = $this->api($this->tokenA)->getJson('/api/v1/documentos');
        $documentsResponse->assertOk();
        $documentIds = collect($documentsResponse->json('data'))->pluck('id')->all();
        $this->assertContains($this->docA->id, $documentIds);
        $this->assertNotContains($this->docB->id, $documentIds);

        $users = $this->api($this->tokenA)->getJson('/api/v1/usuarios')->assertOk()->json('data');
        $ids = collect($users)->pluck('id')->all();
        $this->assertContains($this->adminA->public_id, $ids);
        $this->assertContains($this->consultantA->public_id, $ids);
        $this->assertNotContains($this->adminB->public_id, $ids);

        $categoryIds = collect($this->api($this->tokenA)->getJson('/api/v1/categorias')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($this->categoryA->id, $categoryIds);
        $this->assertNotContains($this->categoryB->id, $categoryIds);

        // Las conversaciones están filtradas por organization_id + user_id del caller.
        $adminConversationIds = collect($this->api($this->tokenA)->getJson('/api/v1/conversaciones')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertNotContains($this->conversationA->id, $adminConversationIds);
        $this->assertNotContains($this->conversationB->id, $adminConversationIds);

        $consultantConversationIds = collect($this->api($this->tokenConsultantA)->getJson('/api/v1/conversaciones')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($this->conversationA->id, $consultantConversationIds);
        $this->assertNotContains($this->conversationB->id, $consultantConversationIds);

        $audit = $this->api($this->tokenA)->getJson('/api/v1/audit-events')->assertOk()->json('data');
        foreach ($audit as $event) {
            $this->assertNotSame('tenant.b.leak', $event['action'] ?? null);
        }

        $this->assertSame(
            1,
            LegalCase::queryWithoutTenant()->where('organization_id', $this->orgA->id)->count(),
            'Sanity: org A must have exactly one case in DB. Payload='.json_encode($casesResponse->json())
        );
    }

    public function test_cannot_read_foreign_cases_documents_users_or_categories(): void
    {
        $this->api($this->tokenA)->getJson('/api/v1/expedientes/'.$this->caseB->id)->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/documentos/'.$this->docB->id)->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/documentos/'.$this->docB->id.'/versiones')->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/documentos/'.$this->docB->id.'/versiones/'.$this->docB->current_version_id)->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/documentos/'.$this->docB->id.'/versiones/'.$this->docB->current_version_id.'/texto')->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/categorias/'.$this->categoryB->id)->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/usuarios/'.$this->adminB->public_id)->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/expedientes/'.$this->caseB->id.'/documentos')->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/expedientes/'.$this->caseB->id.'/participantes')->assertNotFound();
        $this->api($this->tokenA)->getJson('/api/v1/expedientes/'.$this->caseB->id.'/trazabilidad')->assertNotFound();
    }

    public function test_cannot_modify_or_delete_foreign_resources(): void
    {
        $this->api($this->tokenA)->patchJson('/api/v1/expedientes/'.$this->caseB->id, [
            'title' => 'Intrusión',
        ])->assertNotFound();

        $this->api($this->tokenA)->postJson('/api/v1/expedientes/'.$this->caseB->id.'/transiciones', [
            'status' => 'closed',
        ])->assertNotFound();

        $this->api($this->tokenA)->patchJson('/api/v1/documentos/'.$this->docB->id, [
            'title' => 'Documento alterado',
        ])->assertNotFound();

        $this->api($this->tokenA)->postJson('/api/v1/documentos/'.$this->docB->id.'/archivar')->assertNotFound();

        $this->api($this->tokenA)->patchJson('/api/v1/categorias/'.$this->categoryB->id, [
            'name' => 'Hackeada',
        ])->assertNotFound();

        $this->api($this->tokenA)->postJson('/api/v1/categorias/'.$this->categoryB->id.'/desactivar')->assertNotFound();

        $this->api($this->tokenA)->postJson('/api/v1/usuarios/'.$this->adminB->public_id.'/suspender')->assertNotFound();
        $this->api($this->tokenA)->putJson('/api/v1/usuarios/'.$this->adminB->public_id.'/roles', [
            'roles' => ['consultant'],
        ])->assertNotFound();
        $this->api($this->tokenA)->deleteJson('/api/v1/users/'.$this->adminB->public_id)->assertNotFound();

        $this->caseB->refresh();
        $this->assertSame('Carpeta fiscal B confidencial', $this->caseB->title);
        $this->assertSame('open', $this->caseB->status);
        $this->docB->refresh();
        $this->assertSame('Informe secreto B', $this->docB->title);
        $this->adminB->refresh();
        $this->assertSame('active', $this->adminB->status);
        $this->assertSame('administrator', $this->adminB->role);
    }

    public function test_cannot_download_or_reprocess_foreign_document_versions(): void
    {
        $this->api($this->tokenA)->getJson(
            '/api/v1/documentos/'.$this->docB->id.'/versiones/'.$this->docB->current_version_id.'/descarga'
        )->assertNotFound();

        $this->api($this->tokenA)->postJson(
            '/api/v1/documentos/'.$this->docB->id.'/versiones/'.$this->docB->current_version_id.'/procesamiento'
        )->assertNotFound();

        $this->api($this->tokenA)->getJson('/api/v1/trabajos/'.$this->jobB->id)->assertNotFound();
    }

    public function test_search_does_not_return_foreign_document_secrets(): void
    {
        $response = $this->api($this->tokenConsultantA)->postJson('/api/v1/search', [
            'query' => 'zeta-9',
            'mode' => 'keyword',
        ])->assertOk();

        $this->assertSame(0, (int) $response->json('meta.total'));
        $this->assertSame([], $response->json('data'));

        $own = $this->api($this->tokenConsultantA)->postJson('/api/v1/search', [
            'query' => 'ALPHA-ORG-A',
            'mode' => 'keyword',
        ])->assertOk();

        $this->assertGreaterThanOrEqual(1, (int) $own->json('meta.total'));
        $this->assertSame($this->docA->id, $own->json('data.0.document.id'));
    }

    public function test_assistant_cannot_use_foreign_case_or_document_as_rag_context(): void
    {
        $this->api($this->tokenConsultantA)->postJson('/api/v1/queries', [
            'question' => '¿Qué dice el documento secreto?',
            'caseId' => $this->caseB->id,
            'documentIds' => [$this->docB->id],
        ])->assertStatus(422);

        $this->api($this->tokenConsultantA)->postJson('/api/v1/queries', [
            'question' => '¿Qué dice el documento secreto sobre zeta-9?',
            'caseId' => $this->caseA->id,
            'documentIds' => [$this->docB->id],
        ])->assertStatus(422);

        $answer = $this->api($this->tokenConsultantA)->postJson('/api/v1/queries', [
            'question' => '¿Qué marca propia aparece en el texto?',
            'caseId' => $this->caseA->id,
            'documentIds' => [$this->docA->id],
        ])->assertOk();

        $this->assertStringNotContainsString('zeta-9', (string) $answer->json('content'));
        $this->assertStringNotContainsString($this->secretB, (string) $answer->json('content'));
        $this->assertNotSame($this->docB->id, $answer->json('citations.0.documentId'));
    }

    public function test_assistant_conversations_and_messages_stay_inside_the_caller_tenant(): void
    {
        $this->api($this->tokenConsultantA)->getJson('/api/v1/conversaciones/'.$this->conversationB->id)
            ->assertNotFound();

        $this->api($this->tokenConsultantA)->postJson('/api/v1/conversaciones/'.$this->conversationB->id.'/mensajes', [
            'question' => 'Intento leer la conversación ajena',
            'caseId' => $this->caseA->id,
        ])->assertNotFound();

        $ownMessage = $this->api($this->tokenConsultantA)->getJson('/api/v1/assistant/messages/'.$this->messageA->id)->assertOk();
        $this->assertTrue(
            $ownMessage->json('id') === $this->messageA->id || $ownMessage->json('data.id') === $this->messageA->id
        );

        // Mensaje de org B: el showMessage filtra por org+user del caller.
        $foreignMessage = AssistantMessage::queryWithoutTenant()->where('conversation_id', $this->conversationB->id)->where('role', 'assistant')->firstOrFail();
        $this->api($this->tokenConsultantA)->getJson('/api/v1/assistant/messages/'.$foreignMessage->id)
            ->assertNotFound();
    }

    public function test_summary_endpoint_rejects_foreign_document_ids(): void
    {
        $this->api($this->tokenConsultantA)->postJson('/api/v1/resumenes', [
            'documentoId' => $this->docB->id,
        ])->assertNotFound();
    }

    public function test_saved_search_model_query_builder_and_tenant_isolation_work(): void
    {
        // Cast VersionedEncryptedString avoids Attribute query() colliding with Model::query().
        $builder = SavedSearch::query();
        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Builder::class, $builder);

        $created = $this->api($this->tokenConsultantA)->postJson('/api/v1/busquedas', [
            'query' => 'plazo de contestacion',
            'name' => 'Busqueda Alpha',
            'mode' => 'keyword',
        ])->assertCreated();

        $searchId = $created->json('id');
        $this->assertIsString($searchId);

        $this->api($this->tokenConsultantA)->getJson('/api/v1/busquedas/'.$searchId)
            ->assertOk()
            ->assertJsonPath('name', 'Busqueda Alpha');

        $this->api($this->tokenB)->getJson('/api/v1/busquedas/'.$searchId)
            ->assertNotFound();

        $this->api($this->tokenConsultantA)->getJson('/api/v1/busquedas/'.$this->searchBId)
            ->assertNotFound();
    }

    public function test_notifications_of_another_tenant_are_unreachable(): void
    {
        $this->api($this->tokenConsultantA)->postJson('/api/v1/notificaciones/'.$this->notificationB->id.'/lectura')
            ->assertNotFound();
    }

    public function test_cannot_attach_foreign_case_when_uploading_or_opening_case_documents(): void
    {
        Queue::fake();
        $file = UploadedFile::fake()->create('intrusion.pdf', 12, 'application/pdf');

        // FormRequest exists+organization_id → 422; storeInCase con case foráneo → 404 limpio.
        $this->api($this->tokenA)->post('/api/v1/documentos/archivo', [
            'caseId' => $this->caseB->id,
            'title' => 'Intento de carga cruzada',
            'file' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->api($this->tokenA)->post('/api/v1/expedientes/'.$this->caseB->id.'/documentos/archivo', [
            'title' => 'Intento en expediente ajeno',
            'file' => UploadedFile::fake()->create('intrusion-2.pdf', 12, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertNotFound();

        $this->assertSame(1, Document::queryWithoutTenant()->where('organization_id', $this->orgA->id)->count());
        $this->assertSame(1, Document::queryWithoutTenant()->where('organization_id', $this->orgB->id)->count());
    }

    public function test_dashboard_counts_do_not_include_foreign_tenant_volume(): void
    {
        $dashboard = $this->api($this->tokenA)->getJson('/api/v1/dashboard')->assertOk();

        $this->assertSame(1, (int) $dashboard->json('cases.total'));
        $this->assertSame(1, (int) $dashboard->json('documents.total'));
        $payload = json_encode($dashboard->json());
        $this->assertStringNotContainsString($this->secretB, (string) $payload);
        $this->assertStringNotContainsString('Carpeta fiscal B confidencial', (string) $payload);
    }

    private function seedTwoTenants(): void
    {
        $this->orgA = Organization::query()->create([
            'name' => 'Fiscalía Alpha',
            'slug' => 'fiscalia-alpha-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);
        $this->orgB = Organization::query()->create([
            'name' => 'Fiscalía Beta',
            'slug' => 'fiscalia-beta-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);

        $this->adminA = $this->makeUser($this->orgA, 'administrator', 'admin-a@alpha.test');
        $this->consultantA = $this->makeUser($this->orgA, 'consultant', 'consultor-a@alpha.test');
        $this->adminB = $this->makeUser($this->orgB, 'administrator', 'admin-b@beta.test');

        $this->categoryA = Category::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Categoría Alpha',
            'active' => true,
        ]);
        $this->categoryB = Category::query()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'Categoría Beta',
            'active' => true,
        ]);

        $this->caseA = LegalCase::query()->create([
            'organization_id' => $this->orgA->id,
            'category_id' => $this->categoryA->id,
            'reference' => 'EXP-ALPHA-001',
            'title' => 'Carpeta fiscal A',
            'status' => 'open',
        ]);
        $this->caseB = LegalCase::query()->create([
            'organization_id' => $this->orgB->id,
            'category_id' => $this->categoryB->id,
            'reference' => 'EXP-BETA-001',
            'title' => 'Carpeta fiscal B confidencial',
            'status' => 'open',
        ]);

        $this->docA = $this->makeDocument(
            $this->orgA,
            $this->caseA,
            'Informe Alpha',
            'Texto autorizado ALPHA-ORG-A con plazo de quince días hábiles.'
        );
        $this->docB = $this->makeDocument(
            $this->orgB,
            $this->caseB,
            'Informe secreto B',
            $this->secretB.' no debe filtrarse a otra institución.'
        );

        $this->conversationA = Conversation::query()->create([
            'organization_id' => $this->orgA->id,
            'user_id' => $this->consultantA->id,
            'case_id' => $this->caseA->id,
            'title' => 'Consulta Alpha',
        ]);
        $this->messageA = AssistantMessage::query()->create([
            'conversation_id' => $this->conversationA->id,
            'role' => 'assistant',
            'content' => 'Respuesta propia de Alpha',
            'status' => 'completed',
        ]);

        $this->conversationB = Conversation::query()->create([
            'organization_id' => $this->orgB->id,
            'user_id' => $this->adminB->id,
            'case_id' => $this->caseB->id,
            'title' => 'Consulta Beta secreta',
        ]);
        AssistantMessage::query()->create([
            'conversation_id' => $this->conversationB->id,
            'role' => 'user',
            'content' => 'Pregunta secreta Beta',
            'status' => 'completed',
        ]);
        AssistantMessage::query()->create([
            'conversation_id' => $this->conversationB->id,
            'role' => 'assistant',
            'content' => 'Respuesta secreta con '.$this->secretB,
            'status' => 'completed',
        ]);

        $this->jobB = ProcessingJob::query()->create([
            'organization_id' => $this->orgB->id,
            'document_id' => $this->docB->id,
            'document_version_id' => $this->docB->current_version_id,
            'type' => 'ocr',
            'status' => 'completed',
            'progress' => 100,
            'result_text' => $this->secretB,
        ]);

        $this->searchBId = (string) Str::uuid();
        DB::table('saved_searches')->insert([
            'id' => $this->searchBId,
            'organization_id' => $this->orgB->id,
            'user_id' => $this->adminB->id,
            'name' => 'Búsqueda Beta',
            'name_encryption_version' => 0,
            'query' => 'zeta-9',
            'query_encryption_version' => 0,
            'filters' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->notificationB = UserNotification::query()->create([
            'organization_id' => $this->orgB->id,
            'user_id' => $this->adminB->public_id,
            'type' => 'document.ready',
            'title' => 'Aviso Beta',
            'body' => $this->secretB,
        ]);

        AuditEvent::query()->create([
            'organization_id' => $this->orgB->id,
            'actor_id' => $this->adminB->public_id,
            'action' => 'tenant.b.leak',
            'resource_type' => 'document',
            'resource_id' => $this->docB->id,
            'occurred_at' => now(),
        ]);

        $this->tokenA = app(ApiTokenService::class)->issue($this->adminA)['plainTextToken'];
        $this->tokenB = app(ApiTokenService::class)->issue($this->adminB)['plainTextToken'];
        $this->tokenConsultantA = app(ApiTokenService::class)->issue($this->consultantA)['plainTextToken'];
    }

    private function makeUser(Organization $organization, string $role, string $email): User
    {
        return User::query()->create([
            'organization_id' => $organization->id,
            'name' => ucfirst($role).' '.$organization->name,
            'email' => $email,
            'password' => Hash::make('correct-horse-battery'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function makeDocument(Organization $organization, LegalCase $case, string $title, string $content): Document
    {
        $document = Document::query()->create([
            'organization_id' => $organization->id,
            'case_id' => $case->id,
            'category_id' => $case->category_id,
            'title' => $title,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'status' => 'indexed',
        ]);
        $path = 'organizations/'.$organization->id.'/documents/'.$document->id.'/v1.enc';
        Storage::disk('private')->put($path, Crypt::encryptString('pdf-'.$organization->slug));
        $version = $document->versions()->create([
            'version_number' => 1,
            'file_name' => $title.'.pdf',
            'disk' => 'private',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'checksum' => hash('sha256', $content),
            'uploaded_by' => null,
            'extracted_text' => $content,
            'file_encryption_version' => 1,
        ]);
        $document->update(['current_version_id' => $version->id]);
        DocumentChunk::query()->create([
            'document_version_id' => $version->id,
            'chunk_index' => 0,
            'page' => 1,
            'content' => $content,
        ]);

        return $document->refresh();
    }

    private function api(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
