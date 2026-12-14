<?php

namespace App\Domain\Documents;

use App\Domain\AI\ProviderNotConfigured;
use App\Domain\AI\VectorIndexService;
use App\Domain\Tenancy\TenantContext;
use Throwable;

class HybridSearch
{
    public function __construct(
        private readonly VectorIndexService $vectors,
        private readonly DocumentTextSearch $text,
        private readonly SemanticTextSearch $semanticText,
        private readonly SearchReranker $reranker,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function search(string $query, string $organizationId, array $filters, int $page, int $perPage): array
    {
        $organizationId = app(TenantContext::class)->assertOrganization($organizationId);

        $window = min(500, max(100, $page * $perPage));
        $lexical = $this->text->search($query, $organizationId, $filters, 1, $window);
        $semantic = $this->semantic($query, $organizationId, $filters, $window);
        $fused = ReciprocalRankFusion::fuse([$semantic['data'], $lexical['data']]);
        $ranked = $this->reranker->rerank($fused, $lexical['data'], $semantic['data']);
        $total = count($ranked);

        return [
            'data' => array_values(array_slice($ranked, ($page - 1) * $perPage, $perPage)),
            'meta' => [
                'currentPage' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'lastPage' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * Embeddings are optional. When the vector index is off or fails, meaning
     * still comes from the local synonym channel over the same authorized passages.
     *
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    private function semantic(string $query, string $organizationId, array $filters, int $window): array
    {
        if (config('legalcloud.vector.enabled')) {
            try {
                return $this->vectors->search($query, $organizationId, $filters, 1, $window);
            } catch (ProviderNotConfigured) {
                // The lexical channel still runs. Local meaning search fills this side.
            } catch (Throwable) {
                // A provider error must not hide exact matches already authorized.
            }
        }

        return $this->semanticText->search($query, $organizationId, $filters, 1, $window);
    }
}
