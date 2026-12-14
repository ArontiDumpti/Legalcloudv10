<?php

namespace App\Domain\Documents;

/**
 * Turns matched terms into the exact slices that appear in an excerpt.
 */
class SearchHighlight
{
    /**
     * @param  list<string>  $needles
     * @return list<string>
     */
    public static function surfaces(string $excerpt, array $needles): array
    {
        $folded = SearchQuery::foldChars($excerpt);
        $found = [];

        foreach ($needles as $needle) {
            $needle = SearchQuery::foldChars(trim((string) $needle));
            if (mb_strlen($needle) < 2) {
                continue;
            }

            $offset = 0;
            $length = mb_strlen($needle);
            while (($at = mb_strpos($folded, $needle, $offset)) !== false) {
                $before = $at === 0 ? '' : mb_substr($folded, $at - 1, 1);
                $after = mb_substr($folded, $at + $length, 1);
                $leftOpen = $before === '' || preg_match('/[\p{L}\p{N}]/u', $before) !== 1;
                $rightOpen = $after === '' || preg_match('/[\p{L}\p{N}]/u', $after) !== 1;
                if ($leftOpen && $rightOpen) {
                    $surface = mb_substr($excerpt, $at, $length);
                    if ($surface !== '') {
                        $found[$surface] = $surface;
                    }
                }
                $offset = $at + 1;
            }
        }

        return array_values($found);
    }
}
