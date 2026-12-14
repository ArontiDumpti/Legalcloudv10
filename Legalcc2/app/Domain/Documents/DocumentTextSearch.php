<?php

namespace App\Domain\Documents;

use App\Http\Resources\Api\V1\DocumentResource;
use App\Models\Document;

/**
 * Traditional search: names, DNI, file numbers, dates and exact words.
 * It does not expand synonyms. That channel belongs to the semantic search.
 */
class DocumentTextSearch
{
    public function __construct(private readonly TenantPassageIndex $passages) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function search(string $term, string $organizationId, array $filters, int $page, int $perPage): array
    {
        $parsed = SearchQuery::parse($term);
        $hits = [];

        foreach ($this->passages->collect($organizationId, $filters) as $passage) {
            $scored = $this->score($parsed, $passage['text']);
            if ($scored === null) {
                continue;
            }

            $document = $passage['document'];
            $current = $hits[$document->id]['signals']['score'] ?? -1;
            if ($scored['score'] < $current) {
                continue;
            }
            if ($scored['score'] === $current && $passage['kind'] !== 'chunk') {
                continue;
            }

            $hits[$document->id] = $this->hit($document, $scored['excerpt'], $scored['score'], $passage['page'], $scored['signals']);
        }

        $results = collect(array_values($hits))->sortByDesc('score')->values();
        $total = $results->count();

        return [
            'data' => $results->slice(($page - 1) * $perPage, $perPage)->values()->all(),
            'meta' => [
                'currentPage' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'lastPage' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @return array{score: float, excerpt: string, signals: array<string, mixed>}|null
     */
    private function score(SearchQuery $query, string $text): ?array
    {
        $folded = SearchQuery::fold($text);
        if ($folded === '') {
            return null;
        }

        $identifierHits = 0;
        $needles = [];
        $firstOffset = null;
        foreach ($query->identifiers as $identifier) {
            $offset = $this->locate($folded, $identifier);
            if ($offset === false) {
                continue;
            }
            $identifierHits++;
            $needles[$identifier] = $identifier;
            $firstOffset = $firstOffset === null ? $offset : min($firstOffset, $offset);
        }

        $phraseOffset = mb_strlen($query->folded) >= 2 ? $this->locate($folded, $query->folded) : false;
        $phrase = $phraseOffset !== false;
        if ($phraseOffset !== false) {
            $firstOffset = $firstOffset === null ? $phraseOffset : min($firstOffset, $phraseOffset);
        }

        $covered = 0;
        foreach ($query->terms as $term) {
            $offset = $this->locate($folded, $term);
            if ($offset === false) {
                continue;
            }
            $covered++;
            $needles[$term] = $term;
            $firstOffset = $firstOffset === null ? $offset : min($firstOffset, $offset);
        }

        $termCount = count($query->terms);
        $coverage = $termCount === 0 ? 0.0 : $covered / $termCount;
        $completeTerms = $termCount > 0 && $covered === $termCount;
        $usefulPhrase = $phrase && $termCount > 0;
        if ($identifierHits === 0 && ! $usefulPhrase && ! $completeTerms) {
            return null;
        }

        $raw = ($identifierHits * 4) + ($phrase ? 5 : 0) + ($coverage * 2) + ($completeTerms ? 1.5 : 0);
        $score = round(min(1, $raw / 8), 4);

        return [
            'score' => $score,
            'excerpt' => $this->excerpt($text, $firstOffset ?? 0),
            'signals' => [
                'score' => $score,
                'identifier' => $identifierHits > 0,
                'phrase' => $phrase,
                'coverage' => $coverage,
                'highlights' => array_values($needles),
            ],
        ];
    }

    private function locate(string $folded, string $needle): int|false
    {
        if ($needle === '') {
            return false;
        }

        $offset = 0;
        $needleLength = mb_strlen($needle);
        while (($found = mb_strpos($folded, $needle, $offset)) !== false) {
            $before = $found === 0 ? '' : mb_substr($folded, $found - 1, 1);
            $after = mb_substr($folded, $found + $needleLength, 1);
            $leftOpen = $before === '' || preg_match('/[\p{L}\p{N}]/u', $before) !== 1;
            $rightOpen = $after === '' || preg_match('/[\p{L}\p{N}]/u', $after) !== 1;
            if ($leftOpen && $rightOpen) {
                return $found;
            }
            $offset = $found + 1;
        }

        return false;
    }

    private function excerpt(string $text, int $offset): string
    {
        $text = trim($text);
        if (mb_strlen($text) <= 280) {
            return $text;
        }

        return trim(mb_substr($text, max(0, $offset - 80), 240));
    }

    /**
     * @param  array<string, mixed>  $signals
     * @return array<string, mixed>
     */
    private function hit(Document $document, string $excerpt, float $score, ?int $page, array $signals): array
    {
        return [
            'document' => (new DocumentResource($document))->resolve(),
            'score' => $score,
            'excerpt' => $excerpt,
            'page' => $page,
            'match' => 'exact',
            'signals' => $signals,
        ];
    }
}
