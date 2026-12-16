<?php

namespace Tests\Feature;

use App\Domain\AI\VectorIndexService;
use App\Jobs\IndexDocumentEmbeddings;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class IndexDocumentEmbeddingsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_reprocessing_an_old_version_does_not_drop_the_current_vectors(): void
    {
        config(['legalcloud.vector.enabled' => true]);
        [$document, $current, $previous] = $this->versions();

        $historical = Mockery::mock(VectorIndexService::class);
        $historical->shouldReceive('forgetVersion')->once()->with($previous->id);
        $historical->shouldNotReceive('retainVersion');
        (new IndexDocumentEmbeddings($previous->id))->handle($historical);

        $live = Mockery::mock(VectorIndexService::class);
        $live->shouldReceive('forgetVersion')->once()->with($current->id);
        $live->shouldReceive('retainVersion')->once()->with($document->id, $current->id);
        (new IndexDocumentEmbeddings($current->id))->handle($live);
        $this->addToAssertionCount(2);
    }

    /**
     * @return array{0: Document, 1: DocumentVersion, 2: DocumentVersion}
     */
    private function versions(): array
    {
        $organization = Organization::query()->create(['name' => 'Vectores', 'slug' => 'vectores', 'plan' => 'pro']);
        $case = LegalCase::query()->create([
            'organization_id' => $organization->id,
            'reference' => 'EXP-VEC',
            'title' => 'Contrato',
            'matter' => 'civil',
            'status' => 'open',
        ]);
        $document = Document::query()->create([
            'organization_id' => $organization->id,
            'case_id' => $case->id,
            'title' => 'Clausula',
            'mime_type' => 'application/pdf',
            'size_bytes' => 12,
            'status' => 'indexed',
        ]);
        $previous = $this->version($document, 1);
        $current = $this->version($document, 2);
        $document->update(['current_version_id' => $current->id]);

        return [$document->refresh(), $current, $previous];
    }

    private function version(Document $document, int $number): DocumentVersion
    {
        return DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version_number' => $number,
            'file_name' => 'clausula-v'.$number.'.pdf',
            'disk' => 'private',
            'path' => 'test/clausula-v'.$number.'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 12,
            'checksum' => hash('sha256', 'v'.$number),
        ]);
    }
}
