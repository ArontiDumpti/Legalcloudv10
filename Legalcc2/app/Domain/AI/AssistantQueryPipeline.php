<?php

namespace App\Domain\AI;

use App\Domain\Access\RecordScope;
use App\Domain\Tenancy\TenantContext;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Orquesta el flujo RAG del asistente:
 * 1) pregunta, 2) tenant/permisos, 3) expediente,
 * 4-6) embedding y recuperación, 7) filtros autorizados,
 * 8-9) LLM fundamentado, 10) respuesta con fuentes.
 */
class AssistantQueryPipeline
{
    public function __construct(
        private readonly RecordScope $scope,
        private readonly RagAnswerService $rag,
    ) {}

    /**
     * @param  list<string>|null  $documentIds
     * @param  list<array{role: string, content: string}>  $history
     * @return array{content: string, citations: list<array<string, mixed>>, caseId: string, allowExternalLegal: bool}
     */
    public function run(
        User $user,
        string $question,
        ?string $caseId,
        ?array $documentIds = null,
        string $mode = 'answer',
        array $history = [],
    ): array {
        [$question, $case, $filters, $allowExternalLegal] = $this->prepare($user, $question, $caseId, $documentIds);
        if ($filters === null) {
            return [
                'content' => 'No hay documentos autorizados de ese expediente para responder la pregunta.',
                'citations' => [],
                'caseId' => $case->id,
                'allowExternalLegal' => false,
            ];
        }

        $result = $this->rag->answer(
            $question,
            app(TenantContext::class)->assertOrganization($user->organization_id),
            $filters,
            $mode,
            $allowExternalLegal,
            $history,
        );

        return [
            'content' => $result['content'],
            'citations' => $result['citations'],
            'caseId' => $case->id,
            'allowExternalLegal' => $allowExternalLegal,
        ];
    }

    /**
     * @param  list<string>|null  $documentIds
     * @param  list<array{role: string, content: string}>  $history
     * @return \Generator<string, mixed, mixed, array{citations: list<array<string, mixed>>, caseId: string}>
     */
    public function stream(
        User $user,
        string $question,
        ?string $caseId,
        ?array $documentIds = null,
        string $mode = 'answer',
        array $history = [],
    ): \Generator {
        [$question, $case, $filters, $allowExternalLegal] = $this->prepare($user, $question, $caseId, $documentIds);
        if ($filters === null) {
            yield 'No hay documentos autorizados de ese expediente para responder la pregunta.';

            return ['citations' => [], 'caseId' => $case->id];
        }

        $tokens = $this->rag->stream(
            $question,
            app(TenantContext::class)->assertOrganization($user->organization_id),
            $filters,
            $mode,
            $allowExternalLegal,
            $history,
        );
        yield from $tokens;
        $citations = $tokens->getReturn();

        return [
            'citations' => is_array($citations) ? $citations : [],
            'caseId' => $case->id,
        ];
    }

    /**
     * @param  list<string>|null  $documentIds
     * @return array{0: string, 1: LegalCase, 2: array<string, mixed>|null, 3: bool}
     */
    private function prepare(User $user, string $question, ?string $caseId, ?array $documentIds): array
    {
        $question = trim($question);
        if ($user->status !== 'active' || ! is_string($user->organization_id) || $user->organization_id === '') {
            throw ValidationException::withMessages([
                'question' => 'Tu cuenta no tiene un espacio de trabajo activo para consultar.',
            ]);
        }
        if (! $user->allows('assistant.use')) {
            throw ValidationException::withMessages([
                'question' => 'No tienes permiso para usar el asistente.',
            ]);
        }
        if (! is_string($caseId) || $caseId === '') {
            throw ValidationException::withMessages([
                'caseId' => 'Selecciona un expediente antes de consultar.',
            ]);
        }

        $case = $this->scope->cases($user)->whereKey($caseId)->first();
        if (! $case instanceof LegalCase) {
            throw ValidationException::withMessages([
                'caseId' => 'El expediente no existe o no pertenece a tu organización.',
            ]);
        }

        $filters = $this->scope->narrow($user, array_filter([
            'caseId' => $case->id,
            'documentIds' => $documentIds,
        ], fn (mixed $value): bool => $value !== null));

        return [$question, $case, $filters, $this->requestsExternalLegalKnowledge($question)];
    }

    private function requestsExternalLegalKnowledge(string $question): bool
    {
        return (bool) preg_match(
            '/conocimiento\s+jur[ií]dico|doctrina|fuera\s+del\s+expediente|contexto\s+legal\s+general|en\s+t[eé]rminos\s+generales|complementa(?:r)?\s+con\s+(?:la\s+)?(?:norma|ley|doctrina)|informaci[oó]n\s+externa/iu',
            $question,
        );
    }
}
