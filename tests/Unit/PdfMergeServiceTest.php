<?php

namespace Tests\Unit;

use App\Support\PdfMergeService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PdfMergeServiceTest extends TestCase
{
    public function test_incompatible_pdf_is_skipped_when_valid_pdf_is_available(): void
    {
        $validPdf = $this->pdfOutput('Dokumen valid');

        $merged = (new PdfMergeService)->merge([
            "%PDF-1.7\nfile rusak",
            $validPdf,
        ]);

        $this->assertStringStartsWith('%PDF-', $merged);
        $this->assertNotSame("%PDF-1.7\nfile rusak", $merged);
    }

    public function test_first_document_is_returned_when_no_pdf_can_be_parsed(): void
    {
        $firstDocument = "%PDF-1.7\nfile pertama";

        $merged = (new PdfMergeService)->merge([
            $firstDocument,
            "%PDF-1.7\nfile kedua",
        ]);

        $this->assertSame($firstDocument, $merged);
    }

    public function test_file_to_pdf_output_converts_png_image_into_mergeable_pdf(): void
    {
        $png = UploadedFile::fake()->image('dirops-signed.png', 400, 300);
        $service = new PdfMergeService;

        $imagePdf = $service->fileToPdfOutput($png->getRealPath(), 'image/png');

        $this->assertNotNull($imagePdf);
        $this->assertStringStartsWith('%PDF-', $imagePdf);

        $merged = $service->merge([
            $this->pdfOutput('BAST halaman pertama'),
            $imagePdf,
        ]);

        $this->assertStringStartsWith('%PDF-', $merged);
    }

    public function test_merge_sources_accepts_direct_file_paths_and_single_source_short_circuits(): void
    {
        $service = new PdfMergeService;
        $single = $this->pdfOutput('Satu dokumen');

        $this->assertSame($single, $service->merge([$single]));

        $tempPdf = tempnam(sys_get_temp_dir(), 'woms-test-src-');
        $this->assertNotFalse($tempPdf);

        try {
            file_put_contents($tempPdf, $this->pdfOutput('Lampiran dari disk'));

            $merged = $service->mergeSources([
                ['type' => 'string', 'content' => $single],
                ['type' => 'file', 'path' => $tempPdf],
            ], 'Judul Gabungan');

            $this->assertStringStartsWith('%PDF-', $merged);
            $this->assertGreaterThan(strlen($single), strlen($merged));
        } finally {
            if (is_file($tempPdf)) {
                @unlink($tempPdf);
            }
        }
    }

    private function pdfOutput(string $text): string
    {
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(0, 10, $text);

        return $pdf->Output('S');
    }
}
