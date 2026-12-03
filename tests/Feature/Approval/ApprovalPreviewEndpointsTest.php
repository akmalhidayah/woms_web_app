<?php

namespace Tests\Feature\Approval;

use App\Domain\Orders\Enums\OrderDocumentType;
use App\Models\EquipmentInspection;
use App\Models\EquipmentInspectionApproval;
use App\Models\EquipmentInspectionSignature;
use App\Models\Hpp;
use App\Models\HppSignature;
use App\Models\InitialWork;
use App\Models\InitialWorkSignature;
use App\Models\Order;
use App\Models\OrderDocument;
use App\Models\QualityControlReport;
use App\Models\QualityControlSignature;
use App\Models\User;
use App\Models\WorkshopHandover;
use App\Services\Approvals\ApprovalPreviewFiles;
use App\Services\Inspector\EquipmentInspectionService;
use App\Support\Inspector\EquipmentFormCatalog;
use App\Support\Inspector\EquipmentInspectionSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApprovalPreviewEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_bast_approval_pdf_endpoints_cache_private_previews_and_pin_range_revisions(): void
    {
        $disk = Storage::fake('local');
        Storage::fake('public');

        $creator = User::factory()->create(['role' => User::ROLE_INSPECTOR]);
        $signer = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $otherUser = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $order = $this->createOrder($creator, 'ORD-PREVIEW-ALL');

        $hpp = Hpp::query()->create([
            'order_id' => $order->id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => 'Dalam',
            'nilai_hpp_bucket' => 'under',
            'total_keseluruhan' => 1500000,
            'status' => Hpp::STATUS_IN_REVIEW,
            'created_by' => $creator->id,
        ]);
        $hpp->signatures()->create([
            'step_order' => 1,
            'role_key' => 'manager_pengendali',
            'role_label' => 'Manager Pengendali',
            'signer_user_id' => $signer->id,
            'signer_name_snapshot' => $signer->name,
            'signer_position_snapshot' => 'Manager Pengendali',
            'status' => HppSignature::STATUS_PENDING,
            'token_hash' => hash('sha256', 'hpp-preview-token'),
            'token' => 'hpp-preview-token',
            'token_expires_at' => now()->addDay(),
        ]);

        $initialWork = InitialWork::query()->create([
            'order_id' => $order->id,
            'nomor_initial_work' => '001/IW/25.10/12-2026',
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'perihal' => 'Preview Initial Work',
            'tanggal_initial_work' => now()->toDateString(),
            'functional_location' => ['FL-01'],
            'scope_pekerjaan' => ['Fabrikasi komponen'],
            'qty' => ['1'],
            'stn' => ['Lot'],
            'created_by' => $creator->id,
        ]);
        $initialWork->signatures()->create([
            'step_order' => 1,
            'role_key' => InitialWorkSignature::ROLE_MANAGER,
            'role_label' => 'Manager Unit',
            'signer_user_id' => $signer->id,
            'signer_name' => $signer->name,
            'status' => InitialWorkSignature::STATUS_PENDING,
            'token_hash' => hash('sha256', 'iw-preview-token'),
            'token_encrypted' => 'iw-preview-token',
            'token_expires_at' => now()->addDay(),
        ]);

        $qcReport = QualityControlReport::query()->create([
            'order_id' => $order->id,
            'type' => QualityControlReport::TYPE_FABRICATION,
            'report_no' => '001/QC/25.10/12-2026',
            'report_date' => now()->toDateString(),
            'status' => QualityControlReport::STATUS_SUBMITTED,
            'payload' => [],
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ]);
        $qcReport->signatures()->create([
            'step_order' => 1,
            'role_key' => QualityControlSignature::ROLE_WORKSHOP_MANAGER,
            'role_label' => 'Manager Workshop',
            'signer_user_id' => $signer->id,
            'signer_name' => $signer->name,
            'status' => QualityControlSignature::STATUS_PENDING,
            'token_hash' => hash('sha256', 'qc-preview-token'),
            'token_encrypted' => 'qc-preview-token',
            'token_expires_at' => now()->addDay(),
        ]);

        $handover = WorkshopHandover::query()->create([
            'order_id' => $order->id,
            'document_no' => 'STB-PREVIEW-001',
            'path' => WorkshopHandover::PATH_NON_CRITICAL,
            'status' => WorkshopHandover::STATUS_WAITING_USER_SIGNATURE,
            'handed_over_at' => now(),
            'order_no_snapshot' => $order->nomor_order,
            'job_name_snapshot' => $order->nama_pekerjaan,
            'unit_snapshot' => $order->unit_kerja,
            'section_snapshot' => $order->seksi,
            'admin_user_id' => $creator->id,
            'admin_name_snapshot' => $creator->name,
            'admin_position_snapshot' => 'Admin Workshop',
            'admin_signature_path' => 'workshop-handovers/admin-signature.png',
            'admin_signed_at' => now(),
            'recipient_user_id' => $signer->id,
            'recipient_name_snapshot' => $signer->name,
            'recipient_position_snapshot' => 'PIC User',
            'photo_paths' => [],
            'token_hash' => hash('sha256', 'handover-preview-token'),
            'token_encrypted' => 'handover-preview-token',
            'token_expires_at' => now()->addDay(),
        ]);

        $inspection = $this->createManagerInspection($creator, $signer, 'insp-preview-token');
        $disk->put('equipment-inspections/'.$inspection->public_id.'/signatures/inspector.png', UploadedFile::fake()->image('sig.png')->getContent());

        $cases = [
            'hpp' => [
                'url' => route('approval.hpp.pdf', 'hpp-preview-token'),
                'unauthorizedStatus' => 403,
                'mutate' => fn () => $hpp->update(['creator_note' => 'Revisi catatan HPP']),
            ],
            'initial-work' => [
                'url' => route('approval.initial-work.pdf', 'iw-preview-token'),
                'unauthorizedStatus' => 403,
                'mutate' => fn () => $initialWork->update(['perihal' => 'Perihal Initial Work Baru']),
            ],
            'quality-control' => [
                'url' => route('approval.quality-control.pdf', 'qc-preview-token'),
                'unauthorizedStatus' => 403,
                'mutate' => fn () => $qcReport->update(['payload' => ['notes' => 'Catatan QC diperbarui']]),
            ],
            'workshop-handover' => [
                'url' => route('approval.workshop-handover.pdf', 'handover-preview-token'),
                'unauthorizedStatus' => 403,
                'mutate' => fn () => $handover->update(['job_name_snapshot' => 'Pekerjaan Serah Terima Revisi']),
            ],
            'equipment-inspection' => [
                'url' => route('approval.equipment-inspection.pdf', 'insp-preview-token'),
                'unauthorizedStatus' => 404,
                'mutate' => fn () => $inspection->update(['form_name' => 'Mesin Lipat Revisi']),
            ],
        ];

        foreach ($cases as $name => $case) {
            $head = $this->actingAs($signer)->call('HEAD', $case['url'])
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

            $etag = $head->headers->get('ETag');
            $size = (int) $head->headers->get('Content-Length');
            $this->assertNotEmpty($etag, "Missing ETag for {$name}");
            $this->assertGreaterThan(9, $size, "Unexpected Content-Length for {$name}");

            $part = $this->actingAs($signer)
                ->get($case['url'], ['Range' => 'bytes=0-8', 'If-Match' => $etag])
                ->assertStatus(206)
                ->assertHeader('Content-Range', 'bytes 0-8/'.$size)
                ->assertHeader('ETag', $etag);

            ob_start();
            try {
                $part->baseResponse->sendContent();
                $this->assertStringStartsWith('%PDF-', ob_get_contents(), "Expected PDF header for {$name}");
            } finally {
                ob_end_clean();
            }

            ($case['mutate'])();

            $this->actingAs($signer)
                ->get($case['url'], ['Range' => 'bytes=0-8', 'If-Match' => $etag])
                ->assertStatus(412);

            $updated = $this->actingAs($signer)->get($case['url'])->assertOk();
            $this->assertNotSame($etag, $updated->headers->get('ETag'), "Expected new ETag after mutation for {$name}");

            $this->actingAs($otherUser)
                ->get($case['url'])
                ->assertStatus($case['unauthorizedStatus']);
        }
    }

    public function test_image_and_pdf_attachments_support_multi_format_viewer_and_etag_checks(): void
    {
        $localDisk = Storage::fake('local');
        $publicDisk = Storage::fake('public');

        $creator = User::factory()->create();
        $signer = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $otherUser = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $order = $this->createOrder($creator, 'ORD-MULTI-FORMAT');

        $jpgBytes = UploadedFile::fake()->image('gambar-teknik.jpg', 320, 240)->getContent();
        $localDisk->put('orders/'.$order->id.'/documents/gambar_teknik/drawing.jpg', $jpgBytes);

        OrderDocument::query()->create([
            'order_id' => $order->id,
            'jenis_dokumen' => OrderDocumentType::GambarTeknik,
            'nama_file_asli' => 'gambar-teknik.jpg',
            'path_file' => 'orders/'.$order->id.'/documents/gambar_teknik/drawing.jpg',
            'uploaded_by' => $creator->id,
            'uploaded_at' => now(),
        ]);

        $hpp = Hpp::query()->create([
            'order_id' => $order->id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => 'Dalam',
            'nilai_hpp_bucket' => 'under',
            'total_keseluruhan' => 2000000,
            'status' => Hpp::STATUS_IN_REVIEW,
            'created_by' => $creator->id,
        ]);
        $hpp->signatures()->create([
            'step_order' => 1,
            'role_key' => 'manager_pengendali',
            'role_label' => 'Manager Pengendali',
            'signer_user_id' => $signer->id,
            'signer_name_snapshot' => $signer->name,
            'signer_position_snapshot' => 'Manager Pengendali',
            'status' => HppSignature::STATUS_PENDING,
            'token_hash' => hash('sha256', 'hpp-jpg-token'),
            'token' => 'hpp-jpg-token',
            'token_expires_at' => now()->addDay(),
        ]);

        $initialWork = InitialWork::query()->create([
            'order_id' => $order->id,
            'nomor_initial_work' => '002/IW/25.10/12-2026',
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'perihal' => 'Gambar Teknik JPG',
            'tanggal_initial_work' => now()->toDateString(),
            'functional_location' => ['FL-02'],
            'scope_pekerjaan' => ['Pengecekan drawing'],
            'qty' => ['1'],
            'stn' => ['Set'],
            'created_by' => $creator->id,
        ]);
        $initialWork->signatures()->create([
            'step_order' => 1,
            'role_key' => InitialWorkSignature::ROLE_MANAGER,
            'role_label' => 'Manager Unit',
            'signer_user_id' => $signer->id,
            'signer_name' => $signer->name,
            'status' => InitialWorkSignature::STATUS_PENDING,
            'token_hash' => hash('sha256', 'iw-jpg-token'),
            'token_encrypted' => 'iw-jpg-token',
            'token_expires_at' => now()->addDay(),
        ]);

        $this->actingAs($signer)
            ->get(route('approval.hpp.show', 'hpp-jpg-token'))
            ->assertOk()
            ->assertSee('id="activePreviewTitle"', false)
            ->assertSee('id="approvalPreviewImage"', false)
            ->assertSee('id="approvalPdfRetry"', false)
            ->assertSee('window.loadApprovalImage', false)
            ->assertSee('data-initial-pdf="1"', false);

        $this->actingAs($signer)
            ->get(route('approval.initial-work.show', 'iw-jpg-token'))
            ->assertOk()
            ->assertSee('id="activePreviewTitle"', false)
            ->assertSee('id="approvalPreviewImage"', false)
            ->assertSee('id="approvalPdfRetry"', false)
            ->assertSee('window.loadApprovalImage', false);

        foreach ([
            route('approval.hpp.gambar-teknik', 'hpp-jpg-token'),
            route('approval.initial-work.gambar-teknik', 'iw-jpg-token'),
        ] as $drawingUrl) {
            $head = $this->actingAs($signer)->call('HEAD', $drawingUrl)
                ->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg')
                ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

            $etag = $head->headers->get('ETag');
            $this->assertNotEmpty($etag);

            $this->actingAs($signer)
                ->get($drawingUrl, ['If-Match' => '"stale-etag"'])
                ->assertStatus(412);

            $this->actingAs($otherUser)->get($drawingUrl)->assertForbidden();
        }

        $pngBytes = UploadedFile::fake()->image('dirops-signed.png', 200, 200)->getContent();
        $publicDisk->put('hpp/dirops-signed/'.$hpp->nomor_order.'/final.png', $pngBytes);
        $hpp->signatures()->create([
            'step_order' => 2,
            'role_key' => 'dirops',
            'role_label' => 'DIROPS',
            'signer_user_id' => $signer->id,
            'signer_name_snapshot' => 'Direktur Operasi',
            'signer_position_snapshot' => 'DIROPS',
            'status' => HppSignature::STATUS_SIGNED,
            'signed_at' => now(),
            'signed_document_path' => 'hpp/dirops-signed/'.$hpp->nomor_order.'/final.png',
            'signed_document_original_name' => 'final.png',
            'signed_document_mime_type' => 'image/png',
            'signed_document_uploaded_at' => now(),
        ]);

        $this->actingAs($signer)
            ->get(route('approval.hpp.show', 'hpp-jpg-token'))
            ->assertOk()
            ->assertSee('data-initial-pdf="0"', false);

        $this->actingAs($signer)
            ->call('HEAD', route('approval.hpp.pdf', 'hpp-jpg-token'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_workshop_handover_photos_support_etag_and_individual_retry_without_removing_signature_pad(): void
    {
        $disk = Storage::fake('local');
        $admin = User::factory()->create();
        $recipient = User::factory()->create(['role' => User::ROLE_USER]);
        $otherUser = User::factory()->create(['role' => User::ROLE_USER]);
        $order = $this->createOrder($admin, 'ORD-HANDOVER-PHOTO');

        $photoOnePath = 'workshop-handovers/'.$order->id.'/photos/bukti-1.jpg';
        $photoTwoPath = 'workshop-handovers/'.$order->id.'/photos/bukti-2.jpg';
        $disk->put($photoOnePath, UploadedFile::fake()->image('bukti-1.jpg', 200, 150)->getContent());
        $disk->put($photoTwoPath, UploadedFile::fake()->image('bukti-2.jpg', 240, 180)->getContent());

        $token = 'handover-photo-retry-token';
        WorkshopHandover::query()->create([
            'order_id' => $order->id,
            'document_no' => 'STB-PHOTO-001',
            'path' => WorkshopHandover::PATH_NON_CRITICAL,
            'status' => WorkshopHandover::STATUS_WAITING_USER_SIGNATURE,
            'handed_over_at' => now(),
            'order_no_snapshot' => $order->nomor_order,
            'job_name_snapshot' => $order->nama_pekerjaan,
            'unit_snapshot' => $order->unit_kerja,
            'section_snapshot' => $order->seksi,
            'admin_user_id' => $admin->id,
            'admin_name_snapshot' => $admin->name,
            'admin_position_snapshot' => 'Admin Workshop',
            'admin_signature_path' => 'workshop-handovers/admin-signature.png',
            'admin_signed_at' => now(),
            'recipient_user_id' => $recipient->id,
            'recipient_name_snapshot' => $recipient->name,
            'recipient_position_snapshot' => 'PIC User',
            'photo_paths' => [$photoOnePath, $photoTwoPath],
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => $token,
            'token_expires_at' => now()->addDay(),
        ]);

        $photoUrl = route('approval.workshop-handover.photo', [$token, 0]);

        $this->actingAs($recipient)
            ->get(route('approval.workshop-handover.show', $token))
            ->assertOk()
            ->assertSee('data-handover-photo', false)
            ->assertSee('data-photo-url="'.$photoUrl.'"', false)
            ->assertSee('data-photo-retry', false)
            ->assertSee('Coba Lagi')
            ->assertSee('window.loadApprovalImage', false)
            ->assertSee('workshop-handover-user-signature', false);

        $head = $this->actingAs($recipient)->call('HEAD', $photoUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $etag = $head->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->actingAs($recipient)
            ->get($photoUrl, ['If-Match' => $etag])
            ->assertOk()
            ->assertHeader('ETag', $etag);

        $this->actingAs($recipient)
            ->get($photoUrl, ['If-Match' => '"stale-photo-etag"'])
            ->assertStatus(412);

        $this->actingAs($otherUser)
            ->get($photoUrl)
            ->assertForbidden();
    }

    public function test_prune_removes_previews_older_than_yesterday_across_all_approval_directories(): void
    {
        $disk = Storage::fake('local');
        $today = now()->format('Ymd');
        $yesterday = now()->subDay()->format('Ymd');
        $twoDaysAgo = now()->subDays(2)->format('Ymd');
        $hash = str_repeat('a', 64);

        $expiredShared = "approval-pdf-previews/{$twoDaysAgo}-{$hash}.pdf";
        $expiredBast = "approval-pdf-previews/bast/{$twoDaysAgo}-{$hash}.pdf";
        $recentShared = "approval-pdf-previews/{$yesterday}-{$hash}.pdf";
        $todayBast = "approval-pdf-previews/bast/{$today}-{$hash}.pdf";

        foreach ([$expiredShared, $expiredBast, $recentShared, $todayBast] as $path) {
            $disk->put($path, '%PDF-1.4 test');
        }

        app(ApprovalPreviewFiles::class)->prune();

        $disk->assertMissing($expiredShared);
        $disk->assertMissing($expiredBast);
        $disk->assertExists($recentShared);
        $disk->assertExists($todayBast);
    }

    private function createOrder(User $creator, string $number): Order
    {
        return Order::query()->create([
            'nomor_order' => $number,
            'nama_pekerjaan' => 'Pengujian preview approval',
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Pengujian preview approval lintas modul',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => now()->toDateString(),
            'target_selesai' => now()->addWeek()->toDateString(),
            'created_by' => $creator->id,
        ]);
    }

    private function createManagerInspection(User $owner, User $manager, string $token): EquipmentInspection
    {
        $form = EquipmentFormCatalog::find('mesin-lipat');
        $answers = collect($form['groups'])
            ->flatMap(fn (array $group) => $group['items'])
            ->mapWithKeys(fn (array $item) => [$item['id'] => ['rating' => 'A', 'remark' => '']])
            ->all();

        $inspection = app(EquipmentInspectionService::class)->save($owner, null, 'mesin-lipat', [
            'inspection_date' => now()->toDateString(),
            'answers' => $answers,
        ], []);

        $inspection->update([
            'status' => EquipmentInspection::STATUS_MANAGER,
            'document_no' => 'INSP-PREVIEW-'.$inspection->id,
            'signed_at' => now(),
        ]);

        $payload = EquipmentInspectionSnapshot::payload($inspection);
        $signatureBytes = UploadedFile::fake()->image('inspector-sig.png')->getContent();
        $signaturePath = 'equipment-inspections/'.$inspection->public_id.'/signatures/inspector.png';
        Storage::disk('local')->put($signaturePath, $signatureBytes);

        $inspection->signatures()->create([
            'document_version' => 1,
            'role_key' => EquipmentInspectionSignature::ROLE_INSPECTOR,
            'step' => 1,
            'signer_user_id' => $owner->id,
            'signer_name' => $owner->name,
            'signer_position' => 'Inspektor',
            'signature_path' => $signaturePath,
            'signature_sha256' => hash('sha256', $signatureBytes),
            'signed_at' => now(),
            'content_hash' => EquipmentInspectionSnapshot::hash($payload),
            'signed_payload' => $payload,
        ]);

        $inspection->approvals()->create([
            'document_version' => 1,
            'step_order' => 2,
            'role_key' => EquipmentInspectionSignature::ROLE_MANAGER,
            'signer_user_id' => $manager->id,
            'signer_name' => $manager->name,
            'signer_position' => 'Manager Workshop',
            'status' => EquipmentInspectionApproval::PENDING,
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => $token,
            'token_expires_at' => now()->addDays(7),
            'activated_at' => now(),
        ]);

        return $inspection;
    }
}
