<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HybridSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_busqueda_finds_exact_identifiers_and_collapses_duplicate_fragments(): void
    {
        config(['legalcloud.vector.enabled' => false]);
        [$user, $document] = $this->corpus();
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $response = $this->withToken($token)->postJson('/api/v1/busqueda', [
            'query' => 'DNI 45678912 en C.F.181-2026',
            'mode' => 'hybrid',
        ])->assertOk();

        $this->assertSame(1, (int) $response->json('meta.total'));
        $this->assertSame($document->id, $response->json('data.0.document.id'));
        $this->assertStringContainsString('45678912', (string) $response->json('data.0.excerpt'));
        $this->assertContains('45678912', $response->json('data.0.highlights'));
        $this->assertSame(2, $response->json('data.0.page'));
        $this->assertContains($response->json('data.0.match'), ['exact', 'hybrid']);
    }

    public function test_hybrid_search_finds_a_related_concept_without_embeddings(): void
    {
        config(['legalcloud.vector.enabled' => false]);
        [$user, $document] = $this->corpus();
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $response = $this->withToken($token)->postJson('/api/v1/busqueda', [
            'query' => 'plazo de contestación',
            'mode' => 'hybrid',
        ])->assertOk();

        $ids = collect($response->json('data'))->pluck('document.id');
        $this->assertTrue($ids->contains($document->id));
        $hit = collect($response->json('data'))->firstWhere('document.id', $document->id);
        $this->assertStringContainsString('término', (string) $hit['excerpt']);
        $this->assertTrue(collect($hit['highlights'])->contains(fn ($item) => str_contains(mb_strtolower((string) $item), 'término') || str_contains(mb_strtolower((string) $item), 'termino') || str_contains(mb_strtolower((string) $item), 'contestar')));
        $this->assertContains($hit['match'], ['semantic', 'hybrid']);
    }

    public function test_exact_identifier_outranks_a_document_that_only_shares_the_topic(): void
    {
        config(['legalcloud.vector.enabled' => false]);
        [$user, $exact, $related] = $this->corpus(withRelated: true);
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $response = $this->withToken($token)->postJson('/api/v1/search', [
            'query' => '45678912 plazo de contestación',
            'mode' => 'hybrid',
        ])->assertOk();

        $this->assertSame($exact->id, $response->json('data.0.document.id'));
        $this->assertNotSame($related->id, $response->json('data.0.document.id'));
    }

    public function test_hybrid_search_never_returns_another_organizations_fragment(): void
    {
        config(['legalcloud.vector.enabled' => false]);
        [$user] = $this->corpus();
        $foreign = $this->organization('Fiscalía ajena');
        $foreignCase = $this->makeCase($foreign, 'ZETA-9');
        $foreignDocument = $this->makeDocument($foreign, $foreignCase, 'Secreto', 'El DNI 45678912 y el plazo de contestación del expediente ZETA-9.');
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $response = $this->withToken($token)->postJson('/api/v1/busqueda', [
            'query' => 'ZETA-9',
            'mode' => 'hybrid',
        ])->assertOk();

        $this->assertSame(0, (int) $response->json('meta.total'));
        $this->assertNotSame($foreignDocument->id, $response->json('data.0.document.id'));
    }

    /**
     * @return array{User, Document, Document|null}
     */
    private function corpus(bool $withRelated = false): array
    {
        $organization = $this->organization('Fiscalía propia');
        $user = User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Analista',
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'records_manager',
            'status' => 'active',
        ]);
        $case = $this->makeCase($organization, 'C.F.181-2026');
        $document = $this->makeDocument(
            $organization,
            $case,
            'Desobediencia a la autoridad',
            'Primera página sin el dato.',
            'El DNI 45678912 figura en C.F.181-2026. El término para contestar es de quince días.',
        );
        $related = null;
        if ($withRelated) {
            $related = $this->makeDocument(
                $organization,
                $case,
                'Otro escrito',
                'Se discute el término de una contestación distinta, sin el documento de identidad.',
            );
        }

        return [$user, $document, $related];
    }

    private function organization(string $name): Organization
    {
        return Organization::query()->create([
            'name' => $name,
            'slug' => str($name)->slug().'-'.fake()->unique()->numerify('###'),
            'status' => 'active',
            'plan' => 'pro',
        ]);
    }

    private function makeCase(Organization $organization, string $reference): LegalCase
    {
        return LegalCase::query()->create([
            'organization_id' => $organization->id,
            'reference' => $reference,
            'title' => 'Causa '.$reference,
            'status' => 'open',
        ]);
    }

    private function makeDocument(Organization $organization, LegalCase $case, string $title, string $first, ?string $second = null): Document
    {
        $userId = User::query()->where('organization_id', $organization->id)->value('public_id');
        $document = Document::query()->create([
            'organization_id' => $organization->id,
            'case_id' => $case->id,
            'title' => $title,
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'status' => 'indexed',
        ]);
        $version = $document->versions()->create([
            'version_number' => 1,
            'file_name' => 'escrito.pdf',
            'disk' => 'private',
            'path' => "organizations/{$organization->id}/{$document->id}.enc",
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'checksum' => hash('sha256', $first.$second),
            'uploaded_by' => $userId,
            'file_encryption_version' => 1,
        ]);
        $document->update(['current_version_id' => $version->id]);
        $this->chunk($version, 0, 1, $first);
        if ($second !== null) {
            $this->chunk($version, 1, 2, $second);
        }

        return $document->refresh();
    }

    private function chunk(DocumentVersion $version, int $index, int $page, string $text): void
    {
        DocumentChunk::query()->create([
            'document_version_id' => $version->id,
            'chunk_index' => $index,
            'page' => $page,
            'content' => $text,
        ]);
    }
}
