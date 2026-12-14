<?php

namespace App\Domain\Documents;

/**
 * Promotes hits that agree across channels and hits that contain an exact identifier.
 */
class SearchReranker
{
    /**
     * @param  list<array<string, mixed>>  $fused
     * @param  list<array<string, mixed>>  $lexical
     * @param  list<array<string, mixed>>  $semantic
     * @return list<array<string, mixed>>
     */
    public function rerank(array $fused, array $lexical, array $semantic): array
    {
        $lexicalById = $this->index($lexical);
        $semanticById = $this->index($semantic);

        foreach ($fused as &$hit) {
            $id = (string) ($hit['document']['id'] ?? '');
            $lexicalHit = $lexicalById[$id] ?? null;
            $semanticHit = $semanticById[$id] ?? null;
            $signals = is_array($lexicalHit['signals'] ?? null) ? $lexicalHit['signals'] : [];
            $boost = 0.0;
            if ($lexicalHit !== null && $semanticHit !== null) {
                $boost += 0.25;
            }
            if (($signals['identifier'] ?? false) === true) {
                $boost += 0.45;
            }
            if (($signals['phrase'] ?? false) === true) {
                $boost += 0.2;
            }

            $hit['score'] = round(min(1, ((float) $hit['score'] * 0.55) + $boost), 4);
            $hit['match'] = $lexicalHit !== null && $semanticHit !== null
                ? 'hybrid'
                : ($lexicalHit !== null ? 'exact' : 'semantic');

            if ($lexicalHit !== null && (($signals['identifier'] ?? false) === true || ($signals['phrase'] ?? false) === true)) {
                $hit['excerpt'] = $lexicalHit['excerpt'];
                $hit['page'] = $lexicalHit['page'];
            } elseif ($semanticHit !== null && trim((string) ($hit['excerpt'] ?? '')) === '') {
                $hit['excerpt'] = $semanticHit['excerpt'];
                $hit['page'] = $semanticHit['page'];
            }

            $needles = array_merge(
                is_array($lexicalHit['signals']['highlights'] ?? null) ? $lexicalHit['signals']['highlights'] : [],
                is_array($semanticHit['signals']['highlights'] ?? null) ? $semanticHit['signals']['highlights'] : [],
            );
            $hit['highlights'] = SearchHighlight::surfaces((string) ($hit['excerpt'] ?? ''), $needles);
            unset($hit['signals']);
        }
        unset($hit);

        usort($fused, fn (array $left, array $right): int => $right['score'] <=> $left['score']);

        return $fused;
    }

    /**
     * @param  list<array<string, mixed>>  $hits
     * @return array<string, array<string, mixed>>
     */
    private function index(array $hits): array
    {
        $indexed = [];
        foreach ($hits as $hit) {
            $id = (string) ($hit['document']['id'] ?? '');
            if ($id !== '') {
                $indexed[$id] = $hit;
            }
        }

        return $indexed;
    }
}
