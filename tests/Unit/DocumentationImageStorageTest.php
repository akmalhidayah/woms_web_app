<?php

namespace Tests\Unit;

use App\Support\DocumentationImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentationImageStorageTest extends TestCase
{
    public function test_oversized_documentation_photo_is_downscaled_to_max_1600px_jpeg(): void
    {
        Storage::fake('public');

        $largeImage = UploadedFile::fake()->image('kamera-lapangan.png', 2400, 1800);
        $stored = DocumentationImageStorage::store($largeImage, 'lhpp-basts/ORD-01/termin_1', 'public');

        $this->assertSame('image/jpeg', $stored['mime_type']);
        $this->assertStringEndsWith('.jpg', $stored['path']);
        Storage::disk('public')->assertExists($stored['path']);

        $dimensions = getimagesize(Storage::disk('public')->path($stored['path']));
        $this->assertIsArray($dimensions);
        $this->assertSame(1600, $dimensions[0]);
        $this->assertSame(1200, $dimensions[1]);
    }

    public function test_small_image_and_pdf_attachment_are_stored_without_unnecessary_reencoding(): void
    {
        Storage::fake('public');

        $smallImage = UploadedFile::fake()->image('kecil.jpg', 200, 150);
        $storedSmall = DocumentationImageStorage::store($smallImage, 'workshop-handovers/1/photos', 'public');
        Storage::disk('public')->assertExists($storedSmall['path']);

        $pdf = UploadedFile::fake()->createWithContent('qc-lampiran.pdf', "%PDF-1.4\nlampiran");
        $storedPdf = DocumentationImageStorage::store($pdf, 'quality-control/1/fabrication_before', 'public');
        $this->assertSame('application/pdf', $storedPdf['mime_type']);
        Storage::disk('public')->assertExists($storedPdf['path']);
        $this->assertSame("%PDF-1.4\nlampiran", Storage::disk('public')->get($storedPdf['path']));
    }
}
