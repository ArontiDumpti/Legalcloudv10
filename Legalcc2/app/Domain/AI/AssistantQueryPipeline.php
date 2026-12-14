<?php

namespace App\Domain\AI;

use App\Domain\Access\RecordScope;
use App\Domain\Tenancy\TenantContext;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Orquesta el flujo RAG del asistente:
 * 1) pregunta, 2) tenant/permisos, 3) carpeta fiscal,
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
     * @return array{content: string, citations: list<array<string, mixed>>, caseId: string, allowExternalLegal: bool}
     */
    public function run(
        User $user,
        string $question,
        ?string $caseId,
        ?array $documentIds = null,
        string $mode = 'answer',
    ): array {
        // 1. Pregunta recibida (validada aguas arriba).
        $question = trim($question);

        // 2. Tenant y permisos.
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

        // 3. Carpeta fiscal (expediente) sobre la que consulta.
        if (! is_string($caseId) || $caseId === '') {
            throw ValidationException::withMessages([
                'caseId' => 'Selecciona una carpeta fiscal antes de consultar.',
            ]);
        }

        $case = $this->scope->cases($user)->whereKey($caseId)->first();
        if (! $case instanceof LegalCase) {
            throw ValidationException::withMessages([
                'caseId' => 'La carpeta fiscal no existe o no pertenece a tu organización.',
            ]);
        }

        $filters = $this->scope->narrow($user, array_filter([
            'caseId' => $case->id,
            'documentIds' => $documentIds,
        ], fn (mixed $value): bool => $value !== null));

        if ($filters === null) {
            return [
                'content' => 'No hay documentos autorizados de esa carpeta fiscal para responder la pregunta.',
                'citations' => [],
                'caseId' => $case->id,
                'allowExternalLegal' => false,
            ];
        }

        $allowExternalLegal = $this->requestsExternalLegalKnowledge($question);
        $organizationId = app(TenantContext::class)->assertOrganization($user->organization_id);

        // 4–9. Embedding, búsqueda semántica/híbrida, filtros y LLM.
        $result = $this->rag->answer(
            $question,
            $organizationId,
            $filters,
            $mode,
            $allowExternalLegal,
        );

        // 10. La respuesta ya incluye citations para mostrar fuentes.
        return [
            'content' => $result['content'],
            'citations' => $result['citations'],
            'caseId' => $case->id,
            'allowExternalLegal' => $allowExternalLegal,
        ];
    }

    private function requestsExternalLegalKnowledge(string $question): bool
    {
        return (bool) preg_match(
            '/conocimiento\s+jur[ií]dico|doctrina|fuera\s+del\s+expediente|contexto\s+legal\s+general|en\s+t[eé]rminos\s+generales|complementa(?:r)?\s+con\s+(?:la\s+)?(?:norma|ley|doctrina)|informaci[oó]n\s+externa/iu',
            $question,
        );
    }
}
