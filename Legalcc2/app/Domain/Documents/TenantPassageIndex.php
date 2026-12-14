<?php

namespace App\Domain\Documents;

use App\Domain\Tenancy\TenantContext;
use App\Models\Document;
use App\Models\DocumentChunk;
use Illuminate\Database\Eloquent\Builder;

/**
 * Loads the caller's current document text after the organization filter.
 * Search channels read this set. They do not query other tenants.
 */
class TenantPassageIndex
{
    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{document: Document, text: string, page: int|null, kind: string}>
     */
    public function collect(string $organizationId, array $filters): array
    {
        $organizationId = app(TenantContext::class)->assertOrganization($organizationId);

        $documents = $this->documents($organizationId, $filters)
            ->with(['currentVersion', 'legalCase'])
            ->orderBy('id')
            ->limit(500)
            ->get();

        $versionIds = $documents->pluck('current_version_id')->filter()->values()->all();
        $chunks = $versionIds === []
            ? collect()
            : DocumentChunk::query()
                ->where('organization_id', $organizationId)
                ->whereIn('document_version_id', $versionIds)
                ->orderBy('chunk_index')
                ->limit(5000)
                ->get()
                ->groupBy('document_version_id');

        $passages = [];
        foreach ($documents as $document) {
            if ($document->organization_id !== $organizationId) {
                continue;
            }

            $header = trim(implode("\n", array_filter([
                $document->title,
                $document->description,
                $document->legalCase?->reference,
                $document->legalCase?->title,
            ])));
            if ($header !== '') {
                $passages[] = ['document' => $document, 'text' => $header, 'page' => null, 'kind' => 'metadata'];
            }

            foreach ($chunks->get($document->current_version_id, []) as $chunk) {
                if ($chunk->organization_id !== $organizationId || trim($chunk->content) === '') {
                    continue;
                }
                $passages[] = [
                    'document' => $document,
                    'text' => $chunk->content,
                    'page' => $chunk->page === null ? null : (int) $chunk->page,
                    'kind' => 'chunk',
                ];
            }
        }

        return $passages;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Document>
     */
    private function documents(string $organizationId, array $filters): Builder
    {
        return Document::query()->where('organization_id', $organizationId)
            ->when($filters['caseId'] ?? null, fn (Builder $query, string $id) => $query->where('case_id', $id))
            ->when($filters['categoryId'] ?? null, fn (Builder $query, string $id) => $query->where('category_id', $id))
            ->when($filters['documentIds'] ?? null, fn (Builder $query, array $ids) => $query->whereIn('id', $ids))
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date));
    }
}
