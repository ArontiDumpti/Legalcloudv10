<?php

namespace Tests\Feature;

use App\Domain\AI\Contracts\LlmProvider;
use App\Domain\AI\Providers\ExtractiveLlmProvider;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AssistantConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_stream_remembers_recent_turns_and_delete_stays_private(): void
    {
        config(['legalcloud.vector.enabled' => false]);
        $organization = $this->createOrganization();
        $user = $this->createUser($organization, 'consultant');
        $other = $this->createUser($organization, 'consultant');
        $case = LegalCase::query()->create([
            'organization_id' => $organization->id,
            'reference' => 'EXP-MEM-001',
            'title' => 'Memoria del asistente',
        ]);
        $document = $this->createIndexedChunk($user, $case, 'La Resolución 118 permite quince días hábiles para responder.');
        $provider = new class implements LlmProvider
        {
            public array $histories = [];

            public function answer(string $question, array $sources, string $mode = 'answer', bool $allowExternalLegal = false, array $history = []): string
            {
                $this->histories[] = $history;

                return 'Respuesta fundamentada [S1].';
            }
        };
        $this->app->instance(LlmProvider::class, $provider);
        $token = $this->login($user);
        $conversation = $this->withToken($token)->postJson('/api/v1/conversaciones', [
            'title' => 'Plazos',
            'caseId' => $case->id,
        ])->assertCreated()->json('data.id');

        $first = $this->withToken($token)->postJson("/api/v1/conversaciones/{$conversation}/flujo", [
            'question' => '¿Cuántos días hábiles permite la Resolución 118?',
            'caseId' => $case->id,
            'documentIds' => [$document->id],
        ]);
        $first->assertOk();
        $first->streamedContent();
        Auth::forgetGuards();

        $stream = $this->withToken($token)->postJson("/api/v1/conversaciones/{$conversation}/flujo", [
            'question' => '¿Cuántos días hábiles permite responder?',
            'caseId' => $case->id,
            'documentIds' => [$document->id],
        ]);
        $stream->assertOk();
        $this->assertStringContainsString('text/event-stream', (string) $stream->headers->get('content-type'));
        $body = $stream->streamedContent();
        $this->assertStringContainsString('event: token', $body);
        $this->assertStringContainsString('event: done', $body);
        $this->assertStringContainsString('Respuesta fundamentada [S1].', $body);
        $this->assertStringContainsString('"page":2', $body);

        $this->assertCount(2, $provider->histories);
        $this->assertSame([], $provider->histories[0]);
        $this->assertSame('user', $provider->histories[1][0]['role'] ?? null);
        $this->assertStringContainsString('Resolución 118', $provider->histories[1][0]['content'] ?? '');

        Auth::forgetGuards();
        $this->withToken($this->login($other))->deleteJson("/api/v1/conversaciones/{$conversation}")->assertNotFound();
        Auth::forgetGuards();
        $this->withToken($token)->deleteJson("/api/v1/conversaciones/{$conversation}")->assertNoContent();
        Auth::forgetGuards();
        $this->withToken($token)->getJson("/api/v1/conversaciones/{$conversation}")->assertNotFound();
        $this->assertNull(Conversation::queryWithoutTenant()->find($conversation));
    }

    public function test_extractive_stream_uses_the_previous_user_turn_for_a_short_follow_up(): void
    {
        $provider = new ExtractiveLlmProvider();
        $sources = [[
            'content' => 'La Resolución 118 permite quince días hábiles para responder.',
            'citation' => ['reference' => 1, 'title' => 'Resolución', 'page' => 2],
        ]];
        $withoutMemory = $provider->answer('¿y?', $sources, 'answer', false);
        $withMemory = $provider->answer('¿y?', $sources, 'answer', false, [
            ['role' => 'user', 'content' => '¿Qué permite la Resolución 118?'],
        ]);
        $chunks = iterator_to_array($provider->stream('¿y?', $sources, 'answer', false, [
            ['role' => 'user', 'content' => '¿Qué permite la Resolución 118?'],
        ]));

        $this->assertStringContainsString('no contienen una frase', $withoutMemory);
        $this->assertStringContainsString('Resolución 118', $withMemory);
        $this->assertSame($withMemory, implode('', $chunks));
    }

    private function createOrganization(): Organization
    {
        return Organization::query()->create([
            'name' => 'Assistant Org',
            'slug' => 'assistant-'.fake()->unique()->numerify('###'),
        ]);
    }

    private function createUser(Organization $organization, string $role): User
    {
        return User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Assistant User',
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('correct-horse-battery'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function createIndexedChunk(User $user, LegalCase $case, string $content): Document
    {
        $document = Document::query()->create([
            'organization_id' => $user->organization_id,
            'case_id' => $case->id,
            'title' => $case->title,
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'status' => 'indexed',
        ]);
        $version = $document->versions()->create([
            'version_number' => 1,
            'file_name' => 'source.pdf',
            'disk' => 'private',
            'path' => 'test/source.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'checksum' => hash('sha256', $content),
            'uploaded_by' => $user->public_id,
            'extracted_text' => $content,
        ]);
        $document->update(['current_version_id' => $version->id]);
        DocumentChunk::query()->create([
            'document_version_id' => $version->id,
            'chunk_index' => 0,
            'page' => 2,
            'content' => $content,
        ]);

        return $document->fresh();
    }

    private function login(User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ])->assertOk()->json('accessToken');
    }
}
