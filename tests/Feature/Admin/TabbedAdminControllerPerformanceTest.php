<?php

namespace Tests\Feature\Admin;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\Garansi;
use App\Models\LhppBast;
use App\Models\Order;
use App\Models\OrderWorkshop;
use App\Models\QualityControlReport;
use App\Models\QualityControlSignature;
use App\Models\User;
use App\Models\WorkshopHandover;
use App\Support\BastIndexTabs;
use App\Support\HppIndexTabs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TabbedAdminControllerPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_workshop_handover_controller_lazy_loads_active_tab_while_preserving_counts(): void
    {
        $admin = $this->superAdmin();
        $recipient = User::factory()->create(['role' => User::ROLE_USER]);

        // 1 Waiting order (ready for handover: completed progress, non-critical, no handover)
        $waitingOrder = $this->createOrder([
            'nomor_order' => '3000900001',
            'nama_pekerjaan' => 'Fabrikasi Bracket Waiting',
            'unit_kerja' => 'Unit Produksi',
            'seksi' => 'Seksi Mesin',
            'tanggal_order' => '2026-12-01',
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
        ]);
        OrderWorkshop::query()->create([
            'order_id' => $waitingOrder->id,
            'progress_status' => OrderWorkshop::PROGRESS_DONE,
        ]);

        // 1 History order (completed handover)
        $historyOrder = $this->createOrder([
            'nomor_order' => '3000900002',
            'nama_pekerjaan' => 'Fabrikasi Chute History',
            'unit_kerja' => 'Unit Packer',
            'seksi' => 'Seksi Packer',
            'tanggal_order' => '2026-12-02',
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
        ]);
        OrderWorkshop::query()->create([
            'order_id' => $historyOrder->id,
            'progress_status' => OrderWorkshop::PROGRESS_DONE,
        ]);
        WorkshopHandover::query()->create([
            'order_id' => $historyOrder->id,
            'document_no' => 'ST-2026-0001',
            'order_no_snapshot' => $historyOrder->nomor_order,
            'job_name_snapshot' => $historyOrder->nama_pekerjaan,
            'unit_snapshot' => $historyOrder->unit_kerja,
            'section_snapshot' => $historyOrder->seksi,
            'path' => WorkshopHandover::PATH_NON_CRITICAL,
            'status' => WorkshopHandover::STATUS_COMPLETED,
            'admin_user_id' => $admin->id,
            'admin_name_snapshot' => $admin->name,
            'admin_position_snapshot' => 'Admin Workshop',
            'admin_signature_path' => 'signatures/admin-handover.png',
            'admin_signed_at' => now(),
            'recipient_user_id' => $recipient->id,
            'recipient_name_snapshot' => $recipient->name,
            'recipient_position_snapshot' => 'PIC User',
            'photo_paths' => ['handovers/photo-1.jpg'],
            'handed_over_at' => now(),
        ]);

        // Tab waiting: loads waiting items only, history paginator is empty, counts accurate
        $waitingRes = $this->actingAs($admin)
            ->get(route('admin.workshop-handover.index', ['tab' => 'waiting']))
            ->assertOk()
            ->assertSee('3000900001')
            ->assertDontSee('3000900002');

        $this->assertSame(1, $waitingRes->viewData('waitingCount'));
        $this->assertSame(1, $waitingRes->viewData('historyCount'));
        $this->assertSame(1, $waitingRes->viewData('waiting')->total());
        $this->assertSame(0, $waitingRes->viewData('history')->total());

        // Tab history: loads history items only, waiting paginator is empty, counts accurate
        $historyRes = $this->actingAs($admin)
            ->get(route('admin.workshop-handover.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('3000900002')
            ->assertDontSee('3000900001');

        $this->assertSame(1, $historyRes->viewData('waitingCount'));
        $this->assertSame(1, $historyRes->viewData('historyCount'));
        $this->assertSame(0, $historyRes->viewData('waiting')->total());
        $this->assertSame(1, $historyRes->viewData('history')->total());
    }

    public function test_workshop_quality_control_controller_keeps_counts_and_skips_reassignment_users_on_history(): void
    {
        $admin = $this->superAdmin();
        $workshopMgr = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'Mgr Workshop QC']);
        $userMgr = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'Mgr User QC']);

        // Action order (no QC report yet)
        $actionOrder = $this->createOrder([
            'nomor_order' => '3000910001',
            'nama_pekerjaan' => 'QC Action Order',
            'unit_kerja' => 'Unit A',
            'tanggal_order' => '2026-12-01',
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
        ]);
        OrderWorkshop::query()->create([
            'order_id' => $actionOrder->id,
            'progress_status' => OrderWorkshop::PROGRESS_QUALITY_CONTROL,
        ]);

        // Process order (submitted QC report with valid maker + 1 pending valid token + 1 locked)
        $processOrder = $this->createOrder([
            'nomor_order' => '3000910002',
            'nama_pekerjaan' => 'QC Process Order',
            'unit_kerja' => 'Unit B',
            'tanggal_order' => '2026-12-02',
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
        ]);
        OrderWorkshop::query()->create([
            'order_id' => $processOrder->id,
            'progress_status' => OrderWorkshop::PROGRESS_QUALITY_CONTROL,
        ]);
        $processReport = QualityControlReport::query()->create([
            'order_id' => $processOrder->id,
            'report_no' => 'QC-TEST-001',
            'type' => QualityControlReport::TYPE_FABRICATION,
            'status' => QualityControlReport::STATUS_SUBMITTED,
            'report_date' => '2026-12-02',
            'payload' => [
                'signature' => [
                    'signer_name' => 'Admin QC',
                    'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
                    'signed_at' => now()->toDateTimeString(),
                ],
            ],
        ]);
        QualityControlSignature::query()->create([
            'quality_control_report_id' => $processReport->id,
            'step_order' => 1,
            'role_key' => QualityControlSignature::ROLE_WORKSHOP_MANAGER,
            'role_label' => 'Manager Workshop',
            'signer_user_id' => $workshopMgr->id,
            'signer_name' => $workshopMgr->name,
            'status' => QualityControlSignature::STATUS_PENDING,
            'token_hash' => hash('sha256', 'valid-token-qc-1'),
            'token_encrypted' => 'valid-token-qc-1',
            'token_expires_at' => now()->addDays(5),
        ]);
        QualityControlSignature::query()->create([
            'quality_control_report_id' => $processReport->id,
            'step_order' => 2,
            'role_key' => QualityControlSignature::ROLE_USER_MANAGER,
            'role_label' => 'Manager User',
            'signer_user_id' => $userMgr->id,
            'signer_name' => $userMgr->name,
            'status' => QualityControlSignature::STATUS_LOCKED,
        ]);

        // History order (submitted QC report with all signatures signed)
        $historyOrder = $this->createOrder([
            'nomor_order' => '3000910003',
            'nama_pekerjaan' => 'QC History Refurbish',
            'unit_kerja' => 'Unit C',
            'tanggal_order' => '2026-12-03',
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
        ]);
        OrderWorkshop::query()->create([
            'order_id' => $historyOrder->id,
            'progress_status' => OrderWorkshop::PROGRESS_QUALITY_CONTROL,
        ]);
        $historyReport = QualityControlReport::query()->create([
            'order_id' => $historyOrder->id,
            'report_no' => 'QC-TEST-002',
            'type' => QualityControlReport::TYPE_REFURBISH,
            'status' => QualityControlReport::STATUS_SUBMITTED,
            'report_date' => '2026-12-03',
            'payload' => [
                'signature' => [
                    'signer_name' => 'Admin QC',
                    'signature_data' => 'data:image/png;base64,iVBORw0KGgo=',
                    'signed_at' => now()->toDateTimeString(),
                ],
            ],
        ]);
        QualityControlSignature::query()->create([
            'quality_control_report_id' => $historyReport->id,
            'step_order' => 1,
            'role_key' => QualityControlSignature::ROLE_WORKSHOP_MANAGER,
            'role_label' => 'Manager Workshop',
            'signer_user_id' => $workshopMgr->id,
            'signer_name' => $workshopMgr->name,
            'status' => QualityControlSignature::STATUS_SIGNED,
            'signed_at' => now(),
        ]);
        QualityControlSignature::query()->create([
            'quality_control_report_id' => $historyReport->id,
            'step_order' => 2,
            'role_key' => QualityControlSignature::ROLE_USER_MANAGER,
            'role_label' => 'Manager User',
            'signer_user_id' => $userMgr->id,
            'signer_name' => $userMgr->name,
            'status' => QualityControlSignature::STATUS_SIGNED,
            'signed_at' => now(),
        ]);

        // Unfiltered 1-pass check across all 3 tabs
        $actionRes = $this->actingAs($admin)
            ->get(route('admin.workshop-quality-control.index', ['tab' => 'action']))
            ->assertOk()
            ->assertSee('3000910001');
        $this->assertSame(['action' => 1, 'process' => 1, 'history' => 1], $actionRes->viewData('tabCounts'));
        $this->assertGreaterThan(0, $actionRes->viewData('approvalReassignmentUsers')->count());

        $processRes = $this->actingAs($admin)
            ->get(route('admin.workshop-quality-control.index', ['tab' => 'process']))
            ->assertOk()
            ->assertSee('3000910002');
        $this->assertSame(['action' => 1, 'process' => 1, 'history' => 1], $processRes->viewData('tabCounts'));
        $this->assertGreaterThan(0, $processRes->viewData('approvalReassignmentUsers')->count());

        $historyRes = $this->actingAs($admin)
            ->get(route('admin.workshop-quality-control.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('3000910003');
        $this->assertSame(['action' => 1, 'process' => 1, 'history' => 1], $historyRes->viewData('tabCounts'));
        $this->assertCount(0, $historyRes->viewData('approvalReassignmentUsers'));

        // Filtered check (search + type): filtered table matches, global tabCounts still 1/1/1
        $filteredRes = $this->actingAs($admin)
            ->get(route('admin.workshop-quality-control.index', ['tab' => 'history', 'search' => 'Refurbish', 'type' => QualityControlReport::TYPE_REFURBISH]))
            ->assertOk()
            ->assertSee('3000910003');
        $this->assertSame(['action' => 1, 'process' => 1, 'history' => 1], $filteredRes->viewData('tabCounts'));
        $this->assertSame(1, $filteredRes->viewData('orders')->total());
    }

    public function test_lpj_ppl_po_options_returns_distinct_sorted_non_empty_values(): void
    {
        $admin = $this->superAdmin();

        foreach (['PO-2026-002', 'PO-2026-001', 'PO-2026-002', '   ', null] as $idx => $po) {
            $order = $this->createOrder([
                'nomor_order' => '17099000'.$idx,
                'nama_pekerjaan' => 'Job LPJ '.$idx,
                'tanggal_order' => '2026-12-01',
                'catatan_status' => OrderUserNoteStatus::ApprovedJasa->value,
            ]);
            $bast = LhppBast::query()->create([
                'order_id' => $order->id,
                'nomor_order' => $order->nomor_order,
                'termin_type' => 'termin_1',
                'approval_status' => LhppBast::APPROVAL_APPROVED,
                'quality_control_status' => 'approved',
                'purchase_order_number' => $po,
                'deskripsi_pekerjaan' => $order->nama_pekerjaan,
                'unit_kerja' => $order->unit_kerja,
                'seksi' => $order->seksi,
                'tanggal_bast' => '2026-12-05',
                'tanggal_mulai_pekerjaan' => '2026-12-01',
                'tanggal_selesai_pekerjaan' => '2026-12-05',
                'total_aktual_biaya' => '1000000.00',
                'termin1_status' => 'belum',
                'termin2_status' => 'belum',
                'created_by' => $admin->id,
            ]);
            Garansi::query()->create([
                'order_id' => $order->id,
                'lhpp_bast_id' => $bast->id,
                'garansi_months' => 0,
                'start_date' => '2026-12-05',
                'created_by' => $admin->id,
            ]);
        }

        $res = $this->actingAs($admin)
            ->get(route('admin.lpj.index'))
            ->assertOk();

        $this->assertSame(['PO-2026-001', 'PO-2026-002'], $res->viewData('poOptions')->values()->all());
    }

    public function test_user_panel_summary_counts_groups_roles_with_zero_defaults(): void
    {
        $admin = $this->superAdmin();
        User::factory()->count(2)->create(['role' => User::ROLE_USER]);
        User::factory()->create(['role' => User::ROLE_PKM]);

        $res = $this->actingAs($admin)
            ->get(route('admin.user-panel.index'))
            ->assertOk();

        $summaryCounts = $res->viewData('summaryCounts')->all();
        $this->assertSame(1, $summaryCounts[User::ROLE_ADMIN]);
        $this->assertSame(2, $summaryCounts[User::ROLE_USER]);
        $this->assertSame(1, $summaryCounts[User::ROLE_PKM]);
        $this->assertSame(0, $summaryCounts[User::ROLE_APPROVER]);
        $this->assertSame(0, $summaryCounts[User::ROLE_INSPECTOR]);
    }

    public function test_hpp_bast_and_workshop_order_controllers_skip_reassignment_users_on_completed_tabs(): void
    {
        $admin = $this->superAdmin();

        $hppApproved = $this->actingAs($admin)
            ->get(route('admin.hpp.index', ['tab' => HppIndexTabs::APPROVED]))
            ->assertOk();
        $this->assertCount(0, $hppApproved->viewData('approvalReassignmentUsers'));

        $hppHistory = $this->actingAs($admin)
            ->get(route('admin.hpp.index', ['tab' => HppIndexTabs::HISTORY]))
            ->assertOk();
        $this->assertCount(0, $hppHistory->viewData('approvalReassignmentUsers'));

        $hppInApproval = $this->actingAs($admin)
            ->get(route('admin.hpp.index', ['tab' => HppIndexTabs::IN_APPROVAL]))
            ->assertOk();
        $this->assertGreaterThan(0, $hppInApproval->viewData('approvalReassignmentUsers')->count());

        $bastApproved = $this->actingAs($admin)
            ->get(route('admin.lhpp.index', ['tab' => BastIndexTabs::TAB_APPROVED]))
            ->assertOk();
        $this->assertCount(0, $bastApproved->viewData('approvalReassignmentUsers'));

        $bastHistory = $this->actingAs($admin)
            ->get(route('admin.lhpp.index', ['tab' => BastIndexTabs::TAB_HISTORY]))
            ->assertOk();
        $this->assertCount(0, $bastHistory->viewData('approvalReassignmentUsers'));

        $bastInProgress = $this->actingAs($admin)
            ->get(route('admin.lhpp.index', ['tab' => BastIndexTabs::TAB_IN_PROGRESS]))
            ->assertOk();
        $this->assertGreaterThan(0, $bastInProgress->viewData('approvalReassignmentUsers')->count());

        $workshopHistory = $this->actingAs($admin)
            ->get(route('admin.orders.workshop.index', ['tab' => 'history']))
            ->assertOk();
        $this->assertCount(0, $workshopHistory->viewData('approvalReassignmentUsers'));

        $workshopAction = $this->actingAs($admin)
            ->get(route('admin.orders.workshop.index', ['tab' => 'action']))
            ->assertOk();
        $this->assertGreaterThan(0, $workshopAction->viewData('approvalReassignmentUsers')->count());
    }

    private function createOrder(array $overrides = []): Order
    {
        $nomor = (string) ($overrides['nomor_order'] ?? '3000999001');

        return Order::query()->create(array_merge([
            'nomor_order' => $nomor,
            'notifikasi' => 'NOTIF-'.$nomor,
            'nama_pekerjaan' => 'Pekerjaan Uji',
            'deskripsi' => 'Deskripsi pekerjaan uji',
            'unit_kerja' => 'Unit Kerja Uji',
            'seksi' => 'Seksi Uji',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => '2026-12-01',
            'target_selesai' => '2026-12-10',
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
        ], $overrides));
    }

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);
    }
}
