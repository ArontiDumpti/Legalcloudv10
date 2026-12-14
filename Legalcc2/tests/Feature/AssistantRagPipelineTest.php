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

class AssistantRagPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_ask_requires_a_fiscal_folder_case_id(): void
    {
        [$user] = $this->seedCaseWithText();
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];
        $conversation = $this->withToken($token)->postJson('/api/v1/conversaciones', [
            'title' => 'Sin carpeta',
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson("/api/v1/conversaciones/{$conversation}/mensajes", [
            'question' => '¿Quién es el imputado?',
        ])->assertStatus(422)->assertJsonValidationErrors(['caseId']);
    }

    public function test_pipeline_answers_from_authorized_case_documents_with_sources(): void
    {
        [$user, $case, $document] = $this->seedCaseWithText();
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $answer = $this->withToken($token)->postJson('/api/v1/queries', [
            'question' => '¿Quién es el imputado y quién es el agraviado?',
            'caseId' => $case->id,
            'documentIds' => [$document->id],
        ])->assertOk();

        $this->assertStringContainsString('PEDRO ALONSO RAMIREZ', $answer->json('content'));
        $this->assertStringContainsString('LUCIA FERNANDEZ SALAS', $answer->json('content'));
        $this->assertSame($document->id, $answer->json('citations.0.documentId'));
        $this->assertNotEmpty($answer->json('citations.0.excerpt'));
    }

    public function test_external_legal_request_is_labeled_in_extractive_mode(): void
    {
        [$user, $case, $document] = $this->seedCaseWithText();
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];

        $answer = $this->withToken($token)->postJson('/api/v1/queries', [
            'question' => 'Resume la decisión y complementa con conocimiento jurídico general.',
            'caseId' => $case->id,
            'documentIds' => [$document->id],
        ])->assertOk();

        $this->assertStringContainsString('Información externa al expediente', $answer->json('content'));
        $this->assertSame($document->id, $answer->json('citations.0.documentId'));
    }

    /** @return array{User, LegalCase, Document} */
    private function seedCaseWithText(): array
    {
        $organization = Organization::query()->create([
            'name' => 'Fiscalía RAG',
            'slug' => 'fiscalia-rag-'.fake()->unique()->numerify('###'),
        ]);
        $user = User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Consultor RAG',
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'consultant',
            'status' => 'active',
        ]);
        $case = LegalCase::query()->create([
            'organization_id' => $organization->id,
            'reference' => 'EXP-RAG-FLOW',
            'title' => 'Carpeta fiscal RAG',
            'status' => 'open',
        ]);
        $content = <<<'TEXT'
            CARPETA FISCAL 001-2025
            Imputado: PEDRO ALONSO RAMIREZ
            Agraviado: LUCIA FERNANDEZ SALAS
            DECISIÓN FINAL
            PRIMERA DISPOSICIÓN: Formalizar y continuar la investigación preparatoria.
            SEGUNDA DISPOSICIÓN: Notificar a las partes.
            TEXT;
        $document = Document::query()->create([
            'organization_id' => $organization->id,
            'case_id' => $case->id,
            'title' => 'Disposición fiscal RAG',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'status' => 'indexed',
        ]);
        $version = DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version_number' => 1,
            'file_name' => 'disposicion-rag.pdf',
            'disk' => 'private',
            'path' => 'test/disposicion-rag.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'checksum' => hash('sha256', $content),
            'uploaded_by' => $user->public_id,
            'extracted_text' => $content,
        ]);
        $document->update(['current_version_id' => $version->id]);
        DocumentChunk::query()->create([
            'document_version_id' => $version->id,
            'chunk_index' => 0,
            'page' => 1,
            'content' => $content,
        ]);

        return [$user, $case, $document];
    }
}
