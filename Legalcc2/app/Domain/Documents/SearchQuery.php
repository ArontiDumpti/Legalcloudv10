<?php

namespace App\Domain\Documents;

/**
 * Splits a legal query into exact identifiers and ordinary words.
 * Identifiers stay literal. Ordinary words can be expanded later for meaning.
 */
final class SearchQuery
{
    /** @var list<string> */
    private const STOPWORDS = [
        'al', 'con', 'como', 'de', 'del', 'el', 'en', 'es', 'esa', 'ese', 'eso', 'esta', 'este',
        'hay', 'la', 'las', 'lo', 'los', 'mas', 'muy', 'no', 'o', 'para', 'por', 'que', 'se',
        'ser', 'si', 'sobre', 'su', 'sus', 'un', 'una', 'unas', 'unos', 'y', 'ya',
    ];

    /** @var list<list<string>> */
    private const SYNONYMS = [
        ['plazo', 'termino', 'vencimiento'],
        ['contestar', 'contestacion', 'respuesta'],
        ['resolucion', 'fallo', 'proveido', 'decision'],
        ['notificacion', 'aviso', 'comunicacion'],
        ['contrato', 'convenio', 'acuerdo'],
        ['arrendamiento', 'alquiler', 'renta'],
        ['autoridad', 'funcionario'],
        ['desobediencia', 'incumplimiento'],
        ['violencia', 'agresion'],
        ['familiar', 'familia'],
        ['expediente', 'causa', 'carpeta'],
        ['demanda', 'pretension'],
        ['sentencia', 'fallo'],
        ['pago', 'abono', 'deuda'],
        ['documento', 'archivo', 'escrito'],
    ];

    /** @var list<string> */
    private const MONTHS = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
        7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];

    /**
     * @param  list<string>  $identifiers
     * @param  list<string>  $terms
     * @param  array<string, list<string>>  $groups
     */
    public function __construct(
        public readonly string $raw,
        public readonly string $folded,
        public readonly array $identifiers,
        public readonly array $terms,
        public readonly array $groups,
    ) {}

    public static function parse(string $raw): self
    {
        $folded = self::fold($raw);
        $identifiers = self::identifiers($raw, $folded);
        $terms = self::terms($folded, $identifiers);

        return new self($raw, $folded, $identifiers, $terms, self::groups($terms));
    }

    public static function fold(string $value): string
    {
        $value = self::foldChars(trim($value));

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }

    /**
     * Lowercase and strip accents without changing the string length,
     * so a match offset still points at the original characters.
     */
    public static function foldChars(string $value): string
    {
        return strtr(mb_strtolower($value), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
        ]);
    }

    public static function stem(string $foldedWord): string
    {
        $word = self::fold($foldedWord);
        if (mb_strlen($word) < 6) {
            return $word;
        }

        return mb_substr($word, 0, 5);
    }

    /**
     * @param  list<string>  $identifiers
     * @return list<string>
     */
    private static function terms(string $folded, array $identifiers): array
    {
        $withoutCodes = $folded;
        foreach ($identifiers as $identifier) {
            $withoutCodes = str_replace($identifier, ' ', $withoutCodes);
        }

        preg_match_all('/[\p{L}\p{N}]{3,}/u', $withoutCodes, $matches);
        $terms = [];
        foreach ($matches[0] as $token) {
            if (in_array($token, self::STOPWORDS, true) || preg_match('/^\d+$/', $token) === 1) {
                continue;
            }
            $terms[$token] = $token;
        }

        return array_values($terms);
    }

    /**
     * @return list<string>
     */
    private static function identifiers(string $raw, string $folded): array
    {
        $found = [];
        $patterns = [
            '/\b\d{8}\b/u',
            '/\b\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}\b/u',
            '/(?<![\p{L}\p{N}])(?:[a-z]{1,8}\.){1,4}\d[\w.\-]*/u',
            '/\b[a-z0-9]{2,}(?:[-.\/][a-z0-9]{2,})+\b/u',
            '/\b(?:resolucion|n[°ºo])\s*\d+[\w\-]*/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $folded, $matches) < 1) {
                continue;
            }
            foreach ($matches[0] as $token) {
                $token = trim($token);
                if ($token !== '') {
                    $found[$token] = $token;
                }
            }
        }

        foreach (self::datePhrases($folded) as $phrase) {
            $found[$phrase] = $phrase;
        }

        if (preg_match('/"([^"]{2,})"/u', $raw, $quoted) === 1) {
            $phrase = self::fold($quoted[1]);
            if ($phrase !== '') {
                $found[$phrase] = $phrase;
            }
        }

        return array_values($found);
    }

    /**
     * @return list<string>
     */
    private static function datePhrases(string $folded): array
    {
        if (preg_match_all('/\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})\b/u', $folded, $matches, PREG_SET_ORDER) < 1) {
            return [];
        }

        $phrases = [];
        foreach ($matches as $match) {
            $day = (int) $match[1];
            $month = (int) $match[2];
            $year = (int) $match[3];
            if ($year < 100) {
                $year += 2000;
            }
            if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
                continue;
            }
            $monthName = self::MONTHS[$month];
            $phrases[] = $day.' de '.$monthName.' de '.$year;
            $phrases[] = sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        return $phrases;
    }

    /**
     * @param  list<string>  $terms
     * @return array<string, list<string>>
     */
    private static function groups(array $terms): array
    {
        $groups = [];
        foreach ($terms as $term) {
            $words = [$term => $term];
            foreach (self::SYNONYMS as $group) {
                $foldedGroup = array_map(fn (string $word): string => self::fold($word), $group);
                $stems = array_map(fn (string $word): string => self::stem($word), $foldedGroup);
                if (! in_array($term, $foldedGroup, true) && ! in_array(self::stem($term), $stems, true)) {
                    continue;
                }
                foreach ($foldedGroup as $synonym) {
                    $words[$synonym] = $synonym;
                }
            }
            $groups[$term] = array_values($words);
        }

        return $groups;
    }
}
