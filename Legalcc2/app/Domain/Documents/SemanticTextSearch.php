<?php

namespace App\Domain\Documents;

use App\Http\Resources\Api\V1\DocumentResource;
use App\Models\Document;

/**
 * Meaning search that does not require embeddings.
 * It matches stems and a small legal synonym list inside the caller's passages.
 */
class SemanticTextSearch
{
    public function __construct(private readonly TenantPassageIndex $passages) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function search(string $term, string $organizationId, array $filters, int $page, int $perPage): array
    {
        $parsed = SearchQuery::parse($term);
        if ($parsed->terms === []) {
            return $this->empty($page, $perPage);
        }

        $hits = [];
        foreach ($this->passages->collect($organizationId, $filters) as $passage) {
            $folded = SearchQuery::fold($passage['text']);
            preg_match_all('/[\p{L}\p{N}]{3,}/u', $folded, $words);
            $stems = [];
            foreach ($words[0] as $word) {
                $stems[SearchQuery::stem($word)] = true;
            }

            $covered = 0;
            $matchedStems = [];
            $firstOffset = null;
            foreach ($parsed->terms as $queryTerm) {
                $group = $this->groupStems($parsed, $queryTerm);
                $hitStem = null;
                foreach ($group as $stem) {
                    if (isset($stems[$stem])) {
                        $hitStem = $stem;
                        break;
                    }
                }
                if ($hitStem === null) {
                    continue;
                }
                $covered++;
                $matchedStems[$hitStem] = $hitStem;
                $offset = mb_strpos($folded, $hitStem);
                if ($offset !== false) {
                    $firstOffset = $firstOffset === null ? $offset : min($firstOffset, $offset);
                }
            }

            $coverage = $covered / count($parsed->terms);
            if ($covered < 1 || $coverage < 0.5) {
                continue;
            }

            $score = round(min(1, ($coverage * 0.75) + min(0.25, $covered * 0.05)), 4);
            $document = $passage['document'];
            $current = $hits[$document->id]['score'] ?? -1;
            if ($score < $current) {
                continue;
            }

            $text = trim($passage['text']);
            $excerpt = mb_strlen($text) <= 280 ? $text : trim(mb_substr($text, max(0, ($firstOffset ?? 0) - 80), 240));
            $needles = [];
            foreach ($words[0] as $word) {
                if (isset($matchedStems[SearchQuery::stem($word)])) {
                    $needles[$word] = $word;
                }
            }
            $hits[$document->id] = [
                'document' => (new DocumentResource($document))->resolve(),
                'score' => $score,
                'excerpt' => $excerpt,
                'page' => $passage['page'],
                'match' => 'semantic',
                'signals' => [
                    'score' => $score,
                    'coverage' => $coverage,
                    'highlights' => array_values($needles),
                ],
            ];
        }

        $results = collect(array_values($hits))->sortByDesc('score')->values();
        $total = $results->count();
        $pageItems = $results->slice(($page - 1) * $perPage, $perPage)->values()->all();

        return [
            'data' => $pageItems,
            'meta' => [
                'currentPage' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'lastPage' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function groupStems(SearchQuery $query, string $term): array
    {
        $stems = [];
        foreach ($query->groups[$term] ?? [$term] as $word) {
            $stems[SearchQuery::stem($word)] = SearchQuery::stem($word);
        }

        return array_values($stems);
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    private function empty(int $page, int $perPage): array
    {
        return [
            'data' => [],
            'meta' => [
                'currentPage' => $page,
                'perPage' => $perPage,
                'total' => 0,
                'lastPage' => 1,
            ],
        ];
    }
}
