<?php

namespace Tests\Feature\Storage;

use App\Models\Hpp;
use App\Models\HppSignature;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\OrderScopeOfWork;
use App\Models\User;
use App\Services\Pkm\BastPdfAttachmentService;
use App\Support\PrivateDocumentStorage;
use App\Support\SignatureImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateDocumentStorageAndMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_SIGNATURE_DATA_URI = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAHgAAAA8CAYAAACtrX6oAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAB1ElEQVR4nO3bwW3DMAyF4brIADlmh+w/infw0Rs4JwKB0SYSRYrk8/vPSSHpg2QHdpfjOH4Ybr/RA2C+ERg8AoNHYPAIDB6BwSMweAQGj8DgERg8AoNH4ALdH0/1A4Ob5UCYbSOwEoETZgErpTqiLSdWsfvjeVivQRpgmdgVkT1gpSXDA///Jrdv6zJ7LDNrRR1Zh3Dgb5NERJ4BK4UB9xxJKMgzYaUQYM31pjpyy5w95jgd+NNE921d0I7sKFhpKvA33JbPnT+btWhYaRpwK+7od6LLAitNAR6BqoKcDVZyB7b4jZv5yI64M+7JDdh652VDzg4ruQB7HqvRR3YVWMkceAZAFHLW6+ynTIFnLvzMI7sirGQGHLGrvJErw0omwJmvix43dNq/G9EwcJZHfRbISLCSGjh61/6V9siudmfckwo4I67Ug4wMK3UDZ8Z9z+IVmEzz0dYFXAVX0iJnnIu2ZuBquNIV3xx5b/ityuyL0jK+fVuX7PPQpn7xvdKCyFjPu7nSHLSpdnDVhZFxI+/Yc93A1Rem+vh76wK+2uIgFP7iO/Mtzf8mMZ8IDB6BwSMweAQGj8DgERg8AoNHYPAIDB6BwSMweAQGj8DgERg8AoP3Ak1UWTxLpAzmAAAAAElFTkSuQmCC';

    public function test_new_sensitive_files_are_written_to_local_disk_only(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $stored = PrivateDocumentStorage::put('hpp/dirops-signed/ORD-1/final.pdf', '%PDF-1.4 content');
        $signaturePath = SignatureImageStorage::storeDataUri(self::VALID_SIGNATURE_DATA_URI, 'hpp-signatures/1', 'manager');

        $this->assertTrue($stored);
        Storage::disk('local')->assertExists('hpp/dirops-signed/ORD-1/final.pdf');
        Storage::disk('public')->assertMissing('hpp/dirops-signed/ORD-1/final.pdf');
        Storage::disk('local')->assertExists($signaturePath);
        Storage::disk('public')->assertMissing($signaturePath);
    }

    public function test_legacy_public_disk_sensitive_files_remain_accessible_via_fallback(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $order = $this->makeOrder($admin, 'LEGACY-FALLBACK-001');
        $hpp = $this->makeHpp($admin, $order);

        $diropsPath = 'hpp/dirops-signed/'.$order->nomor_order.'/legacy-final.pdf';
        $attachmentPath = 'lhpp-basts/'.$order->nomor_order.'/termin_1/attachments/legacy.pdf';
        $signaturePath = 'hpp-signatures/'.$hpp->id.'/legacy.png';

        Storage::disk('public')->put($diropsPath, '%PDF-1.4 legacy dirops');
        Storage::disk('public')->put($attachmentPath, '%PDF-1.4 legacy bast attachment');
        Storage::disk('public')->put(
            $signaturePath,
            base64_decode(substr(self::VALID_SIGNATURE_DATA_URI, strlen('data:image/png;base64,')))
        );

        $hpp->signatures()->create([
            'step_order' => 1,
            'role_key' => 'dirops',
            'role_label' => 'DIROPS',
            'signer_user_id' => $admin->id,
            'signer_name_snapshot' => $admin->name,
            'signer_position_snapshot' => 'DIROPS',
            'status' => HppSignature::STATUS_SIGNED,
            'signed_at' => now(),
            'signed_document_path' => $diropsPath,
            'signed_document_original_name' => 'legacy-final.pdf',
            'signed_document_mime_type' => 'application/pdf',
        ]);

        $bast = LhppBast::query()->create([
            'order_id' => $order->id,
            'hpp_id' => $hpp->id,
            'termin_type' => 'termin_1',
            'nomor_order' => $order->nomor_order,
            'deskripsi_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'tanggal_bast' => now()->toDateString(),
            'attachment_pdf_path' => $attachmentPath,
            'attachment_pdf_original_name' => 'legacy.pdf',
            'attachment_pdf_mime_type' => 'application/pdf',
            'created_by' => $admin->id,
        ]);

        $this->assertTrue(PrivateDocumentStorage::exists($diropsPath));
        $this->assertSame(Storage::disk('public')->path($diropsPath), PrivateDocumentStorage::path($diropsPath));
        $this->assertSame(Storage::disk('public')->path($attachmentPath), app(BastPdfAttachmentService::class)->pdfPath($bast));
        $this->assertSame(Storage::disk('public')->path($signaturePath), SignatureImageStorage::imageSource($signaturePath));
        $this->assertStringStartsWith('data:image/', (string) SignatureImageStorage::dataUri($signaturePath));

        $this->actingAs($admin)
            ->get(route('admin.hpp.dirops-document.show', $hpp))
            ->assertOk();
    }

    public function test_migrate_private_documents_command_supports_dry_run_and_is_idempotent(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $order = $this->makeOrder($admin, 'MIGRATE-PRIV-001');
        $hpp = $this->makeHpp($admin, $order);

        $hppSignedPath = 'hpp/dirops-signed/'.$order->nomor_order.'/final.pdf';
        $hppSigPath = 'hpp-signatures/'.$hpp->id.'/manager.png';
        $bastAttachmentPath = 'lhpp-basts/'.$order->nomor_order.'/termin_1/attachments/lampiran.pdf';
        $bastSignedPath = 'bast/dirops-signed/'.$order->nomor_order.'/termin_1/final.pdf';
        $bastSigPath = 'bast-signatures/1/manager.png';
        $sowSigPath = 'signatures/scope-of-work-'.$order->id.'.png';

        $fixtures = [
            $hppSignedPath => '%PDF-1.4 hpp final',
            $hppSigPath => 'png-hpp-signature',
            $bastAttachmentPath => '%PDF-1.4 bast attachment',
            $bastSignedPath => '%PDF-1.4 bast final',
            $bastSigPath => 'png-bast-signature',
            $sowSigPath => 'png-sow-signature',
        ];

        foreach ($fixtures as $path => $content) {
            Storage::disk('public')->put($path, $content);
        }

        $hpp->signatures()->create([
            'step_order' => 1,
            'role_key' => 'dirops',
            'role_label' => 'DIROPS',
            'signer_user_id' => $admin->id,
            'signer_name_snapshot' => $admin->name,
            'signer_position_snapshot' => 'DIROPS',
            'status' => HppSignature::STATUS_SIGNED,
            'signed_at' => now(),
            'signature_data' => $hppSigPath,
            'signed_document_path' => $hppSignedPath,
        ]);

        $bast = LhppBast::query()->create([
            'order_id' => $order->id,
            'hpp_id' => $hpp->id,
            'termin_type' => 'termin_1',
            'nomor_order' => $order->nomor_order,
            'deskripsi_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'tanggal_bast' => now()->toDateString(),
            'attachment_pdf_path' => $bastAttachmentPath,
            'created_by' => $admin->id,
        ]);

        $bast->signatures()->create([
            'step_order' => 1,
            'role_key' => 'dirops',
            'role_label' => 'DIROPS',
            'signer_user_id' => $admin->id,
            'signer_name_snapshot' => $admin->name,
            'status' => LhppBastSignature::STATUS_SIGNED,
            'signed_at' => now(),
            'signature_data' => $bastSigPath,
            'signed_document_path' => $bastSignedPath,
        ]);

        OrderScopeOfWork::query()->create([
            'order_id' => $order->id,
            'nama_penginput' => $admin->name,
            'tanggal_dokumen' => now()->toDateString(),
            'tanggal_pemakaian' => now()->toDateString(),
            'scope_items' => [['scope_pekerjaan' => 'Test', 'qty' => '1', 'satuan' => 'Lot', 'keterangan' => null]],
            'tanda_tangan' => $sowSigPath,
            'created_by' => $admin->id,
        ]);

        $this->artisan('woms:migrate-private-documents', ['--dry-run' => true])
            ->assertExitCode(0);

        foreach ($fixtures as $path => $content) {
            Storage::disk('public')->assertExists($path);
            Storage::disk('local')->assertMissing($path);
        }

        $this->artisan('woms:migrate-private-documents')
            ->assertExitCode(0);

        foreach ($fixtures as $path => $content) {
            Storage::disk('local')->assertExists($path);
            $this->assertSame($content, Storage::disk('local')->get($path));
            Storage::disk('public')->assertMissing($path);
        }

        $this->artisan('woms:migrate-private-documents')
            ->assertExitCode(0);

        foreach ($fixtures as $path => $content) {
            Storage::disk('local')->assertExists($path);
            $this->assertSame($content, Storage::disk('local')->get($path));
        }
    }

    private function makeOrder(User $creator, string $nomorOrder): Order
    {
        return Order::query()->create([
            'nomor_order' => $nomorOrder,
            'notifikasi' => 'NOTIF-'.$nomorOrder,
            'nama_pekerjaan' => 'Pekerjaan '.$nomorOrder,
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Deskripsi Test',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => now()->toDateString(),
            'target_selesai' => now()->addWeek()->toDateString(),
            'created_by' => $creator->id,
        ]);
    }

    private function makeHpp(User $creator, Order $order): Hpp
    {
        return Hpp::query()->create([
            'order_id' => $order->id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => 'Dalam',
            'nilai_hpp_bucket' => 'under',
            'item_groups' => [],
            'approval_flow' => [],
            'total_keseluruhan' => 1000000,
            'status' => Hpp::STATUS_APPROVED,
            'created_by' => $creator->id,
        ]);
    }
}
