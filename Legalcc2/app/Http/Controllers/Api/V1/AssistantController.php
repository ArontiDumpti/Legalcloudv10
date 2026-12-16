<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\RecordScope;
use App\Domain\AI\AssistantQueryPipeline;
use App\Domain\AI\EmbeddingProviderFailed;
use App\Domain\AI\EmbeddingProviderNotConfigured;
use App\Domain\AI\LlmProviderFailed;
use App\Domain\AI\ProviderNotConfigured;
use App\Domain\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AskAssistantRequest;
use App\Http\Requests\Api\V1\CreateConversationRequest;
use App\Http\Resources\Api\V1\AssistantMessageResource;
use App\Http\Resources\Api\V1\ConversationResource;
use App\Domain\Tenancy\TenantContext;
use App\Models\AssistantMessage;
use App\Models\Citation;
use App\Models\Conversation;
use App\Models\ProcessingJob;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AssistantController extends Controller
{
    public function index(Request $request)
    {
        $conversations = Conversation::query()->where('organization_id', $request->user()->organization_id)
            ->where('user_id', $request->user()->id)->latest('updated_at')
            ->paginate(min(max((int) $request->query('perPage', 20), 1), 100));

        return ConversationResource::collection($conversations);
    }

    public function store(CreateConversationRequest $request, AuditLogger $audit): JsonResponse
    {
        $conversation = Conversation::query()->create([
            'organization_id' => $request->user()->organization_id,
            'user_id' => $request->user()->id,
            'case_id' => $request->validated('caseId'),
            'title' => $request->validated('title') ?: 'Nueva consulta',
        ]);
        $audit->record($request, $request->user(), 'assistant.conversation_created', 'conversation', $conversation->id);

        return (new ConversationResource($conversation))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $conversationId): JsonResponse
    {
        $conversation = $this->findConversation($request, $conversationId)->load('messages.citations.document');

        return response()->json([
            'data' => (new ConversationResource($conversation))->resolve(),
            'messages' => AssistantMessageResource::collection($conversation->messages)->resolve(),
        ]);
    }

    public function query(AskAssistantRequest $request, AuditLogger $audit, AssistantQueryPipeline $pipeline): JsonResponse
    {
        $conversation = Conversation::query()->create([
            'organization_id' => $request->user()->organization_id,
            'user_id' => $request->user()->id,
            'case_id' => $request->validated('caseId'),
            'title' => mb_substr($request->validated('question'), 0, 80),
        ]);
        $audit->record($request, $request->user(), 'assistant.query', 'conversation', $conversation->id);

        return $this->ask($request, $conversation->id, $audit, $pipeline);
    }

    public function summarize(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['documentoId' => ['required', 'uuid']]);
        $document = app(RecordScope::class)->documents($request->user())->with('currentVersion')->findOrFail($data['documentoId']);
        $this->authorize('view', $document);
        abort_unless($document->current_version_id, 409, 'El documento no tiene una versión almacenada.');
        $text = trim((string) $document->currentVersion?->extracted_text);
        $summary = $text === ''
            ? 'El documento todavía no tiene texto extraído. Solicita el procesamiento OCR antes de generar el resumen.'
            : mb_substr(preg_replace('/\s+/', ' ', $text) ?? $text, 0, 700);
        $job = ProcessingJob::query()->create([
            'organization_id' => $document->organization_id,
            'document_id' => $document->id,
            'document_version_id' => $document->current_version_id,
            'type' => 'summary',
            'status' => 'completed',
            'progress' => 100,
            'result_text' => $summary,
            'started_at' => now(),
            'completed_at' => now(),
        ]);
        $audit->record($request, $request->user(), 'document.summary_requested', 'document', $document->id, ['resumenId' => $job->id]);

        return response()->json([
            'id' => $job->id,
            'documentoId' => $document->id,
            'status' => $job->status,
            'text' => $job->result_text,
        ], 201);
    }

    public function showSummary(Request $request, string $summaryId): JsonResponse
    {
        $job = ProcessingJob::query()->where('organization_id', $request->user()->organization_id)
            ->where('type', 'summary')->whereKey($summaryId)->firstOrFail();
        $document = app(RecordScope::class)->documents($request->user())->whereKey($job->document_id)->first();
        abort_if($document === null, 404);
        $this->authorize('view', $document);

        return response()->json([
            'id' => $job->id,
            'documentoId' => $job->document_id,
            'status' => $job->status,
            'text' => $job->result_text,
        ]);
    }

    public function ask(AskAssistantRequest $request, string $conversationId, AuditLogger $audit, AssistantQueryPipeline $pipeline): JsonResponse
    {
        $conversation = $this->findConversation($request, $conversationId);
        $data = $request->validated();

        if (! $conversation->case_id && ! empty($data['caseId'])) {
            $conversation->update(['case_id' => $data['caseId']]);
        }

        $question = AssistantMessage::query()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $data['question'],
            'status' => 'completed',
        ]);
        $answer = AssistantMessage::query()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => '',
            'status' => 'processing',
        ]);
        $audit->record($request, $request->user(), 'assistant.query', 'conversation', $conversation->id, ['questionMessageId' => $question->id]);

        try {
            // 1–10. Flujo RAG completo: tenant, carpeta, embedding, filtros, LLM y fuentes.
            $result = $pipeline->run(
                $request->user(),
                $data['question'],
                $data['caseId'] ?? $conversation->case_id,
                $data['documentIds'] ?? null,
                $data['answerMode'] ?? 'answer',
                $this->recentHistory($conversation, [$question->id, $answer->id]),
            );
        } catch (ValidationException $exception) {
            $answer->update(['status' => 'failed', 'error_code' => 'validation_failed']);
            throw $exception;
        } catch (EmbeddingProviderNotConfigured) {
            $answer->update(['status' => 'failed', 'error_code' => 'embedding_provider_unavailable']);

            return response()->json([
                'code' => 'embedding_provider_unavailable',
                'message' => 'The embedding provider is not configured or enabled.',
                'data' => (new AssistantMessageResource($answer->load('citations.document')))->resolve(),
            ], 503);
        } catch (EmbeddingProviderFailed) {
            $answer->update(['status' => 'failed', 'error_code' => 'embedding_provider_failed']);

            return response()->json([
                'code' => 'embedding_provider_failed',
                'message' => 'The configured embedding provider could not complete the request.',
                'data' => (new AssistantMessageResource($answer->load('citations.document')))->resolve(),
            ], 503);
        } catch (ProviderNotConfigured) {
            $answer->update(['status' => 'failed', 'error_code' => 'llm_provider_unavailable']);

            return response()->json([
                'code' => 'llm_provider_unavailable',
                'message' => 'The LLM provider is not configured or enabled.',
                'data' => (new AssistantMessageResource($answer->load('citations.document')))->resolve(),
            ], 503);
        } catch (LlmProviderFailed) {
            $answer->update(['status' => 'failed', 'error_code' => 'llm_provider_failed']);

            return response()->json([
                'code' => 'llm_provider_failed',
                'message' => 'The configured LLM provider could not complete the request.',
                'data' => (new AssistantMessageResource($answer->load('citations.document')))->resolve(),
            ], 503);
        }

        // 10. Persistir respuesta y fuentes documentales.
        $answer->update(['content' => $result['content'], 'status' => 'completed']);
        $this->storeCitations($request->user(), $conversation, $answer, $result['citations']);
        $conversation->touch();

        return response()->json((new AssistantMessageResource($answer->load('citations.document')))->resolve());
    }

    public function stream(AskAssistantRequest $request, string $conversationId, AuditLogger $audit, AssistantQueryPipeline $pipeline): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $conversation = $this->findConversation($request, $conversationId);
        $data = $request->validated();
        if (! $conversation->case_id && ! empty($data['caseId'])) {
            $conversation->update(['case_id' => $data['caseId']]);
        }
        $question = AssistantMessage::query()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $data['question'],
            'status' => 'completed',
        ]);
        $answer = AssistantMessage::query()->create([
            'organization_id' => $conversation->organization_id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => '',
            'status' => 'processing',
        ]);
        $audit->record($request, $request->user(), 'assistant.query', 'conversation', $conversation->id, ['questionMessageId' => $question->id, 'stream' => true]);
        $history = $this->recentHistory($conversation, [$question->id, $answer->id]);
        $user = $request->user();

        return response()->stream(function () use ($pipeline, $user, $data, $conversation, $answer, $history): void {
            app(TenantContext::class)->runAs((string) $user->organization_id, function () use ($pipeline, $user, $data, $conversation, $answer, $history): void {
            $buffer = '';
            $emit = function (string $event, array $payload): void {
                echo 'event: '.$event."\n";
                echo 'data: '.json_encode($payload, JSON_UNESCAPED_UNICODE)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };
            try {
                $tokens = $pipeline->stream(
                    $user,
                    $data['question'],
                    $data['caseId'] ?? $conversation->case_id,
                    $data['documentIds'] ?? null,
                    $data['answerMode'] ?? 'answer',
                    $history,
                );
                foreach ($tokens as $token) {
                    if (! is_string($token) || $token === '') {
                        continue;
                    }
                    $buffer .= $token;
                    $emit('token', ['text' => $token]);
                }
                $result = $tokens->getReturn();
                $citations = is_array($result) ? ($result['citations'] ?? []) : [];
                $answer->update(['content' => $buffer, 'status' => 'completed']);
                $this->storeCitations($user, $conversation, $answer, is_array($citations) ? $citations : []);
                $conversation->touch();
                $emit('done', [
                    'message' => (new AssistantMessageResource($answer->load('citations.document')))->resolve(),
                ]);
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();
                $this->failStream($answer, $buffer, is_string($message) ? $message : 'La consulta no es válida.', 'validation_failed', $emit);
            } catch (EmbeddingProviderNotConfigured|ProviderNotConfigured) {
                $this->failStream($answer, $buffer, 'El servicio de inteligencia artificial no está configurado.', 'provider_unavailable', $emit);
            } catch (EmbeddingProviderFailed|LlmProviderFailed) {
                $this->failStream($answer, $buffer, 'El modelo no pudo completar la respuesta.', 'provider_failed', $emit);
            } catch (\Throwable) {
                $this->failStream($answer, $buffer, 'No se pudo completar la consulta.', 'stream_failed', $emit);
            }
            });
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function destroy(Request $request, string $conversationId, AuditLogger $audit): \Symfony\Component\HttpFoundation\Response
    {
        $conversation = $this->findConversation($request, $conversationId);
        $messageIds = AssistantMessage::query()
            ->where('organization_id', $conversation->organization_id)
            ->where('conversation_id', $conversation->id)
            ->pluck('id');
        if ($messageIds->isNotEmpty()) {
            Citation::query()
                ->where('organization_id', $conversation->organization_id)
                ->whereIn('assistant_message_id', $messageIds)
                ->delete();
            AssistantMessage::query()
                ->where('organization_id', $conversation->organization_id)
                ->where('conversation_id', $conversation->id)
                ->delete();
        }
        $audit->record($request, $request->user(), 'assistant.conversation_deleted', 'conversation', $conversation->id);
        $conversation->delete();

        return response()->noContent();
    }

    public function showMessage(Request $request, string $messageId): AssistantMessageResource
    {
        $message = AssistantMessage::query()->whereHas('conversation', fn ($query) => $query
            ->where('organization_id', $request->user()->organization_id)
            ->where('user_id', $request->user()->id))
            ->with('citations.document')->whereKey($messageId)->firstOrFail();

        return new AssistantMessageResource($message);
    }

    /** @param  list<array<string, mixed>>  $citations */
    private function storeCitations(User $user, Conversation $conversation, AssistantMessage $answer, array $citations): void
    {
        $visibleDocuments = app(RecordScope::class)->documents($user)->pluck('id')->all();
        foreach ($citations as $index => $citation) {
            if (! is_array($citation) || ! in_array($citation['documentId'] ?? '', $visibleDocuments, true)) {
                continue;
            }
            Citation::query()->create([
                'organization_id' => $conversation->organization_id,
                'assistant_message_id' => $answer->id,
                'reference_number' => $citation['reference'] ?? $index + 1,
                'document_id' => $citation['documentId'],
                'document_version_id' => $citation['versionId'] ?? null,
                'page' => $citation['page'] ?? null,
                'excerpt' => (string) ($citation['excerpt'] ?? ''),
                'relevance' => $citation['relevance'] ?? null,
            ]);
        }
    }

    /** @param  list<string>  $exceptIds */
    private function recentHistory(Conversation $conversation, array $exceptIds): array
    {
        return AssistantMessage::query()
            ->where('organization_id', $conversation->organization_id)
            ->where('conversation_id', $conversation->id)
            ->where('status', 'completed')
            ->whereIn('role', ['user', 'assistant'])
            ->when($exceptIds !== [], fn ($query) => $query->whereNotIn('id', $exceptIds))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->sortBy(fn (AssistantMessage $message): string => ($message->created_at?->format('U.u') ?? '').'|'.$message->id)
            ->values()
            ->map(fn (AssistantMessage $message): array => [
                'role' => $message->role,
                'content' => mb_substr(trim((string) $message->content), 0, 1500),
            ])
            ->filter(fn (array $turn): bool => $turn['content'] !== '')
            ->values()
            ->all();
    }

    private function failStream(AssistantMessage $answer, string $buffer, string $message, string $code, \Closure $emit): void
    {
        $answer->update([
            'content' => $buffer !== '' ? $buffer : $message,
            'status' => 'failed',
            'error_code' => $code,
        ]);
        $emit('error', ['message' => $message]);
    }

    private function findConversation(Request $request, string $conversationId): Conversation
    {
        return Conversation::query()->where('organization_id', $request->user()->organization_id)
            ->where('user_id', $request->user()->id)->whereKey($conversationId)->firstOrFail();
    }
}
