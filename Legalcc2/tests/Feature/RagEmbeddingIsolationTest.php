<?php

namespace Tests\Feature;

use App\Domain\AI\RagAnswerService;
use App\Domain\AI\VectorIndexService;
use App\Domain\Documents\DocumentTextSearch;
use App\Domain\Identity\ApiTokenService;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantContextUnavailable;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Paso 6/8: aislamiento de embeddings / RAG / búsqueda léxica entre organizaciones.
 */
class RagEmbeddingIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $userA;

    private User $userB;

    private LegalCase $caseA;

    private LegalCase $caseB;

    private Document $docA;

    private Document $docB;

    private string $tokenA;

    private string $tokenB;

    private string $secretA = 'MARCA-ALPHA-ORG-A-unico';

    private string $secretB = 'MARCA-BETA-ORG-B-secreto-zeta';

    protected function setUp(): void
    {
        parent::setUp();
        config(['legalcloud.vector.enabled' => false]);
        $this->seedTenants();
        app(TenantContext::class)->clear();
    }

    public function test_keyword_search_never_returns_foreign_organization_secrets(): void
    {
        $this->api($this->tokenA)->postJson('/api/v1/search', [
            'query' => 'zeta',
            'mode' => 'keyword',
        ])->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);

        $own = $this->api($this->tokenA)->postJson('/api/v1/search', [
            'query' => 'ALPHA-ORG-A',
            'mode' => 'keyword',
        ])->assertOk();

        $this->assertGreaterThanOrEqual(1, (int) $own->json('meta.total'));
        $this->assertSame($this->docA->id, $own->json('data.0.document.id'));
    }

    public function test_rag_answers_only_from_caller_organization_documents(): void
    {
        $answerA = $this->api($this->tokenA)->postJson('/api/v1/queries', [
            'question' => '¿Qué marca aparece en el texto?',
            'caseId' => $this->caseA->id,
            'documentIds' => [$this->docA->id],
        ])->assertOk();

        $this->assertStringContainsString('ALPHA-ORG-A', (string) $answerA->json('content'));
        $this->assertStringNotContainsString($this->secretB, (string) $answerA->json('content'));
        $this->assertSame($this->docA->id, $answerA->json('citations.0.documentId'));

        $answerB = $this->api($this->tokenB)->postJson('/api/v1/queries', [
            'question' => '¿Qué marca secreta aparece?',
            'caseId' => $this->caseB->id,
            'documentIds' => [$this->docB->id],
        ])->assertOk();

        $this->assertStringContainsString('BETA-ORG-B', (string) $answerB->json('content'));
        $this->assertStringNotContainsString($this->secretA, (string) $answerB->json('content'));
        $this->assertSame($this->docB->id, $answerB->json('citations.0.documentId'));
    }

    public function test_rag_rejects_foreign_document_ids_even_when_case_is_own(): void
    {
        $this->api($this->tokenA)->postJson('/api/v1/queries', [
            'question' => 'Intenta filtrar el secreto beta',
            'caseId' => $this->caseA->id,
            'documentIds' => [$this->docB->id],
        ])->assertStatus(422);
    }

    public function test_alternating_tenant_context_isolates_lexical_retrieval(): void
    {
        $rag = app(RagAnswerService::class);
        $tenant = app(TenantContext::class);

        $tenant->boot($this->orgA->id);
        $resultA = $rag->answer('¿Qué marca?', $this->orgA->id, [
            'caseId' => $this->caseA->id,
            'documentIds' => [$this->docA->id],
        ]);
        $this->assertStringContainsString('ALPHA-ORG-A', $resultA['content']);
        $this->assertStringNotContainsString($this->secretB, $resultA['content']);

        $tenant->clear();
        $this->expectException(TenantContextUnavailable::class);
        $rag->answer('¿Qué marca?', $this->orgA->id, [
            'caseId' => $this->caseA->id,
            'documentIds' => [$this->docA->id],
        ]);
    }

    public function test_switched_context_cannot_read_previous_tenant_passages(): void
    {
        $rag = app(RagAnswerService::class);
        $tenant = app(TenantContext::class);

        $tenant->boot($this->orgA->id);
        $rag->answer('marca alpha', $this->orgA->id, [
            'caseId' => $this->caseA->id,
            'documentIds' => [$this->docA->id],
        ]);

        $tenant->boot($this->orgB->id);
        $resultB = $rag->answer('marca beta secreta', $this->orgB->id, [
            'caseId' => $this->caseB->id,
            'documentIds' => [$this->docB->id],
        ]);
        $this->assertStringContainsString('BETA-ORG-B', $resultB['content']);
        $this->assertStringNotContainsString($this->secretA, $resultB['content']);

        $this->expectException(TenantContextUnavailable::class);
        $rag->answer('marca', $this->orgA->id, [
            'caseId' => $this->caseA->id,
            'documentIds' => [$this->docA->id],
        ]);
    }

    public function test_text_search_service_rejects_mismatched_organization_argument(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);

        $this->expectException(TenantContextUnavailable::class);
        app(DocumentTextSearch::class)->search('ALPHA', $this->orgB->id, [], 1, 20);
    }

    public function test_vector_index_service_requires_tenant_even_when_enabled(): void
    {
        config(['legalcloud.vector.enabled' => true]);
        app(TenantContext::class)->clear();

        $this->expectException(TenantContextUnavailable::class);
        app(VectorIndexService::class)->search('q', $this->orgA->id, [], 1, 10);
    }

    public function test_concurrent_style_alternating_http_rag_queries_do_not_leak(): void
    {
        foreach ([$this->tokenA, $this->tokenB, $this->tokenA, $this->tokenB] as $index => $token) {
            $isA = $index % 2 === 0;
            $response = $this->api($token)->postJson('/api/v1/queries', [
                'question' => '¿Qué marca propia aparece?',
                'caseId' => $isA ? $this->caseA->id : $this->caseB->id,
                'documentIds' => [$isA ? $this->docA->id : $this->docB->id],
            ])->assertOk();

            if ($isA) {
                $this->assertStringContainsString('ALPHA-ORG-A', (string) $response->json('content'));
                $this->assertStringNotContainsString($this->secretB, (string) $response->json('content'));
            } else {
                $this->assertStringContainsString('BETA-ORG-B', (string) $response->json('content'));
                $this->assertStringNotContainsString($this->secretA, (string) $response->json('content'));
            }
        }
    }

    private function seedTenants(): void
    {
        $this->orgA = Organization::query()->create([
            'name' => 'RAG Org A',
            'slug' => 'rag-a-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);
        $this->orgB = Organization::query()->create([
            'name' => 'RAG Org B',
            'slug' => 'rag-b-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);

        $this->userA = $this->makeUser($this->orgA, 'user-a');
        $this->userB = $this->makeUser($this->orgB, 'user-b');
        $this->tokenA = app(ApiTokenService::class)->issue($this->userA)['plainTextToken'];
        $this->tokenB = app(ApiTokenService::class)->issue($this->userB)['plainTextToken'];

        $this->caseA = LegalCase::query()->create([
            'organization_id' => $this->orgA->id,
            'reference' => 'EXP-RAG-A',
            'title' => 'Caso A',
            'status' => 'open',
        ]);
        $this->caseB = LegalCase::query()->create([
            'organization_id' => $this->orgB->id,
            'reference' => 'EXP-RAG-B',
            'title' => 'Caso B',
            'status' => 'open',
        ]);

        $this->docA = $this->makeDocument($this->orgA, $this->caseA, 'Doc A', $this->secretA.' con ALPHA-ORG-A visible.');
        $this->docB = $this->makeDocument($this->orgB, $this->caseB, 'Doc B', $this->secretB.' con BETA-ORG-B visible.');
    }

    private function makeUser(Organization $organization, string $label): User
    {
        return User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Consultor '.$label,
            'email' => $label.'-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'consultant',
            'status' => 'active',
        ]);
    }

    private function makeDocument(Organization $organization, LegalCase $case, string $title, string $content): Document
    {
        $document = Document::query()->create([
            'organization_id' => $organization->id,
            'case_id' => $case->id,
            'title' => $title,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'status' => 'indexed',
        ]);
        $version = DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version_number' => 1,
            'file_name' => $title.'.pdf',
            'disk' => 'private',
            'path' => 'test/'.$organization->slug.'/'.$title.'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'checksum' => hash('sha256', $content),
            'extracted_text' => $content,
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
