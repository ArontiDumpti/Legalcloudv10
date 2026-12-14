<?php

namespace Tests\Feature;

use App\Domain\AI\VectorIndexService;
use App\Domain\Tenancy\TenantContext;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Optional PostgreSQL/pgvector RAG isolation checks for Paso 8/8.
 * Skips when VECTOR_DB_ENABLED is false or pdo_pgsql is missing.
 */
class PgvectorTenantIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('pdo_pgsql')) {
            $this->markTestSkipped('pdo_pgsql extension is not installed.');
        }

        if (! config('legalcloud.vector.enabled')) {
            $this->markTestSkipped('VECTOR_DB_ENABLED is false; pgvector integration skipped.');
        }

        try {
            DB::connection(config('legalcloud.vector.connection'))->select('SELECT 1');
        } catch (\Throwable $exception) {
            $this->markTestSkipped('PostgreSQL vector connection unavailable: '.$exception->getMessage());
        }
    }

    public function test_vector_search_never_returns_foreign_organization_documents(): void
    {
        $orgA = Organization::query()->create([
            'name' => 'Vector Org A',
            'slug' => 'vector-org-a',
            'status' => 'active',
        ]);
        $orgB = Organization::query()->create([
            'name' => 'Vector Org B',
            'slug' => 'vector-org-b',
            'status' => 'active',
        ]);

        [$chunkA, $docA] = $this->seedDocumentWithChunk($orgA, 'Texto exclusivo Alpha para RAG.');
        [$chunkB] = $this->seedDocumentWithChunk($orgB, 'Texto exclusivo Beta confidencial.');

        $vectors = app(VectorIndexService::class);

        app(TenantContext::class)->runAs($orgA->id, function () use ($vectors, $chunkA): void {
            $vectors->index($chunkA);
        });
        app(TenantContext::class)->runAs($orgB->id, function () use ($vectors, $chunkB): void {
            $vectors->index($chunkB);
        });

        app(TenantContext::class)->boot($orgA->id);
        $result = $vectors->search('texto exclusivo', $orgA->id, [], 1, 10);
        $documentIds = collect($result['data'])->pluck('document.id')->all();

        $this->assertContains($docA->id, $documentIds);
        $this->assertNotContains(
            Document::queryWithoutTenant()->where('organization_id', $orgB->id)->value('id'),
            $documentIds
        );

        $connection = DB::connection(config('legalcloud.vector.connection'));
        $connection->update(
            'UPDATE document_vectors SET organization_id = ? WHERE document_version_id = ? AND chunk_index = ?',
            [$orgB->id, $chunkA->document_version_id, $chunkA->chunk_index]
        );

        $this->artisan('legalcloud:repair-vector-tenancy')->assertSuccessful();

        $row = $connection->selectOne(
            'SELECT organization_id FROM document_vectors WHERE document_version_id = ? AND chunk_index = ?',
            [$chunkA->document_version_id, $chunkA->chunk_index]
        );
        $this->assertSame($orgA->id, $row->organization_id);
    }

    /** @return array{0: DocumentChunk, 1: Document} */
    private function seedDocumentWithChunk(Organization $organization, string $content): array
    {
        return app(TenantContext::class)->runAs($organization->id, function () use ($organization, $content): array {
            $case = LegalCase::query()->create([
                'organization_id' => $organization->id,
                'reference' => 'EXP-VEC-'.substr($organization->slug, -6),
                'title' => 'Caso '.$organization->name,
                'status' => 'open',
            ]);
            $document = Document::query()->create([
                'organization_id' => $organization->id,
                'case_id' => $case->id,
                'title' => 'Doc '.$organization->name,
                'mime_type' => 'text/plain',
                'size_bytes' => strlen($content),
                'status' => 'indexed',
            ]);
            $version = DocumentVersion::query()->create([
                'organization_id' => $organization->id,
                'document_id' => $document->id,
                'version_number' => 1,
                'file_name' => 'doc.txt',
                'disk' => 'private',
                'path' => 'organizations/'.$organization->id.'/documents/'.$document->id.'/v1.txt',
                'mime_type' => 'text/plain',
                'size_bytes' => strlen($content),
                'checksum' => hash('sha256', $content),
                'extracted_text' => $content,
            ]);
            $document->update(['current_version_id' => $version->id]);
            $chunk = DocumentChunk::query()->create([
                'organization_id' => $organization->id,
                'document_version_id' => $version->id,
                'chunk_index' => 0,
                'page' => 1,
                'content' => $content,
            ]);

            return [$chunk->fresh(), $document->fresh()];
        });
    }
}
