<?php

namespace Tests\Unit;

use App\Domain\AI\LegalDocumentAnswerer;
use PHPUnit\Framework\TestCase;

class LegalDocumentAnswererTest extends TestCase
{
    private string $sample = <<<'TEXT'
        CARPETA FISCAL 123-2025
        Investigado: JUAN CARLOS PEREZ ROJAS
        Agraviado: MARIA ELENA QUISPE FLORES
        HECHOS: El 12 de marzo de 2024 se formuló denuncia por lesiones. El 20 de abril de 2024 se recibió la declaración del testigo principal.
        El testigo principal declaró que vio al investigado en el lugar de los hechos.
        La declaración de la agraviada afirma otra hora, lo que genera contradicción con el testigo.
        ELEMENTOS DE CONVICCIÓN: Acta de intervención policial, certificado médico legal e informe pericial.
        FUNDAMENTOS: Considerando que existen indicios suficientes, el juzgado motiva la formalización.
        RECURSO DE APELACIÓN: El defensa solicita se revoque la resolución por vulneración al debido proceso.
        DILIGENCIAS: Se realizó la inspección ocular. Queda pendiente la pericia psicológica.
        Se cita el Artículo 344 del Código Procesal Penal y la Ley 30364.
        DECISIÓN FINAL
        PRIMERA DISPOSICIÓN: Formalizar la investigación preparatoria contra el imputado.
        SEGUNDA DISPOSICIÓN: Notificar a las partes en el domicilio procesal.
        TERCERA DISPOSICIÓN: Archivar copias certificadas en el expediente.
        TEXT;

    public function test_it_identifies_imputado_and_agraviado(): void
    {
        $answer = (new LegalDocumentAnswerer())->answer(
            '¿Quiénes son los investigados y agraviados?',
            $this->sample,
        );

        $this->assertStringContainsString('JUAN CARLOS PEREZ ROJAS', $answer);
        $this->assertStringContainsString('MARIA ELENA QUISPE FLORES', $answer);
    }

    public function test_it_summarizes_numbered_dispositions(): void
    {
        $answer = (new LegalDocumentAnswerer())->answer(
            'Resume la decisión final en sus disposiciones.',
            $this->sample,
        );

        $this->assertStringContainsString('Primera disposición', $answer);
        $this->assertStringContainsString('Formalizar la investigación preparatoria', $answer);
        $this->assertStringContainsString('Segunda disposición', $answer);
        $this->assertStringContainsString('Tercera disposición', $answer);
    }

    public function test_it_answers_natural_language_folder_questions(): void
    {
        $answerer = new LegalDocumentAnswerer();

        $summary = $answerer->answer('¿Cuál es el resumen de esta carpeta fiscal?', $this->sample);
        $this->assertStringContainsString('Resumen de la carpeta fiscal', $summary);
        $this->assertStringContainsString('JUAN CARLOS PEREZ ROJAS', $summary);

        $evidence = $answerer->answer('¿Qué elementos de convicción existen?', $this->sample);
        $this->assertStringContainsString('Elementos de convicción', $evidence);
        $this->assertStringContainsString('certificado médico', $evidence);

        $witness = $answerer->answer('¿Qué declaró el testigo principal?', $this->sample);
        $this->assertStringContainsString('testigo', mb_strtolower($witness));

        $contradictions = $answerer->answer('¿Existen contradicciones entre las declaraciones?', $this->sample);
        $this->assertStringContainsString('contradic', mb_strtolower($contradictions));

        $chronology = $answerer->answer('¿Cuál es la cronología de los hechos?', $this->sample);
        $this->assertStringContainsString('Cronología', $chronology);
        $this->assertTrue(str_contains($chronology, '2024') || str_contains($chronology, 'marzo'));

        $appeal = $answerer->answer('¿Qué argumentos presenta el recurso de apelación?', $this->sample);
        $this->assertStringContainsString('apelación', mb_strtolower($appeal));

        $foundations = $answerer->answer('¿Qué fundamentos contiene la resolución judicial?', $this->sample);
        $this->assertStringContainsString('Fundamentos', $foundations);

        $diligences = $answerer->answer('¿Qué diligencias se realizaron y cuáles quedan pendientes?', $this->sample);
        $this->assertStringContainsString('Realizadas', $diligences);
        $this->assertStringContainsString('Pendientes', $diligences);

        $norms = $answerer->answer('¿Qué normas jurídicas se mencionan en los documentos?', $this->sample);
        $this->assertStringContainsString('Artículo 344', $norms);
        $this->assertStringContainsString('Código Procesal Penal', $norms);
    }
}
