<?php

namespace Tests\Feature;

use App\Domain\Tenancy\ParentOrganizationMismatch;
use App\Domain\Tenancy\TenantContext;
use App\Models\AssistantMessage;
use App\Models\CaseParticipant;
use App\Models\Citation;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Paso 5/8: aislamiento de tablas hijas de documentos/expedientes con organization_id.
 */
class DocumentCaseChildIsolationTest extends TestCase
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

    private DocumentVersion $versionA;

    private DocumentVersion $versionB;

    private DocumentChunk $chunkA;

    private DocumentChunk $chunkB;

    private Conversation $conversationA;

    private AssistantMessage $messageA;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->seedTenants();
        app(TenantContext::class)->clear();
    }

    public function test_child_rows_are_backfilled_with_parent_organization_id(): void
    {
        $this->assertSame($this->orgA->id, $this->versionA->organization_id);
        $this->assertSame($this->orgB->id, $this->versionB->organization_id);
        $this->assertSame($this->orgA->id, $this->chunkA->organization_id);
        $this->assertSame($this->orgB->id, $this->chunkB->organization_id);
        $this->assertSame($this->orgA->id, $this->messageA->organization_id);
    }

    public function test_fail_closed_and_tenant_reads_for_versions_and_chunks(): void
    {
        $this->assertSame(0, DocumentVersion::query()->count());
        $this->assertSame(0, DocumentChunk::query()->count());

        app(TenantContext::class)->boot($this->orgA->id);

        $this->assertSame([$this->versionA->id], DocumentVersion::query()->pluck('id')->all());
        $this->assertNull(DocumentVersion::query()->find($this->versionB->id));
        $this->assertSame([$this->chunkA->id], DocumentChunk::query()->pluck('id')->all());
        $this->assertNull(DocumentChunk::query()->find($this->chunkB->id));
    }

    public function test_update_and_delete_queries_cannot_touch_foreign_versions_or_chunks(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);

        $this->assertSame(0, DocumentVersion::query()->whereKey($this->versionB->id)->update(['change_note' => 'hack']));
        $this->assertNull($this->versionB->fresh()->change_note);

        $this->assertSame(0, DocumentChunk::query()->whereKey($this->chunkB->id)->delete());
        $this->assertTrue(DocumentChunk::queryWithoutTenant()->whereKey($this->chunkB->id)->exists());

        $this->assertSame(1, DocumentChunk::query()->whereKey($this->chunkA->id)->delete());
        $this->assertFalse(DocumentChunk::queryWithoutTenant()->whereKey($this->chunkA->id)->exists());
    }

    public function test_version_rejects_organization_id_different_from_document(): void
    {
        $this->expectException(ParentOrganizationMismatch::class);

        DocumentVersion::queryWithoutTenant()->create([
            'organization_id' => $this->orgB->id,
            'document_id' => $this->docA->id,
            'version_number' => 99,
            'file_name' => 'x.pdf',
            'disk' => 'private',
            'path' => 'x.enc',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1,
            'checksum' => hash('sha256', 'x'),
            'file_encryption_version' => 1,
        ]);
    }

    public function test_chunk_rejects_organization_id_different_from_version(): void
    {
        $this->expectException(ParentOrganizationMismatch::class);

        DocumentChunk::queryWithoutTenant()->create([
            'organization_id' => $this->orgB->id,
            'document_version_id' => $this->versionA->id,
            'chunk_index' => 9,
            'page' => 1,
            'content' => 'leak',
        ]);
    }

    public function test_case_participant_is_scoped_and_aligned_with_case(): void
    {
        $participantA = CaseParticipant::query()->create([
            'organization_id' => $this->orgA->id,
            'case_id' => $this->caseA->id,
            'user_id' => $this->userA->public_id,
            'assigned_by' => $this->userA->public_id,
        ]);

        CaseParticipant::query()->create([
            'organization_id' => $this->orgB->id,
            'case_id' => $this->caseB->id,
            'user_id' => $this->userB->public_id,
            'assigned_by' => $this->userB->public_id,
        ]);

        app(TenantContext::class)->boot($this->orgA->id);
        $this->assertSame([$participantA->id], CaseParticipant::query()->pluck('id')->all());

        $this->expectException(ParentOrganizationMismatch::class);
        CaseParticipant::queryWithoutTenant()->create([
            'organization_id' => $this->orgB->id,
            'case_id' => $this->caseA->id,
            'user_id' => $this->userB->public_id,
        ]);
    }

    public function test_citation_rejects_document_from_another_organization(): void
    {
        $this->expectException(ParentOrganizationMismatch::class);

        Citation::queryWithoutTenant()->create([
            'organization_id' => $this->orgA->id,
            'assistant_message_id' => $this->messageA->id,
            'reference_number' => 1,
            'document_id' => $this->docB->id,
            'document_version_id' => $this->versionB->id,
            'excerpt' => 'cross',
            'relevance' => 0.5,
        ]);
    }

    public function test_citation_and_message_reads_stay_inside_tenant(): void
    {
        $citation = Citation::query()->create([
            'organization_id' => $this->orgA->id,
            'assistant_message_id' => $this->messageA->id,
            'reference_number' => 1,
            'document_id' => $this->docA->id,
            'document_version_id' => $this->versionA->id,
            'excerpt' => 'ok',
            'relevance' => 0.9,
        ]);

        app(TenantContext::class)->clear();
        $this->assertSame(0, Citation::query()->count());
        $this->assertSame(0, AssistantMessage::query()->count());

        app(TenantContext::class)->boot($this->orgA->id);
        $this->assertSame($citation->id, Citation::query()->first()?->id);
        $this->assertSame($this->messageA->id, AssistantMessage::query()->first()?->id);

        app(TenantContext::class)->boot($this->orgB->id);
        $this->assertNull(Citation::query()->find($citation->id));
        $this->assertNull(AssistantMessage::query()->find($this->messageA->id));
    }

    public function test_document_relation_still_loads_own_versions_without_leaking(): void
    {
        app(TenantContext::class)->boot($this->orgA->id);
        $document = Document::query()->with('versions', 'currentVersion')->findOrFail($this->docA->id);

        $this->assertSame([$this->versionA->id], $document->versions->pluck('id')->all());
        $this->assertSame($this->versionA->id, $document->currentVersion?->id);
        $this->assertNull(Document::query()->find($this->docB->id));
    }

    private function seedTenants(): void
    {
        $this->orgA = Organization::query()->create([
            'name' => 'Child Org A',
            'slug' => 'child-a-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);
        $this->orgB = Organization::query()->create([
            'name' => 'Child Org B',
            'slug' => 'child-b-'.fake()->unique()->numerify('###'),
            'status' => 'active',
        ]);

        $this->userA = User::query()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'User A',
            'email' => 'child-a-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);
        $this->userB = User::query()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'User B',
            'email' => 'child-b-'.fake()->unique()->numerify('###').'@example.test',
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'administrator',
            'status' => 'active',
        ]);

        $this->caseA = LegalCase::query()->create([
            'organization_id' => $this->orgA->id,
            'reference' => 'EXP-CHILD-A',
            'title' => 'Caso A',
            'status' => 'open',
        ]);
        $this->caseB = LegalCase::query()->create([
            'organization_id' => $this->orgB->id,
            'reference' => 'EXP-CHILD-B',
            'title' => 'Caso B',
            'status' => 'open',
        ]);

        $this->docA = $this->makeDocument($this->orgA, $this->caseA, 'Doc A', 'texto A');
        $this->docB = $this->makeDocument($this->orgB, $this->caseB, 'Doc B', 'texto B secreto');
        $this->versionA = $this->docA->currentVersion;
        $this->versionB = $this->docB->currentVersion;
        $this->chunkA = DocumentChunk::queryWithoutTenant()->where('document_version_id', $this->versionA->id)->firstOrFail();
        $this->chunkB = DocumentChunk::queryWithoutTenant()->where('document_version_id', $this->versionB->id)->firstOrFail();

        $this->conversationA = Conversation::query()->create([
            'organization_id' => $this->orgA->id,
            'user_id' => $this->userA->id,
            'case_id' => $this->caseA->id,
            'title' => 'Conv A',
        ]);
        $this->messageA = AssistantMessage::query()->create([
            'conversation_id' => $this->conversationA->id,
            'role' => 'assistant',
            'content' => 'Respuesta A',
            'status' => 'completed',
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
        $path = 'organizations/'.$organization->id.'/documents/'.$document->id.'/v1.enc';
        Storage::disk('private')->put($path, Crypt::encryptString('pdf'));
        $version = $document->versions()->create([
            'version_number' => 1,
            'file_name' => $title.'.pdf',
            'disk' => 'private',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'checksum' => hash('sha256', $content),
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
}
