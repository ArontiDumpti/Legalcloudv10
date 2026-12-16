<?php

namespace App\Domain\AI;

use App\Domain\AI\Contracts\LlmProvider;
use App\Domain\Documents\ReciprocalRankFusion;
use App\Domain\Tenancy\TenantContext;
use App\Models\Document;
use App\Models\DocumentChunk;
use Illuminate\Database\Eloquent\Builder;

class RagAnswerService
{
    public function __construct(
        private readonly LlmProvider $llm,
        private readonly VectorIndexService $vectors,
    ) {}

    /**
     * @param  array{caseId?: string, documentIds?: list<string>}  $filters
     * @param  list<array{role: string, content: string}>  $history
     * @return array{content: string, citations: list<array<string, mixed>>}
     */
    public function answer(
        string $question,
        string $organizationId,
        array $filters = [],
        string $mode = 'answer',
        bool $allowExternalLegal = false,
        array $history = [],
    ): array {
        $built = $this->context($question, $organizationId, $filters);
        if ($built['sources'] === []) {
            return ['content' => $built['empty'], 'citations' => []];
        }

        return [
            'content' => $this->llm->answer($question, $built['sources'], $mode, $allowExternalLegal, $this->safeHistory($history)),
            'citations' => array_map(fn (array $source) => $source['citation'], $built['sources']),
        ];
    }

    /**
     * @param  array{caseId?: string, documentIds?: list<string>}  $filters
     * @param  list<array{role: string, content: string}>  $history
     * @return \Generator<string, mixed, mixed, list<array<string, mixed>>>
     */
    public function stream(
        string $question,
        string $organizationId,
        array $filters = [],
        string $mode = 'answer',
        bool $allowExternalLegal = false,
        array $history = [],
    ): \Generator {
        $built = $this->context($question, $organizationId, $filters);
        if ($built['sources'] === []) {
            yield $built['empty'];

            return [];
        }

        $history = $this->safeHistory($history);
        if (method_exists($this->llm, 'stream')) {
            yield from $this->llm->stream($question, $built['sources'], $mode, $allowExternalLegal, $history);
        } else {
            yield $this->llm->answer($question, $built['sources'], $mode, $allowExternalLegal, $history);
        }

        return array_map(fn (array $source) => $source['citation'], $built['sources']);
    }

    /**
     * @param  array{caseId?: string, documentIds?: list<string>}  $filters
     * @return array{sources: list<array{content: string, citation: array<string, mixed>}>, empty: string}
     */
    private function context(string $question, string $organizationId, array $filters): array
    {
        $organizationId = app(TenantContext::class)->assertOrganization($organizationId);
        $retrieved = $this->retrieve($question, $organizationId, $filters);
        $sources = $this->onlyAuthorized($retrieved, $organizationId, $filters);

        return [
            'sources' => $sources,
            'empty' => ! empty($filters['documentIds'])
                ? 'Este documento todavía no tiene texto extraído. Extrae el texto antes de consultar al asistente.'
                : 'No encontré fragmentos indexados y autorizados que permitan responder esta pregunta.',
        ];
    }

    /**
     * @param  list<array{role?: string, content?: string}>  $history
     * @return list<array{role: string, content: string}>
     */
    private function safeHistory(array $history): array
    {
        $turns = [];
        foreach ($history as $turn) {
            if (! is_array($turn) || ! in_array($turn['role'] ?? '', ['user', 'assistant'], true)) {
                continue;
            }
            $content = trim((string) ($turn['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            $turns[] = ['role' => $turn['role'], 'content' => mb_substr($content, 0, 1500)];
            if (count($turns) >= 8) {
                break;
            }
        }

        return $turns;
    }

    /**
     * @param  array{caseId?: string, documentIds?: list<string>}  $filters
     * @return list<array{content: string, citation: array<string, mixed>}>
     */
    private function retrieve(string $question, string $organizationId, array $filters): array
    {
        $lexical = $this->lexicalPassages($question, $organizationId, $filters);
        $extracted = ! empty($filters['documentIds'])
            ? $this->extractedTextPassages($question, $organizationId, $filters)
            : [];

        if (! config('legalcloud.vector.enabled')) {
            return $this->finalize($extracted !== [] ? $extracted : $lexical);
        }

        // 4–5. Embedding + búsqueda vectorial con los mismos filtros de tenant/carpeta/documento.
        $semantic = $this->semanticPassages($question, $organizationId, $filters);
        $ranked = array_values(array_filter([$semantic, $lexical, $extracted], fn (array $list): bool => $list !== []));

        if ($ranked === []) {
            return [];
        }
        if (count($ranked) === 1) {
            return $this->finalize($ranked[0]);
        }

        return $this->finalize(ReciprocalRankFusion::fuse(
            $ranked,
            fn (array $hit): string => implode('|', [
                (string) ($hit['citation']['documentId'] ?? ''),
                (string) ($hit['citation']['page'] ?? ''),
                md5((string) ($hit['citation']['excerpt'] ?? '')),
            ]),
        ));
    }

    /** @return list<array<string, mixed>> */
    private function semanticPassages(string $question, string $organizationId, array $filters): array
    {
        $results = $this->vectors->search($question, $organizationId, $filters, 1, 20, false);

        return array_values(array_filter(array_map(function (array $hit): ?array {
            $document = $hit['document'];
            $version = $document['currentVersion'] ?? null;
            if ($version instanceof \Illuminate\Http\Resources\Json\JsonResource) {
                $version = $version->resolve();
            }
            if (! is_array($version) || ! isset($version['id'], $document['id'])) {
                return null;
            }

            $excerpt = (string) $hit['excerpt'];

            return [
                'content' => mb_substr($excerpt, 0, 2400),
                'score' => (float) $hit['score'],
                'citation' => [
                    'documentId' => $document['id'],
                    'versionId' => $version['id'],
                    'title' => $document['title'],
                    'page' => $hit['page'],
                    'excerpt' => mb_substr($excerpt, 0, 800),
                    'relevance' => (float) $hit['score'],
                ],
            ];
        }, $results['data'])));
    }

    /** @return list<array<string, mixed>> */
    private function extractedTextPassages(string $question, string $organizationId, array $filters): array
    {
        $documents = Document::query()
            ->with('currentVersion')
            ->where('organization_id', $organizationId)
            ->whereIn('id', $filters['documentIds'])
            ->when($filters['caseId'] ?? null, fn (Builder $query, string $caseId) => $query->where('case_id', $caseId))
            ->orderBy('id')
            ->get();

        $sources = [];
        foreach ($documents as $document) {
            $version = $document->currentVersion;
            $text = trim((string) $version?->extracted_text);
            if ($text === '') {
                continue;
            }

            $excerpt = $this->quoteExcerpt($text, $question);
            $sources[] = [
                'content' => mb_substr($text, 0, 100000),
                'score' => 1.0,
                'citation' => [
                    'documentId' => $document->id,
                    'versionId' => $version->id,
                    'title' => $document->title,
                    'page' => $this->pageForExcerpt($organizationId, $version->id, $excerpt),
                    'excerpt' => $excerpt,
                    'relevance' => 1.0,
                ],
            ];
        }

        return $sources;
    }

    private function quoteExcerpt(string $text, string $question, int $maxParagraphs = 4): string
    {
        $terms = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [])
            ->filter(fn (string $term) => mb_strlen($term) >= 4)
            ->unique()
            ->values();

        $hintTerms = collect([
            'imputad', 'agraviad', 'investigad', 'victima', 'ofendid', 'denunciad',
            'disposici', 'decisi', 'resuelve', 'primero', 'primera', 'segundo', 'segunda',
            'tercero', 'tercera', 'cuarto', 'cuarta', 'convicci', 'prueba', 'testigo',
            'declar', 'contradic', 'cronolog', 'apelaci', 'recurso', 'fundament',
            'diligenc', 'pendiente', 'articul', 'código', 'codigo', 'ley',
        ]);
        if ((bool) preg_match('/imputad|agraviad|investigad|v[ií]ctima/iu', $question)) {
            $terms = $terms->merge(['imputado', 'agraviado', 'investigado', 'víctima'])->unique()->values();
        }
        if ((bool) preg_match('/partes?|contrat|arrend|demand/iu', $question)) {
            $terms = $terms->merge(['parte', 'contratante', 'arrendador', 'arrendatario', 'demandante', 'demandado', 'cláusula'])->unique()->values();
        }
        if ((bool) preg_match('/decisi|disposici|resuelve/iu', $question)) {
            $terms = $terms->merge(['disposición', 'decisión', 'primera', 'segunda', 'tercera'])->unique()->values();
        }
        if ((bool) preg_match('/resumen|expediente|carpeta/iu', $question)) {
            $terms = $terms->merge(['hecho', 'parte', 'antecedente', 'cláusula', 'imputado', 'agraviado'])->unique()->values();
        }
        if ((bool) preg_match('/convicci[oó]n|pruebas?/iu', $question)) {
            $terms = $terms->merge(['elemento', 'convicción', 'prueba', 'indicio'])->unique()->values();
        }
        if ((bool) preg_match('/testigo|declar/iu', $question)) {
            $terms = $terms->merge(['testigo', 'declaración', 'manifestó'])->unique()->values();
        }
        if ((bool) preg_match('/contradic/iu', $question)) {
            $terms = $terms->merge(['contradicción', 'discrepancia', 'inconsistencia'])->unique()->values();
        }
        if ((bool) preg_match('/cronolog|hechos/iu', $question)) {
            $terms = $terms->merge(['fecha', 'hecho', 'día', 'ocurrió'])->unique()->values();
        }
        if ((bool) preg_match('/apelaci|recurso/iu', $question)) {
            $terms = $terms->merge(['apelación', 'recurso', 'agravio', 'argumento'])->unique()->values();
        }
        if ((bool) preg_match('/fundament|resoluci/iu', $question)) {
            $terms = $terms->merge(['fundamento', 'considerando', 'resolución'])->unique()->values();
        }
        if ((bool) preg_match('/diligenc|pendiente/iu', $question)) {
            $terms = $terms->merge(['diligencia', 'pendiente', 'actuación'])->unique()->values();
        }
        if ((bool) preg_match('/norma|art[ií]culo|c[oó]digo|ley\b/iu', $question)) {
            $terms = $terms->merge(['artículo', 'código', 'ley', 'decreto'])->unique()->values();
        }

        $paragraphs = preg_split('/(?:\r?\n\s*){2,}|\r?\n(?=(?:PRIMERA|SEGUNDA|TERCERA|CUARTA|QUINTA|PRIMERO|SEGUNDO|TERCERO|Imputad|Agraviad|Investigad|Decisi|Por tanto)\b)/iu', $text) ?: [];
        $paragraphs = array_values(array_filter(array_map(
            fn (string $paragraph): string => trim(preg_replace('/\s+/u', ' ', $paragraph) ?? $paragraph),
            $paragraphs,
        ), fn (string $paragraph): bool => mb_strlen($paragraph) >= 24));

        if ($paragraphs === []) {
            return mb_substr(preg_replace('/\s+/u', ' ', $text) ?? $text, 0, 320);
        }

        $scored = [];
        foreach ($paragraphs as $index => $paragraph) {
            $haystack = mb_strtolower($paragraph);
            $score = 0;
            foreach ($terms as $term) {
                if (mb_stripos($haystack, $term) !== false) {
                    $score += 2;
                }
            }
            foreach ($hintTerms as $hint) {
                if (mb_stripos($haystack, $hint) !== false) {
                    $score += 1;
                }
            }
            if ($score > 0) {
                $scored[] = ['index' => $index, 'score' => $score, 'text' => mb_substr($paragraph, 0, 220)];
            }
        }

        if ($scored === []) {
            return implode("\n\n", array_map(
                fn (string $paragraph): string => mb_substr($paragraph, 0, 220),
                array_slice($paragraphs, 0, $maxParagraphs),
            ));
        }

        usort($scored, fn (array $left, array $right): int => $right['score'] <=> $left['score'] ?: $left['index'] <=> $right['index']);
        $selected = array_slice($scored, 0, $maxParagraphs);
        usort($selected, fn (array $left, array $right): int => $left['index'] <=> $right['index']);

        return implode("\n\n", array_column($selected, 'text'));
    }

    /** @return list<array<string, mixed>> */
    private function lexicalPassages(string $question, string $organizationId, array $filters): array
    {
        $terms = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [])
            ->filter(fn (string $term) => mb_strlen($term) >= 3)
            ->unique()->take(10)->values();

        if ($terms->isEmpty()) {
            return [];
        }

        $chunks = DocumentChunk::query()
            ->with('version.document')
            ->where('organization_id', $organizationId)
            ->whereHas('version.document', function (Builder $documents) use ($organizationId, $filters): void {
                $documents->where('organization_id', $organizationId)
                    ->whereColumn('documents.current_version_id', 'document_versions.id')
                    ->when($filters['caseId'] ?? null, fn (Builder $query, string $caseId) => $query->where('case_id', $caseId))
                    ->when($filters['documentIds'] ?? null, fn (Builder $query, array $ids) => $query->whereIn('documents.id', $ids));
            })
            ->orderBy('id')->limit(5000)->get();

        return $chunks->map(function (DocumentChunk $chunk) use ($terms): ?array {
            $version = $chunk->version;
            $document = $version?->document;
            if (! $version || ! $document) {
                return null;
            }

            $content = $chunk->content;
            $matches = $terms->filter(fn (string $term) => mb_stripos($content, $term) !== false)->count();
            if ($matches === 0) {
                return null;
            }

            $score = $matches / max($terms->count(), 1);

            return [
                'content' => mb_substr($content, 0, 2400),
                'score' => $score,
                'citation' => [
                    'documentId' => $document->id,
                    'versionId' => $version->id,
                    'title' => $document->title,
                    'page' => $chunk->page,
                    'excerpt' => mb_substr($content, 0, 800),
                    'relevance' => $score,
                ],
            ];
        })->filter()->sortByDesc('score')->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @param  array{caseId?: string, documentIds?: list<string>}  $filters
     * @return list<array<string, mixed>>
     */
    private function onlyAuthorized(array $sources, string $organizationId, array $filters = []): array
    {
        $ids = collect($sources)->map(fn (array $source) => $source['citation']['documentId'] ?? null)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $allowed = Document::query()
            ->where('organization_id', $organizationId)
            ->whereIn('id', $ids)
            ->when($filters['caseId'] ?? null, fn (Builder $query, string $caseId) => $query->where('case_id', $caseId))
            ->when($filters['documentIds'] ?? null, fn (Builder $query, array $documentIds) => $query->whereIn('id', $documentIds))
            ->pluck('id')
            ->all();

        return array_values(array_filter(
            $sources,
            fn (array $source): bool => in_array($source['citation']['documentId'] ?? '', $allowed, true),
        ));
    }

    private function pageForExcerpt(string $organizationId, string $versionId, string $excerpt): ?int
    {
        $chunks = DocumentChunk::query()
            ->where('organization_id', $organizationId)
            ->where('document_version_id', $versionId)
            ->orderBy('chunk_index')
            ->get();
        $needle = mb_substr(trim($excerpt), 0, 120);
        foreach ($chunks as $chunk) {
            if ($needle !== '' && mb_stripos($chunk->content, $needle) !== false && $chunk->page) {
                return (int) $chunk->page;
            }
        }
        $pages = $chunks->pluck('page')->filter()->unique()->values();

        return $pages->count() === 1 ? (int) $pages->first() : null;
    }

    private function finalize(array $sources): array
    {
        $pagesByDocument = [];
        foreach ($sources as $source) {
            $documentId = (string) ($source['citation']['documentId'] ?? '');
            $page = $source['citation']['page'] ?? null;
            if ($documentId !== '' && $page) {
                $pagesByDocument[$documentId][(string) $page] = $page;
            }
        }

        return collect($sources)->sortByDesc('score')->take(5)->values()->map(function (array $source, int $index) use ($pagesByDocument): array {
            $documentId = (string) ($source['citation']['documentId'] ?? '');
            if (empty($source['citation']['page']) && isset($pagesByDocument[$documentId]) && count($pagesByDocument[$documentId]) === 1) {
                $source['citation']['page'] = array_values($pagesByDocument[$documentId])[0];
            }
            $source['citation']['reference'] = $index + 1;
            $source['citation']['relevance'] = round((float) ($source['score'] ?? $source['citation']['relevance'] ?? 0), 4);
            unset($source['score']);

            return $source;
        })->all();
    }
}
