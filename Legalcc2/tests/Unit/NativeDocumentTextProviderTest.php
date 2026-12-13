<?php

namespace Tests\Unit;

use App\Domain\AI\ProviderNotConfigured;
use App\Domain\AI\Providers\NativeDocumentTextProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class NativeDocumentTextProviderTest extends TestCase
{
    public function test_it_reads_a_pdf_text_layer_without_inventing_content(): void
    {
        $path = $this->temporaryFile(<<<'PDF'
            %PDF-1.1
            1 0 obj
            << /Length 68 >>
            stream
            BT
            (Quince dias habiles) Tj
            ET
            endstream
            endobj
            %%EOF
            PDF);

        $result = (new NativeDocumentTextProvider())->extract($path, 'application/pdf');

        $this->assertStringContainsString('Quince dias habiles', $result['text']);
        $this->assertSame($result['text'], $result['pages'][0]);
        unlink($path);
    }

    public function test_it_reads_docx_paragraphs(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('PHP ZipArchive is not installed.');
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'legalcloud-'.uniqid().'.docx';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document><w:p><w:r><w:t>Plazo de quince días</w:t></w:r></w:p></w:document>');
        $zip->close();

        $result = (new NativeDocumentTextProvider())->extract(
            $path,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        );

        $this->assertStringContainsString('Plazo de quince días', $result['text']);
        unlink($path);
    }

    public function test_images_still_require_an_ocr_provider(): void
    {
        $path = $this->temporaryFile('not-an-image');

        $this->expectException(ProviderNotConfigured::class);
        try {
            (new NativeDocumentTextProvider())->extract($path, 'image/png');
        } finally {
            unlink($path);
        }
    }

    public function test_it_reads_a_standard_pdf_catalog(): void
    {
        $this->assertTrue(class_exists(\Smalot\PdfParser\Parser::class));

        $path = $this->temporaryFile($this->catalogPdf('Articulo quince dias habiles'));
        $result = (new NativeDocumentTextProvider())->extract($path, 'application/pdf');

        $this->assertStringContainsString('Articulo quince dias habiles', $result['text']);
        unlink($path);
    }

    public function test_a_pdf_without_a_text_layer_is_not_indexed_as_empty_success(): void
    {
        $path = $this->temporaryFile("%PDF-1.4\n1 0 obj\n<< >>\nendobj\n%%EOF");

        $this->expectException(ProviderNotConfigured::class);
        try {
            (new NativeDocumentTextProvider())->extract($path, 'application/pdf');
        } finally {
            unlink($path);
        }
    }

    private function temporaryFile(string $contents): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'legalcloud-'.uniqid();
        file_put_contents($path, $contents);

        return $path;
    }

    private function catalogPdf(string $text): string
    {
        $literal = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 12 Tf 72 720 Td ({$literal}) Tj ET";
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $startxref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        for ($id = 1; $id <= 5; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$startxref}\n%%EOF";
    }
}
