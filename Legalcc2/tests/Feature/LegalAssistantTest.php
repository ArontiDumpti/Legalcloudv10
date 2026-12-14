<?php

namespace Tests\Feature;

use App\Domain\Identity\ApiTokenService;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LegalAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_assistant_answers_parties_and_decision_from_extracted_text(): void
    {
        [$user, $case, $document] = $this->indexedResolution();
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];
        $conversation = $this->withToken($token)->postJson('/api/v1/conversaciones', [
            'title' => 'Consulta fiscal',
            'caseId' => $case->id,
        ])->assertCreated()->json('data.id');

        $parties = $this->withToken($token)->postJson("/api/v1/conversaciones/{$conversation}/mensajes", [
            'question' => '¿Quién es el imputado y quién es el agraviado?',
            'caseId' => $case->id,
            'documentIds' => [$document->id],
        ])->assertOk();

        $this->assertStringContainsString('PEDRO ALONSO RAMIREZ', $parties->json('content'));
        $this->assertStringContainsString('LUCIA FERNANDEZ SALAS', $parties->json('content'));
        $this->assertSame($document->id, $parties->json('citations.0.documentId'));

        $decision = $this->withToken($token)->postJson("/api/v1/conversaciones/{$conversation}/mensajes", [
            'question' => 'Resume la decisión final en sus disposiciones.',
            'caseId' => $case->id,
            'documentIds' => [$document->id],
        ])->assertOk();

        $this->assertStringContainsString('Primera disposición', $decision->json('content'));
        $this->assertStringContainsString('Segunda disposición', $decision->json('content'));
        $this->assertStringContainsString('Tercera disposición', $decision->json('content'));
        $this->assertStringContainsString('continuar la investigación', $decision->json('content'));
    }

    public function test_assistant_does_not_invent_parties_when_the_text_has_none(): void
    {
        [$user, $case, $document] = $this->indexedResolution('Solo hay un acta de recepción de documentos.');
        $token = app(ApiTokenService::class)->issue($user)['plainTextToken'];
        $conversation = $this->withToken($token)->postJson('/api/v1/conversaciones', [
            'title' => 'Consulta sin partes',
            'caseId' => $case->id,
        ])->assertCreated()->json('data.id');

        $answer = $this->withToken($token)->postJson("/api/v1/conversaciones/{$conversation}/mensajes", [
            'question' => '¿Quién es el imputado y quién es el agraviado?',
            'caseId' => $case->id,
            'documentIds' => [$document->id],
        ])->assertOk();

        $this->assertStringContainsString('No se identificó al imputado', $answer->json('content'));
        $this->assertStringContainsString('No se identificó al agraviado', $answer->json('content'));
    }

    /** @return array{User, LegalCase, Document} */
    private function indexedResolution(?string $text = null): array
    {
        $organization = Organization::query()->create([
            'name' => 'Fiscalía local',
            'slug' => 'fiscalia-'.fake()->unique()->numerify('###'),
        ]);
        $user = User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Consultor',
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('correct-horse-battery'),
            'role' => 'consultant',
            'status' => 'active',
        ]);
        $case = LegalCase::query()->create([
            'organization_id' => $organization->id,
            'reference' => 'EXP-FISC-001',
            'title' => 'Carpeta fiscal 001',
            'status' => 'open',
        ]);
        $content = $text ?? <<<'TEXT'
            CARPETA FISCAL 001-2025
            Imputado: PEDRO ALONSO RAMIREZ
            Agraviado: LUCIA FERNANDEZ SALAS
            DECISIÓN FINAL
            PRIMERA DISPOSICIÓN: Formalizar y continuar la investigación preparatoria.
            SEGUNDA DISPOSICIÓN: Notificar a las partes.
            TERCERA DISPOSICIÓN: Remitir copias al archivo del expediente.
            TEXT;
        $document = Document::query()->create([
            'organization_id' => $organization->id,
            'case_id' => $case->id,
            'title' => 'Disposición fiscal',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'status' => 'indexed',
        ]);
        $version = DocumentVersion::query()->create([
            'document_id' => $document->id,
            'version_number' => 1,
            'file_name' => 'disposicion.pdf',
            'disk' => 'private',
            'path' => 'test/disposicion.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'checksum' => hash('sha256', $content),
            'uploaded_by' => $user->public_id,
            'extracted_text' => $content,
        ]);
        $document->update(['current_version_id' => $version->id]);

        return [$user, $case, $document];
    }
}
