<?php

namespace Tests\Feature;

use App\Services\TextExtractor;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OcrTest extends TestCase
{
    public function test_pdftotext_extracts_text_from_a_pdf(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $this->makePdf(['ACME STORE', 'TOTAL 42.00']));

        $text = app(TextExtractor::class)->extract($path, 'application/pdf');

        $this->assertStringContainsString('ACME STORE', $text);
        $this->assertStringContainsString('TOTAL 42.00', $text);
    }

    public function test_tesseract_reads_text_from_a_rendered_image(): void
    {
        $pdfPath = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($pdfPath, $this->makePdf(['PARAGON FISKALNY', 'SUMA 42.00']));

        $prefix = $pdfPath.'-img';
        $render = new Process(['pdftoppm', '-png', '-r', '150', $pdfPath, $prefix]);
        $render->run();
        $this->assertTrue($render->isSuccessful(), 'pdftoppm should render the PDF');

        $text = app(TextExtractor::class)->extract($prefix.'-1.png', 'image/png');

        $this->assertStringContainsString('PARAGON', $text);
        $this->assertStringContainsString('42.00', $text);
    }

    public function test_missing_file_throws(): void
    {
        $this->expectException(\RuntimeException::class);

        app(TextExtractor::class)->extract('/nonexistent/file.pdf', 'application/pdf');
    }
}
