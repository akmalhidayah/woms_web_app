<?php

namespace Tests\Feature\Admin;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\BengkelTask;
use App\Models\Order;
use App\Models\OrderWorkshop;
use App\Models\QualityControlReport;
use App\Models\QualityControlSignature;
use App\Models\User;
use App\Models\WorkshopHandover;
use App\Services\BengkelTasks\WorkshopHandoverQueue;
use App\Support\WorkshopReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkshopFlowIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_display_requires_an_order_number_and_creates_linked_records(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->post(route('admin.bengkel-tasks.store'), ['job_name' => 'Pekerjaan Uji'])
            ->assertSessionHasErrors('nomor_order');

        $this->actingAs($admin)
            ->post(route('admin.bengkel-tasks.store'), [
                'nomor_order' => 'BENGKEL-INPUT-001',
                'notification_number' => 'NOTIF-001',
                'job_name' => 'Pekerjaan Uji',
                'progress_status' => OrderWorkshop::PROGRESS_MENUNGGU_JADWAL,
            ])
            ->assertRedirect();

        $order = Order::query()->where('nomor_order', 'BENGKEL-INPUT-001')->firstOrFail();
        $this->assertSame('NOTIF-001', $order->notifikasi);
        $this->assertDatabaseHas('order_workshops', ['order_id' => $order->id]);
        $this->assertDatabaseHas('bengkel_tasks', ['order_id' => $order->id]);
        $this->assertStringNotContainsString('MANUAL-BENGKEL-', $order->nomor_order);

        $this->actingAs($admin)
            ->get(route('admin.bengkel-tasks.index'))
            ->assertOk()
            ->assertSee('BENGKEL-INPUT-001')
            ->assertDontSee('@empty', false)
            ->assertDontSee('@include', false);
    }

    public function test_sementara_proses_does_not_require_readiness(): void
    {
        $admin = $this->superAdmin();
        [$order, $task] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_MENUNGGU_JADWAL);

        $this->actingAs($admin)
            ->patch(route('admin.bengkel-tasks.start', $task))
            ->assertSessionDoesntHaveErrors();

        $order->orderWorkshop()->update([
            'preparation_status' => OrderWorkshop::PREPARATION_COMPLETED,
        ]);

        $this->assertDatabaseHas('order_workshops', [
            'order_id' => $order->id,
            'progress_status' => OrderWorkshop::PROGRESS_IN_PROGRESS,
        ]);
    }

    public function test_preparation_status_can_be_saved_incrementally(): void
    {
        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_IN_PROGRESS);

        $this->actingAs($admin)
            ->patchJson(route('admin.orders.workshop.update', $order), [
                'preparation_status' => OrderWorkshop::PREPARATION_WAITING_MATERIAL,
            ])
            ->assertOk();

        $this->assertDatabaseHas('order_workshops', [
            'order_id' => $order->id,
            'preparation_status' => OrderWorkshop::PREPARATION_WAITING_MATERIAL,
        ]);

        $this->actingAs($admin)
            ->patchJson(route('admin.orders.workshop.update', $order), [
                'preparation_status' => OrderWorkshop::PREPARATION_COMPLETED,
            ])
            ->assertOk();

        $this->assertDatabaseHas('order_workshops', [
            'order_id' => $order->id,
            'preparation_status' => OrderWorkshop::PREPARATION_COMPLETED,
            'progress_status' => OrderWorkshop::PROGRESS_IN_PROGRESS,
        ]);
    }

    public function test_qc_draft_has_no_signatures_and_real_queues_render(): void
    {
        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_QUALITY_CONTROL, true);

        $this->actingAs($admin)
            ->post(route('admin.orders.workshop.quality-control.store', $order), [
                'status' => QualityControlReport::STATUS_DRAFT,
                'report_date' => now()->toDateString(),
            ])
            ->assertRedirect();

        $report = $order->qualityControlReports()->firstOrFail();
        $this->assertSame(0, $report->signatures()->count());

        $this->actingAs($admin)
            ->get(route('admin.workshop-quality-control.index', ['status' => '']))
            ->assertOk()
            ->assertSee($order->nomor_order)
            ->assertSee('Dalam Pemeriksaan');
    }

    public function test_fabrication_qc_accepts_pdf_for_both_attachment_fields(): void
    {
        Storage::fake('public');

        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_QUALITY_CONTROL, true);

        $this->actingAs($admin)
            ->post(route('admin.orders.workshop.quality-control.store', $order), [
                'status' => QualityControlReport::STATUS_DRAFT,
                'report_date' => now()->toDateString(),
                'fabrication_before' => [UploadedFile::fake()->createWithContent('gambar-teknik.pdf', $this->pdfOutput('Gambar teknik', 2))],
                'fabrication_after' => [UploadedFile::fake()->createWithContent('bukti-qc.pdf', $this->pdfOutput('Bukti QC', 2))],
            ])
            ->assertSessionDoesntHaveErrors()
            ->assertRedirect();

        $report = $order->qualityControlReports()->firstOrFail();
        $files = $report->files()->orderBy('category')->get();

        $this->assertCount(2, $files);
        $this->assertSame(['fabrication_after', 'fabrication_before'], $files->pluck('category')->all());
        $this->assertTrue($files->every(fn ($file): bool => $file->isPdf()));

        foreach ($files as $file) {
            Storage::disk('public')->assertExists($file->file_path);

            $this->actingAs($admin)
                ->get(route('admin.quality-control.files.preview', [$report, $file]))
                ->assertOk();
        }

        $this->actingAs($admin)
            ->get(route('admin.orders.workshop.quality-control.edit', [$order, $report]))
            ->assertOk()
            ->assertSee('Buka PDF');

        $pdfResponse = $this->actingAs($admin)
            ->get(route('admin.orders.workshop.quality-control.pdf', [$order, $report]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $pdfOutput = $pdfResponse->getContent();
        $this->assertIsString($pdfOutput);
        $this->assertSame(5, $this->pdfPageCount($pdfOutput));
    }

    public function test_refurbish_qc_still_rejects_pdf_in_photo_fields(): void
    {
        Storage::fake('public');

        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_QUALITY_CONTROL, true);
        $order->update(['catatan' => 'Regu Bengkel (Refurbish)']);

        $this->actingAs($admin)
            ->post(route('admin.orders.workshop.quality-control.store', $order), [
                'status' => QualityControlReport::STATUS_DRAFT,
                'report_date' => now()->toDateString(),
                'refurbish_repair' => [UploadedFile::fake()->createWithContent('repair.pdf', "%PDF-1.4\nrepair")],
            ])
            ->assertSessionHasErrors('refurbish_repair.0');

        $this->assertDatabaseMissing('quality_control_reports', ['order_id' => $order->id]);
    }

    public function test_qc_progress_counts_maker_workshop_and_user_stages(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('quality-control-maker-signatures/qc-maker.png', 'signature');

        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_QUALITY_CONTROL, true);
        $report = QualityControlReport::create([
            'order_id' => $order->id,
            'type' => QualityControlReport::TYPE_FABRICATION,
            'report_no' => 'QC-3-STAGE',
            'report_date' => now()->toDateString(),
            'status' => QualityControlReport::STATUS_SUBMITTED,
            'payload' => ['signature' => [
                'signature_data' => 'quality-control-maker-signatures/qc-maker.png',
                'signer_name' => $admin->name,
                'signed_at' => now()->toDateString(),
            ]],
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
        $report->signatures()->createMany([
            ['step_order' => 1, 'role_key' => QualityControlSignature::ROLE_WORKSHOP_MANAGER, 'role_label' => 'Manager Workshop', 'signer_user_id' => $admin->id, 'status' => QualityControlSignature::STATUS_PENDING],
            ['step_order' => 2, 'role_key' => QualityControlSignature::ROLE_USER_MANAGER, 'role_label' => 'Manager User', 'signer_user_id' => $admin->id, 'status' => QualityControlSignature::STATUS_LOCKED],
        ]);

        $this->assertSame(3, $report->fresh('signatures')->approvalStepCount());
        $this->assertSame(1, $report->fresh('signatures')->approvalSignedCount());
        $this->assertSame(33, $report->fresh('signatures')->approvalProgressPercent());

        $report->signatures()->where('role_key', QualityControlSignature::ROLE_WORKSHOP_MANAGER)->update([
            'status' => QualityControlSignature::STATUS_SIGNED,
            'signed_at' => now(),
        ]);
        $this->assertSame(2, $report->fresh('signatures')->approvalSignedCount());

        $report->signatures()->where('role_key', QualityControlSignature::ROLE_USER_MANAGER)->update([
            'status' => QualityControlSignature::STATUS_SIGNED,
            'signed_at' => now(),
        ]);
        $completed = $report->fresh('signatures');
        $this->assertSame(3, $completed->approvalSignedCount());
        $this->assertTrue($completed->approvalCompleted());
    }

    public function test_qc_submit_without_maker_signature_is_rejected(): void
    {
        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_QUALITY_CONTROL, true);

        $this->actingAs($admin)
            ->post(route('admin.orders.workshop.quality-control.store', $order), [
                'intent' => 'submit',
                'report_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('signature.signature_data');

        $this->assertDatabaseCount('quality_control_reports', 0);
    }

    public function test_non_critical_done_order_enters_real_handover_queue(): void
    {
        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_DONE, true);

        $this->actingAs($admin)
            ->get(route('admin.workshop-handover.index'))
            ->assertOk()
            ->assertSee($order->nomor_order)
            ->assertSee('Non-Critical')
            ->assertSee('Menunggu Bukti Serah Terima')
            ->assertDontSee('MANUAL-BENGKEL-000206');
    }

    public function test_handover_is_sent_to_the_pic_user_account_selected_by_email(): void
    {
        Storage::fake('local');
        Notification::fake();

        $admin = $this->superAdmin();
        $picUser = User::factory()->create([
            'name' => 'Pak Liem',
            'email' => 'pak.liem@example.com',
            'role' => User::ROLE_USER,
        ]);
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_DONE, true);
        $order->orderWorkshop()->update(['pic_user' => 'Pak Liem']);

        $this->actingAs($admin)
            ->post(route('admin.workshop-handover.process', $order), [
                'pic_user_name' => 'Pak Liem',
                'pic_user_email' => 'PAK.LIEM@example.com',
                'photos' => [UploadedFile::fake()->image('bukti.jpg')],
                'admin_signature_data' => 'data:image/png;base64,'.base64_encode(str_repeat('signature', 20)),
            ])
            ->assertSessionHasNoErrors();

        $handover = WorkshopHandover::query()->whereBelongsTo($order)->firstOrFail();

        $this->assertSame($picUser->id, $handover->recipient_user_id);
        $this->assertSame($picUser->name, $handover->recipient_name_snapshot);
        $this->assertSame('PIC User', $handover->recipient_position_snapshot);
        $this->assertSame(User::ROLE_USER, $picUser->fresh()->role);
    }

    public function test_handover_creates_approval_account_when_pic_user_email_is_new(): void
    {
        Storage::fake('local');
        Notification::fake();

        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_DONE, true);

        $this->actingAs($admin)
            ->post(route('admin.workshop-handover.process', $order), [
                'pic_user_name' => 'Pak Liem',
                'pic_user_email' => 'PAK.LIEM@example.com',
                'photos' => [UploadedFile::fake()->image('bukti.jpg')],
                'admin_signature_data' => 'data:image/png;base64,'.base64_encode(str_repeat('signature', 20)),
            ])
            ->assertSessionHasNoErrors();

        $picUser = User::query()->where('email', 'pak.liem@example.com')->firstOrFail();
        $handover = WorkshopHandover::query()->whereBelongsTo($order)->firstOrFail();

        $this->assertSame('Pak Liem', $picUser->name);
        $this->assertSame(User::ROLE_APPROVER, $picUser->role);
        $this->assertTrue(Hash::check('bengkelmesin123', $picUser->password));
        $this->assertSame($picUser->id, $handover->recipient_user_id);
        $this->assertSame('PIC User', $handover->recipient_position_snapshot);
        $this->assertSame('Pak Liem', $order->orderWorkshop()->value('pic_user'));
    }

    public function test_completed_legacy_order_skips_readiness_queue_and_enters_handover(): void
    {
        $admin = $this->superAdmin();
        [$completedOrder] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_DONE);
        [$activeOrder] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_IN_PROGRESS);

        $incompleteOrderIds = app(WorkshopReadiness::class)
            ->applyIncomplete(Order::query()->whereKey([$completedOrder->id, $activeOrder->id]))
            ->pluck('id');

        $this->assertFalse($incompleteOrderIds->contains($completedOrder->id));
        $this->assertTrue($incompleteOrderIds->contains($activeOrder->id));

        $handoverOrderIds = app(WorkshopHandoverQueue::class)
            ->query()
            ->whereKey([$completedOrder->id, $activeOrder->id])
            ->pluck('id');

        $this->assertTrue($handoverOrderIds->contains($completedOrder->id));
        $this->assertFalse($handoverOrderIds->contains($activeOrder->id));

        $this->actingAs($admin)
            ->get(route('admin.orders.workshop.index'))
            ->assertOk()
            ->assertSee('Perlu Tindakan')
            ->assertSee('Riwayat')
            ->assertDontSee($completedOrder->nomor_order)
            ->assertSee($activeOrder->nomor_order);

        $this->actingAs($admin)
            ->get(route('admin.orders.workshop.index', [
                'tab' => 'history',
            ]))
            ->assertOk()
            ->assertSee($completedOrder->nomor_order)
            ->assertDontSee($activeOrder->nomor_order);
    }

    public function test_marked_legacy_order_leaves_handover_queue_without_creating_handover(): void
    {
        $admin = $this->superAdmin();
        [$order] = $this->workshopOrder($admin, OrderWorkshop::PROGRESS_DONE);

        $order->orderWorkshop->forceFill(['legacy_completed_at' => now()])->save();
        $order->refresh()->load('orderWorkshop');

        $queue = app(WorkshopHandoverQueue::class);

        $this->assertFalse($queue->query()->whereKey($order->id)->exists());
        $this->assertFalse($queue->isReady($order));
        $this->assertDatabaseMissing('workshop_handovers', ['order_id' => $order->id]);

        $this->actingAs($admin)
            ->get(route('admin.workshop-handover.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee($order->nomor_order)
            ->assertSee('Pelayanan Material')
            ->assertSee('Tanpa dokumen');
    }

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);
    }

    /** @return array{Order, BengkelTask} */
    private function workshopOrder(User $admin, string $progress, bool $ready = false): array
    {
        $order = Order::query()->create([
            'nomor_order' => 'WORKSHOP-'.uniqid(),
            'nama_pekerjaan' => 'Pekerjaan Bengkel Test',
            'unit_kerja' => 'Workshop',
            'seksi' => 'Machine Workshop',
            'deskripsi' => 'Test',
            'prioritas' => Order::PRIORITY_LOW,
            'tanggal_order' => now()->toDateString(),
            'target_selesai' => now()->addDay()->toDateString(),
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
            'catatan' => 'Regu Fabrikasi',
            'created_by' => $admin->id,
        ]);
        $order->orderWorkshop()->create([
            'progress_status' => $progress,
            'preparation_status' => $ready ? OrderWorkshop::PREPARATION_COMPLETED : null,
        ]);
        $task = BengkelTask::query()->create([
            'order_id' => $order->id,
            'job_name' => $order->nama_pekerjaan,
            'progress_status' => $progress,
            'is_completed' => $progress === OrderWorkshop::PROGRESS_DONE,
        ]);

        return [$order->fresh('orderWorkshop'), $task];
    }

    private function pdfOutput(string $text, int $pageCount = 1): string
    {
        $pdf = new \FPDF;

        for ($page = 1; $page <= $pageCount; $page++) {
            $pdf->AddPage();
            $pdf->SetFont('Arial', '', 12);
            $pdf->Cell(0, 10, $text.' '.$page);
        }

        return $pdf->Output('S');
    }

    private function pdfPageCount(string $pdfOutput): int
    {
        $temporaryFile = tempnam(sys_get_temp_dir(), 'woms-qc-test-');
        $this->assertNotFalse($temporaryFile);

        try {
            file_put_contents($temporaryFile, $pdfOutput);

            return (new \setasign\Fpdi\Fpdi)->setSourceFile($temporaryFile);
        } finally {
            if (is_string($temporaryFile) && is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
    }
}
