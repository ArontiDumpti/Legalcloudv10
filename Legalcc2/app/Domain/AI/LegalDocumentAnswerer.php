<?php

namespace App\Domain\AI;

class LegalDocumentAnswerer
{
    public function answer(string $question, string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        return match (true) {
            $this->asksParties($question) => $this->parties($text),
            $this->asksDecision($question) => $this->decision($text),
            $this->asksSummary($question) => $this->summary($text),
            $this->asksEvidence($question) => $this->topicAnswer(
                'Elementos de convicción',
                $text,
                ['elemento', 'convicción', 'prueba', 'indicio', 'documento', 'informe', 'pericia', 'acta', 'evidencia'],
                'No se identificaron elementos de convicción en el texto extraído.',
            ),
            $this->asksWitness($question) => $this->topicAnswer(
                'Declaración del testigo',
                $text,
                ['testigo', 'declaró', 'declaracion', 'declaración', 'manifestó', 'refirió', 'dijo', 'testimonio'],
                'No se encontró la declaración de un testigo en el texto extraído.',
            ),
            $this->asksContradictions($question) => $this->topicAnswer(
                'Contradicciones entre declaraciones',
                $text,
                ['contradic', 'inconsist', 'discrepan', 'difiere', 'opuesto', 'incoheren', 'niega', 'afirma'],
                'No se identificaron contradicciones explícitas entre declaraciones en el texto extraído.',
            ),
            $this->asksChronology($question) => $this->chronology($text),
            $this->asksAppeal($question) => $this->topicAnswer(
                'Argumentos del recurso de apelación',
                $text,
                ['apelación', 'apelacion', 'recurso', 'agravio', 'argumento', 'impugn', 'solicita se revoque', 'fundamento del recurso'],
                'No se encontraron argumentos de apelación en el texto extraído.',
            ),
            $this->asksFoundations($question) => $this->topicAnswer(
                'Fundamentos de la resolución',
                $text,
                ['fundamento', 'considerando', 'motiva', 'razón', 'resolución', 'resolucion', 'juzgado', 'tribunal'],
                'No se identificaron fundamentos de la resolución en el texto extraído.',
            ),
            $this->asksDiligences($question) => $this->diligences($text),
            $this->asksNorms($question) => $this->norms($text),
            default => null,
        };
    }

    private function asksParties(string $question): bool
    {
        return (bool) preg_match('/imputad|agraviad|investigad|v[ií]ctima|ofendid|denunciad|partes/iu', $question);
    }

    private function asksDecision(string $question): bool
    {
        return (bool) preg_match('/decisi[oó]n\s+final|disposici[oó]n|se\s+resuelve|por\s+tanto|primera\s+disposici|segunda\s+disposici|tercera\s+disposici/iu', $question);
    }

    private function asksSummary(string $question): bool
    {
        return (bool) preg_match('/resumen|resume|sintetiz|carpeta\s+fiscal|qu[eé]\s+trata|sobre\s+qu[eé]\s+trata/iu', $question);
    }

    private function asksEvidence(string $question): bool
    {
        return (bool) preg_match('/elementos?\s+de\s+convicci[oó]n|pruebas?|indicios?|medios?\s+probatorios/iu', $question);
    }

    private function asksWitness(string $question): bool
    {
        return (bool) preg_match('/testigo|declaraci[oó]n|declar[oó]|testimonio/iu', $question);
    }

    private function asksContradictions(string $question): bool
    {
        return (bool) preg_match('/contradic|inconsist|discrepan/iu', $question);
    }

    private function asksChronology(string $question): bool
    {
        return (bool) preg_match('/cronolog[ií]a|secuencia\s+de\s+los\s+hechos|l[ií]nea\s+de\s+tiempo|orden\s+de\s+los\s+hechos|cu[aá]ndo\s+ocurri/iu', $question);
    }

    private function asksAppeal(string $question): bool
    {
        return (bool) preg_match('/apelaci[oó]n|recurso|agravios?\s+del\s+recurso|impugn/iu', $question);
    }

    private function asksFoundations(string $question): bool
    {
        return (bool) preg_match('/fundament|considerando|motivaci[oó]n|resoluci[oó]n\s+judicial/iu', $question);
    }

    private function asksDiligences(string $question): bool
    {
        return (bool) preg_match('/diligenc|actuaciones?\s+realiz|pendientes?|por\s+realizar/iu', $question);
    }

    private function asksNorms(string $question): bool
    {
        return (bool) preg_match('/normas?\s+jur[ií]dicas?|art[ií]culo|c[oó]digo|ley\b|legislaci[oó]n|base\s+legal/iu', $question);
    }

    private function parties(string $text): string
    {
        $investigados = $this->labeledAll($text, [
            'imputad[oa]s?',
            'investigad[oa]s?',
            'denunciad[oa]s?',
            'procesad[oa]s?',
        ]);
        $agraviados = $this->labeledAll($text, [
            'agraviad[oa]s?',
            'v[ií]ctimas?',
            'ofendid[oa]s?',
            'denunciantes?',
        ]);

        $generales = $this->labeledAll($text, [
            'contratantes?',
            'arrendador(?:es)?',
            'arrendatari[oa]s?',
            'demandantes?',
            'demandad[oa]s?',
        ]);

        $lines = ['Según el texto extraído del documento:'];
        if ($generales !== []) {
            $lines[] = 'Partes: '.implode('; ', $generales);
        }
        $lines[] = 'Investigado(s)/imputado(s): '.($investigados !== [] ? implode('; ', $investigados) : 'No se identificó al imputado en el texto extraído.');
        $lines[] = 'Agraviado(s): '.($agraviados !== [] ? implode('; ', $agraviados) : 'No se identificó al agraviado en el texto extraído.');

        return implode("\n", $lines);
    }

    /** @param list<string> $labels */
    private function labeled(string $text, array $labels): ?string
    {
        $all = $this->labeledAll($text, $labels);

        return $all[0] ?? null;
    }

    /**
     * @param  list<string>  $labels
     * @return list<string>
     */
    private function labeledAll(string $text, array $labels): array
    {
        $names = [];
        foreach ($labels as $label) {
            $pattern = '/(?i)\b(?:el\s+|la\s+|los\s+|las\s+)?'.$label.'\b(?:\s+[a-záéíóúñ]+)?\s*[:\-]\s*([^\n\r;]{3,180})/u';
            if (! preg_match_all($pattern, $text, $matches)) {
                continue;
            }
            foreach ($matches[1] as $raw) {
                $name = $this->cleanName($raw);
                if ($name !== null && ! in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }
        }

        return $names;
    }

    private function cleanName(string $value): ?string
    {
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = trim($value, " \t:-;,.()");
        $value = preg_replace('/\b(DNI|CUI|CE|identificado(?:a)?|de\s+nacionales)\b.*$/iu', '', $value) ?? $value;
        $value = trim($value, " \t:-;,.()");
        if (mb_strlen($value) < 3) {
            return null;
        }

        return mb_substr($value, 0, 120);
    }

    private function decision(string $text): string
    {
        $section = $this->decisionSection($text);
        $items = $this->dispositions($section);
        if ($items === []) {
            $items = $this->dispositions($text);
        }

        if ($items === []) {
            $excerpt = $this->excerpt($section !== '' ? $section : $text);

            return $excerpt === ''
                ? 'No se encontró una decisión final ni disposiciones en el texto extraído.'
                : "Decisión final:\n\n".$excerpt;
        }

        $lines = ['Decisión final:'];
        foreach ($items as $item) {
            $lines[] = '';
            $lines[] = $item['title'].': '.$item['body'];
        }

        return implode("\n", $lines);
    }

    private function decisionSection(string $text): string
    {
        if (preg_match('/(?is)((?:decisi[oó]n(?:\s+final)?|por\s+tanto|se\s+resuelve|resu[eé]lvese).+)$/u', $text, $match)) {
            return trim($match[1]);
        }

        return '';
    }

    /** @return list<array{title: string, body: string}> */
    private function dispositions(string $text): array
    {
        $parts = preg_split(
            '/(?=\b(?:PRIMERA|SEGUNDA|TERCERA|CUARTA|QUINTA)(?:\s+DISPOSICI[OÓ]N(?:\s+FINAL)?)?\s*[:.\-]|\b(?:PRIMERO|SEGUNDO|TERCERO|CUARTO|QUINTO)\s*[:.\-])/iu',
            $text,
        );
        if (! is_array($parts)) {
            return [];
        }

        $items = [];
        $ordinals = [
            'PRIMERA' => 'Primera disposición',
            'SEGUNDA' => 'Segunda disposición',
            'TERCERA' => 'Tercera disposición',
            'CUARTA' => 'Cuarta disposición',
            'QUINTA' => 'Quinta disposición',
            'PRIMERO' => 'Primero',
            'SEGUNDO' => 'Segundo',
            'TERCERO' => 'Tercero',
            'CUARTO' => 'Cuarto',
            'QUINTO' => 'Quinto',
        ];

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (! preg_match('/^(PRIMERA|SEGUNDA|TERCERA|CUARTA|QUINTA|PRIMERO|SEGUNDO|TERCERO|CUARTO|QUINTO)\b(?:\s+DISPOSICI[OÓ]N(?:\s+FINAL)?)?\s*[:.\-]\s*(.*)$/ius', $part, $match)) {
                continue;
            }
            $key = mb_strtoupper($match[1]);
            $body = $this->excerpt($match[2]);
            if ($body === '') {
                continue;
            }
            $items[] = [
                'title' => $ordinals[$key] ?? $key,
                'body' => $body,
            ];
            if (count($items) === 5) {
                break;
            }
        }

        return $items;
    }

    private function summary(string $text): string
    {
        $parts = [];
        $parties = $this->parties($text);
        if (! str_contains($parties, 'No se identificó al imputado') || ! str_contains($parties, 'No se identificó al agraviado')) {
            $parts[] = preg_replace('/^Según el texto extraído del documento:\n/u', '', $parties) ?? $parties;
        }

        $facts = $this->pickParagraphs($text, ['hecho', 'ocurr', 'denuncia', 'expediente', 'contrato', 'cláusula', 'parte'], 2);
        if ($facts !== []) {
            $parts[] = 'Hechos relevantes: '.implode(' ', $facts);
        }

        $decision = $this->decision($text);
        if (! str_starts_with($decision, 'No se encontró')) {
            $parts[] = $decision;
        }

        if ($parts === []) {
            $fallback = $this->pickParagraphs($text, [], 3);

            return $fallback === []
                ? 'No hay texto suficiente para resumir el expediente.'
                : "Resumen del expediente:\n\n".implode("\n\n", $fallback);
        }

        return "Resumen del expediente:\n\n".implode("\n\n", $parts);
    }

    /**
     * @param  list<string>  $keywords
     */
    private function topicAnswer(string $title, string $text, array $keywords, string $empty): string
    {
        $paragraphs = $this->pickParagraphs($text, $keywords, 4);
        if ($paragraphs === []) {
            return $empty;
        }

        return $title.":\n\n".implode("\n\n", $paragraphs);
    }

    private function chronology(string $text): string
    {
        $dated = [];
        if (preg_match_all('/([^.!\n]{0,80}\b(?:\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|\d{1,2}\s+de\s+[a-záéíóúñ]+\s+de\s+\d{4}|año\s+\d{4}|el\s+\d{1,2}\s+de\s+[a-záéíóúñ]+)[^.!\n]{0,160}[.!]?)/iu', $text, $matches)) {
            foreach ($matches[1] as $item) {
                $clean = $this->excerpt($item);
                if ($clean !== '' && ! in_array($clean, $dated, true)) {
                    $dated[] = $clean;
                }
                if (count($dated) === 4) {
                    break;
                }
            }
        }

        if ($dated === []) {
            return $this->topicAnswer(
                'Cronología de los hechos',
                $text,
                ['hecho', 'fecha', 'día', 'ocurrió', 'sucedió', 'posteriormente', 'luego', 'antes'],
                'No se pudo armar una cronología a partir del texto extraído.',
            );
        }

        return "Cronología de los hechos:\n\n".implode("\n\n", $dated);
    }

    private function diligences(string $text): string
    {
        $done = $this->pickParagraphs($text, ['diligencia', 'actuación', 'realizó', 'realizada', 'practicó', 'se llevó a cabo', 'inspección', 'pericia', 'declaración'], 3);
        $pending = $this->pickParagraphs($text, ['pendiente', 'por realizar', 'falta', 'programar', 'se ordena', 'dispóngase', 'ofíciese'], 2);

        if ($done === [] && $pending === []) {
            return 'No se identificaron diligencias realizadas ni pendientes en el texto extraído.';
        }

        $lines = ['Diligencias según el texto extraído:'];
        if ($done !== []) {
            $lines[] = '';
            $lines[] = 'Realizadas:';
            foreach ($done as $item) {
                $lines[] = '- '.$item;
            }
        }
        if ($pending !== []) {
            $lines[] = '';
            $lines[] = 'Pendientes u ordenadas:';
            foreach ($pending as $item) {
                $lines[] = '- '.$item;
            }
        }

        return implode("\n", $lines);
    }

    private function norms(string $text): string
    {
        $norms = [];
        $patterns = [
            '/\bArt[ií]culo\s+\d+[A-Za-z°º\-]*\b(?:\s+del?\s+[^\n,;.]{3,80})?/iu',
            '/\b(?:C[oó]digo|Ley|Decreto(?:\s+Legislativo)?|Resoluci[oó]n)\s+[^\n,;.]{3,90}/iu',
        ];
        foreach ($patterns as $pattern) {
            if (! preg_match_all($pattern, $text, $matches)) {
                continue;
            }
            foreach ($matches[0] as $raw) {
                $clean = $this->excerpt($raw);
                if ($clean !== '' && ! in_array($clean, $norms, true)) {
                    $norms[] = $clean;
                }
                if (count($norms) === 8) {
                    break 2;
                }
            }
        }

        if ($norms === []) {
            return 'No se mencionan normas jurídicas identificables en el texto extraído.';
        }

        return "Normas jurídicas mencionadas:\n\n- ".implode("\n- ", $norms);
    }

    /**
     * @param  list<string>  $keywords
     * @return list<string>
     */
    private function pickParagraphs(string $text, array $keywords, int $limit): array
    {
        $paragraphs = preg_split('/(?:\r?\n\s*){2,}|(?<=[\.\!\?])\s+(?=[A-ZÁÉÍÓÚÑ])/u', $text) ?: [];
        $paragraphs = array_values(array_filter(array_map(
            fn (string $paragraph): string => trim(preg_replace('/\s+/u', ' ', $paragraph) ?? $paragraph),
            $paragraphs,
        ), fn (string $paragraph): bool => mb_strlen($paragraph) >= 30));

        if ($paragraphs === []) {
            return [];
        }

        if ($keywords === []) {
            return array_map(fn (string $paragraph): string => $this->excerpt($paragraph), array_slice($paragraphs, 0, $limit));
        }

        $scored = [];
        foreach ($paragraphs as $index => $paragraph) {
            $haystack = mb_strtolower($paragraph);
            $score = 0;
            foreach ($keywords as $keyword) {
                if (mb_stripos($haystack, mb_strtolower($keyword)) !== false) {
                    $score += 2;
                }
            }
            if ($score === 0) {
                continue;
            }
            $scored[] = ['index' => $index, 'score' => $score, 'text' => $this->excerpt($paragraph)];
        }

        if ($scored === []) {
            return [];
        }

        usort($scored, fn (array $left, array $right): int => $right['score'] <=> $left['score'] ?: $left['index'] <=> $right['index']);
        $selected = array_slice($scored, 0, $limit);
        usort($selected, fn (array $left, array $right): int => $left['index'] <=> $right['index']);

        return array_values(array_unique(array_column($selected, 'text')));
    }

    private function excerpt(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);

        return mb_substr($text, 0, 280);
    }
}
