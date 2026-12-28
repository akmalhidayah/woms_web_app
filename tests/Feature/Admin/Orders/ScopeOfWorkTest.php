<?php

namespace Tests\Feature\Admin\Orders;

use App\Domain\Orders\Enums\OrderDocumentType;
use App\Models\Order;
use App\Models\OrderDocument;
use App\Models\User;
use App\Support\RecentApprovalSignatureResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScopeOfWorkTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_order_document_page_uses_compact_layout(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);
        $order = Order::query()->create([
            'nomor_order' => 'ORD-DOC-001',
            'nama_pekerjaan' => 'Pekerjaan Dokumen Ringkas',
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Detail pekerjaan test',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => '2026-06-01',
            'target_selesai' => '2026-06-10',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Lengkapi Dokumen')
            ->assertSee('Upload Dokumen')
            ->assertSee('Buat Scope of Work')
            ->assertDontSee('Dokumen belum diunggah.')
            ->assertDontSee('Pilih file jika ingin upload atau mengganti');
    }

    public function test_admin_can_store_scope_of_work_with_signature_file(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $order = Order::query()->create([
            'nomor_order' => 'ORD-SOW-001',
            'nama_pekerjaan' => 'Pekerjaan Scope of Work',
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Detail pekerjaan test',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => '2026-05-01',
            'target_selesai' => '2026-05-10',
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.orders.scope-of-work.store', $order), [
            'nama_penginput' => 'Admin Test',
            'tanggal_dokumen' => '2026-05-02',
            'tanggal_pemakaian' => '2026-05-03',
            'scope_pekerjaan' => ['Bongkar komponen'],
            'qty' => ['1'],
            'satuan' => ['lot'],
            'keterangan' => ['Normal'],
            'catatan' => 'Catatan test',
            'tanda_tangan_file' => UploadedFile::fake()->image('signature.png', 320, 120),
        ]);

        $response->assertRedirect(route('admin.orders.show', $order));

        $scopeOfWork = $order->scopeOfWork()->firstOrFail();

        $this->assertStringStartsWith('signatures/scope-of-work-', $scopeOfWork->tanda_tangan);
        $this->assertFalse(str_starts_with($scopeOfWork->tanda_tangan, 'data:image'));
        Storage::disk('local')->assertExists($scopeOfWork->tanda_tangan);
        Storage::disk('public')->assertMissing($scopeOfWork->tanda_tangan);

        $this->actingAs($admin)
            ->get(route('admin.orders.scope-of-work.pdf', [$order, $scopeOfWork]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_scope_of_work_canvas_can_use_latest_signature_for_authenticated_user(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $order = Order::query()->create([
            'nomor_order' => 'ORD-SOW-RECENT-001',
            'nama_pekerjaan' => 'Pekerjaan TTD Terakhir',
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Detail pekerjaan test',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => '2026-05-01',
            'target_selesai' => '2026-05-10',
            'created_by' => $admin->id,
        ]);
        $signatureDataUrl = 'data:image/png;base64,'.base64_encode('signature-image');
        $resolver = \Mockery::mock(RecentApprovalSignatureResolver::class);
        $resolver->shouldReceive('latestFullSignatureForUser')
            ->once()
            ->withArgs(fn (?User $user): bool => $user?->id === $admin->id)
            ->andReturn($signatureDataUrl);
        $this->app->instance(RecentApprovalSignatureResolver::class, $resolver);

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Gunakan TTD Terakhir')
            ->assertSee($signatureDataUrl, false)
            ->assertDontSee('Upload PNG');
    }

    public function test_admin_can_preview_order_documents_from_legacy_public_storage(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);
        $order = Order::query()->create([
            'nomor_order' => 'ORD-DOC-PREVIEW-001',
            'nama_pekerjaan' => 'Preview Dokumen Lama',
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Detail pekerjaan test',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => '2026-06-01',
            'target_selesai' => '2026-06-10',
            'created_by' => $admin->id,
        ]);

        foreach ([
            OrderDocumentType::Abnormalitas->value => 'abnormalitas.pdf',
            OrderDocumentType::GambarTeknik->value => 'gambar-teknik.pdf',
        ] as $type => $filename) {
            $path = "orders/legacy/{$filename}";
            Storage::disk('public')->put($path, '%PDF-1.4 test');

            $document = OrderDocument::query()->create([
                'order_id' => $order->id,
                'jenis_dokumen' => $type,
                'nama_file_asli' => $filename,
                'path_file' => $path,
                'uploaded_by' => $admin->id,
                'uploaded_at' => now(),
            ]);

            $document->setRawAttributes([
                ...$document->getAttributes(),
                'order_id' => (string) $order->id,
            ], true);

            $this->assertSame($order->id, $document->order_id);

            $this->actingAs($admin)
                ->get(route('admin.orders.documents.preview', [$order, $document]))
                ->assertOk()
                ->assertHeader('content-disposition', 'inline; filename="'.$filename.'"');
        }
    }

    public function test_abnormalitas_upload_accepts_pdf_only(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);
        $order = Order::query()->create([
            'nomor_order' => 'ORD-DOC-PDF-ONLY',
            'nama_pekerjaan' => 'Validasi PDF Abnormalitas',
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Detail pekerjaan test',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => '2026-06-01',
            'target_selesai' => '2026-06-10',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.orders.show', $order))
            ->post(route('admin.orders.documents.store', $order), [
                'abnormalitas_file' => UploadedFile::fake()->create('abnormalitas.docx', 24, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            ])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHasErrors('abnormalitas_file');

        $this->assertFalse($order->documents()->where('jenis_dokumen', OrderDocumentType::Abnormalitas->value)->exists());

        $this->actingAs($admin)
            ->post(route('admin.orders.documents.store', $order), [
                'abnormalitas_file' => UploadedFile::fake()->create('abnormalitas.pdf', 24, 'application/pdf'),
            ])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHasNoErrors();

        $this->assertTrue($order->documents()->where('jenis_dokumen', OrderDocumentType::Abnormalitas->value)->exists());
    }
}
