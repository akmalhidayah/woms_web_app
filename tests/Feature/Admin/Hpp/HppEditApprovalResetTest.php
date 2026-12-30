<?php

namespace Tests\Feature\Admin\Hpp;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\ApprovalSignatureRollback;
use App\Models\BudgetVerification;
use App\Models\Department;
use App\Models\Hpp;
use App\Models\HppApprovalSetting;
use App\Models\HppSignature;
use App\Models\LhppBast;
use App\Models\Order;
use App\Models\OrderScopeOfWork;
use App\Models\OutlineAgreement;
use App\Models\PurchaseOrder;
use App\Models\UnitWork;
use App\Models\UnitWorkSection;
use App\Models\User;
use App\Support\HppApprovalFlow;
use App\Support\HppApprovalSignatureBuilder;
use App\Support\HppIndexTabs;
use App\Support\PrivateDocumentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HppEditApprovalResetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private OutlineAgreement $outlineAgreement;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');

        $this->admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        $this->outlineAgreement = $this->createApprovalStructureAndOutlineAgreement($this->admin);
    }

    public function test_in_review_hpp_edit_page_shows_warning_banner_and_confirmation_modal_and_resets_approval_on_confirm(): void
    {
        $order = $this->makeEligibleOrder('ORD-EDIT-REV-001');
        $hpp = $this->createSubmittedHppWithSignatures($order, 200000000, '007/HPP/25.10/12-2026');

        $firstSig = $hpp->signatures()->where('step_order', 1)->firstOrFail();
        $secondSig = $hpp->signatures()->where('step_order', 2)->firstOrFail();
        $oldFirstToken = $firstSig->token;

        $oldSigImagePath = 'signatures/hpp/old-step-1.png';
        Storage::disk('local')->put($oldSigImagePath, 'fake-png-bytes');

        $firstSig->update([
            'status' => HppSignature::STATUS_SIGNED,
            'signer_name_snapshot' => 'Requester Manager Snapshot',
            'signer_position_snapshot' => 'Manager of Maintenance',
            'signed_at' => now(),
            'signature_data' => $oldSigImagePath,
        ]);
        $secondSig->update([
            'status' => HppSignature::STATUS_PENDING,
            'token' => 'old-step-2-token',
            'token_hash' => hash('sha256', 'old-step-2-token'),
            'token_expires_at' => now()->addDays(14),
        ]);

        $oldSignatureIds = $hpp->signatures()->orderBy('step_order')->pluck('id')->all();

        $this->actingAs($this->admin)
            ->get(route('admin.hpp.edit.by-id', $hpp))
            ->assertOk()
            ->assertSee('Perhatian: HPP Sudah Masuk Proses Approval')
            ->assertSee('Konfirmasi Mulai Ulang Approval HPP')
            ->assertSee('confirm_restart_approval')
            ->assertSee('Requester Manager Snapshot');

        $this->actingAs($this->admin)
            ->get(route('admin.hpp.index', ['tab' => HppIndexTabs::IN_APPROVAL]))
            ->assertOk()
            ->assertSee(route('admin.hpp.edit.by-id', $hpp));

        $this->actingAs($this->admin)
            ->put(route('admin.hpp.update', $hpp), $this->hppPayload($order, [
                'action' => 'submit',
                'confirm_restart_approval' => '1',
                'revision_reason' => 'Revisi volume material sesuai cek lapangan.',
                'harga_satuan' => [0 => [180000000]],
            ]))
            ->assertRedirect(route('admin.hpp.index'))
            ->assertSessionHas('status', 'HPP untuk order ORD-EDIT-REV-001 berhasil diperbarui. Tanda tangan lama dibatalkan dan approval dimulai ulang dari Step 1.');

        $hpp->refresh()->load('signatures');

        $this->assertSame('007/HPP/25.10/12-2026', $hpp->document_no);
        $this->assertSame(Hpp::STATUS_IN_REVIEW, $hpp->status);
        $this->assertSame(180000000.0, (float) $hpp->total_keseluruhan);
        $this->assertSame(0, $hpp->approvalSignedCount());
        $this->assertGreaterThan(0, $hpp->signatures->count());

        $newFirstSig = $hpp->signatures->firstWhere('step_order', 1);
        $this->assertNotNull($newFirstSig);
        $this->assertSame(HppSignature::STATUS_PENDING, $newFirstSig->status);
        $this->assertNotSame($oldFirstToken, $newFirstSig->token);
        $this->assertTrue(
            $hpp->signatures->where('step_order', '>', 1)->every(
                fn (HppSignature $sig): bool => $sig->status === HppSignature::STATUS_LOCKED
            )
        );

        $this->assertFalse(PrivateDocumentStorage::exists($oldSigImagePath));

        $audit = ApprovalSignatureRollback::query()
            ->where('document_type', 'hpp')
            ->where('document_id', $hpp->id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($this->admin->id, $audit->rollback_by);
        $this->assertSame('Revisi volume material sesuai cek lapangan.', $audit->rollback_reason);
        $this->assertSame($firstSig->id, $audit->signature_id);
        $this->assertSame($oldSignatureIds, $audit->affected_signature_ids);
        $this->assertCount(count($oldSignatureIds), $audit->previous_payload);
    }

    public function test_in_review_hpp_without_confirmation_is_rejected_and_preserves_existing_signatures(): void
    {
        $order = $this->makeEligibleOrder('ORD-NO-CONFIRM-001');
        $hpp = $this->createSubmittedHppWithSignatures($order, 150000000, '008/HPP/25.10/12-2026');
        $originalSignatureIds = $hpp->signatures()->orderBy('step_order')->pluck('id')->all();

        $this->actingAs($this->admin)
            ->from(route('admin.hpp.edit.by-id', $hpp))
            ->put(route('admin.hpp.update', $hpp), $this->hppPayload($order, [
                'action' => 'submit',
                'harga_satuan' => [0 => [175000000]],
            ]))
            ->assertRedirect(route('admin.hpp.edit.by-id', $hpp))
            ->assertSessionHasErrors('confirm_restart_approval');

        $hpp->refresh();
        $this->assertSame(150000000.0, (float) $hpp->total_keseluruhan);
        $this->assertSame($originalSignatureIds, $hpp->signatures()->orderBy('step_order')->pluck('id')->all());
        $this->assertDatabaseCount('approval_signature_rollbacks', 0);
    }

    public function test_approved_hpp_without_downstream_can_be_pulled_to_draft_or_resubmitted_and_cleans_up_files(): void
    {
        $order = $this->makeEligibleOrder('ORD-APPROVED-EDIT-001');
        $hpp = $this->createSubmittedHppWithSignatures($order, 300000000, '009/HPP/25.10/12-2026');

        $diropsPdfPath = 'hpp/dirops-signed/ORD-APPROVED-EDIT-001/dirops-signed-old.pdf';
        $sigImagePath = 'signatures/hpp/approved-step-1.png';
        Storage::disk('local')->put($diropsPdfPath, '%PDF-1.4 fake');
        Storage::disk('local')->put($sigImagePath, 'fake-png');

        $hpp->signatures()->each(function (HppSignature $signature) use ($diropsPdfPath, $sigImagePath): void {
            $signature->update([
                'status' => HppSignature::STATUS_SIGNED,
                'signer_name_snapshot' => 'Signed Approver '.$signature->step_order,
                'signer_position_snapshot' => $signature->role_label,
                'signed_at' => now(),
                'signature_data' => $signature->step_order === 1 ? $sigImagePath : null,
                'signed_document_path' => $signature->role_key === 'dirops' ? $diropsPdfPath : null,
            ]);
        });
        $hpp->update(['status' => Hpp::STATUS_APPROVED]);

        $this->assertTrue($hpp->fresh()->isEditable());

        $this->actingAs($this->admin)
            ->get(route('admin.hpp.index', ['tab' => HppIndexTabs::APPROVED]))
            ->assertOk()
            ->assertSee(route('admin.hpp.edit.by-id', $hpp));

        $this->actingAs($this->admin)
            ->put(route('admin.hpp.update', $hpp), $this->hppPayload($order, [
                'action' => 'draft',
                'confirm_restart_approval' => '1',
                'harga_satuan' => [0 => [120000000]],
            ]))
            ->assertRedirect(route('admin.hpp.index'))
            ->assertSessionHas('status', 'HPP untuk order ORD-APPROVED-EDIT-001 berhasil ditarik kembali ke Draft dan seluruh tanda tangan sebelumnya dibatalkan.');

        $hpp->refresh();
        $this->assertSame(Hpp::STATUS_DRAFT, $hpp->status);
        $this->assertSame(120000000.0, (float) $hpp->total_keseluruhan);
        $this->assertSame('009/HPP/25.10/12-2026', $hpp->document_no);
        $this->assertSame(0, $hpp->signatures()->count());
        $this->assertFalse(PrivateDocumentStorage::exists($diropsPdfPath));
        $this->assertFalse(PrivateDocumentStorage::exists($sigImagePath));

        $this->assertDatabaseHas('approval_signature_rollbacks', [
            'document_type' => 'hpp',
            'document_id' => $hpp->id,
            'rollback_reason' => 'Revisi HPP oleh admin (approval dimulai ulang dari Step 1)',
        ]);

        // Test Update & Submit path on an Approved HPP without downstream
        $secondOrder = $this->makeEligibleOrder('ORD-APPROVED-RESUBMIT-001');
        $secondHpp = $this->createSubmittedHppWithSignatures($secondOrder, 150000000, '019/HPP/25.10/12-2026');
        $secondHpp->signatures()->each(function (HppSignature $signature): void {
            $signature->update([
                'status' => HppSignature::STATUS_SIGNED,
                'signer_name_snapshot' => 'Signed '.$signature->step_order,
                'signer_position_snapshot' => $signature->role_label,
                'signed_at' => now(),
            ]);
        });
        $secondHpp->update(['status' => Hpp::STATUS_APPROVED]);

        $this->actingAs($this->admin)
            ->put(route('admin.hpp.update', $secondHpp), $this->hppPayload($secondOrder, [
                'action' => 'submit',
                'confirm_restart_approval' => '1',
                'revision_reason' => 'Penyesuaian harga satuan setelah review ulang.',
                'harga_satuan' => [0 => [160000000]],
            ]))
            ->assertRedirect(route('admin.hpp.index'))
            ->assertSessionHas('status', 'HPP untuk order ORD-APPROVED-RESUBMIT-001 berhasil diperbarui. Tanda tangan lama dibatalkan dan approval dimulai ulang dari Step 1.');

        $secondHpp->refresh()->load('signatures');
        $this->assertSame(Hpp::STATUS_IN_REVIEW, $secondHpp->status);
        $this->assertSame(160000000.0, (float) $secondHpp->total_keseluruhan);
        $this->assertSame('019/HPP/25.10/12-2026', $secondHpp->document_no);
        $this->assertSame(0, $secondHpp->approvalSignedCount());
        $this->assertSame(HppSignature::STATUS_PENDING, $secondHpp->signatures->firstWhere('step_order', 1)?->status);
    }

    public function test_in_review_hpp_with_zero_signed_steps_shows_unsigned_notice_and_resets_cleanly(): void
    {
        $order = $this->makeEligibleOrder('ORD-ZERO-SIGNED-001');
        $hpp = $this->createSubmittedHppWithSignatures($order, 120000000, '029/HPP/25.10/12-2026');
        $oldFirstToken = $hpp->signatures()->where('step_order', 1)->firstOrFail()->token;

        $this->actingAs($this->admin)
            ->get(route('admin.hpp.edit.by-id', $hpp))
            ->assertOk()
            ->assertSee('belum ada tanda tangan yang masuk');

        $this->actingAs($this->admin)
            ->put(route('admin.hpp.update', $hpp), $this->hppPayload($order, [
                'action' => 'submit',
                'confirm_restart_approval' => '1',
                'harga_satuan' => [0 => [130000000]],
            ]))
            ->assertRedirect(route('admin.hpp.index'));

        $hpp->refresh()->load('signatures');
        $this->assertSame(Hpp::STATUS_IN_REVIEW, $hpp->status);
        $this->assertSame(130000000.0, (float) $hpp->total_keseluruhan);
        $this->assertNotSame($oldFirstToken, $hpp->signatures->firstWhere('step_order', 1)?->token);
        $this->assertDatabaseHas('approval_signature_rollbacks', [
            'document_type' => 'hpp',
            'document_id' => $hpp->id,
        ]);
    }

    public function test_editing_in_review_hpp_across_250m_threshold_recalculates_bucket_and_approval_flow(): void
    {
        $order = $this->makeEligibleOrder('ORD-CROSS-250M-001');
        $hpp = $this->createSubmittedHppWithSignatures($order, 200000000, '010/HPP/25.10/12-2026');

        $this->assertSame('under', $hpp->nilai_hpp_bucket);
        $this->assertNotContains('DIROPS', $hpp->approval_flow);
        $this->assertDatabaseMissing('hpp_signatures', [
            'hpp_id' => $hpp->id,
            'role_key' => 'dirops',
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.hpp.update', $hpp), $this->hppPayload($order, [
                'action' => 'submit',
                'confirm_restart_approval' => '1',
                'harga_satuan' => [0 => [300000000]],
            ]))
            ->assertRedirect(route('admin.hpp.index'));

        $hpp->refresh();

        $this->assertSame(300000000.0, (float) $hpp->total_keseluruhan);
        $this->assertSame('over', $hpp->nilai_hpp_bucket);
        $this->assertSame('FAB-DALAM-OVER250', $hpp->approval_case);
        $this->assertSame('DIROPS', collect($hpp->approval_flow)->last());
        $this->assertDatabaseHas('hpp_signatures', [
            'hpp_id' => $hpp->id,
            'role_key' => 'dirops',
            'status' => HppSignature::STATUS_LOCKED,
        ]);
    }

    public function test_hpp_with_downstream_budget_verification_po_or_bast_is_blocked_with_403(): void
    {
        $downstreamCases = [
            'budget_verification' => function (Order $order, Hpp $hpp): void {
                BudgetVerification::query()->create([
                    'order_id' => $order->id,
                    'hpp_id' => $hpp->id,
                    'status_anggaran' => BudgetVerification::STATUS_AVAILABLE,
                    'kategori_item' => 'jasa',
                    'kategori_biaya' => 'pemeliharaan',
                    'created_by' => $this->admin->id,
                ]);
            },
            'purchase_order' => function (Order $order, Hpp $hpp): void {
                PurchaseOrder::query()->create([
                    'order_id' => $order->id,
                    'hpp_id' => $hpp->id,
                    'purchase_order_number' => 'PO-LOCK-001',
                    'created_by' => $this->admin->id,
                ]);
            },
            'lhpp_bast' => function (Order $order, Hpp $hpp): void {
                LhppBast::query()->create([
                    'order_id' => $order->id,
                    'hpp_id' => $hpp->id,
                    'termin_type' => 'termin_1',
                    'nomor_order' => $order->nomor_order,
                    'deskripsi_pekerjaan' => $order->nama_pekerjaan,
                    'unit_kerja' => $order->unit_kerja,
                    'seksi' => $order->seksi,
                    'tanggal_bast' => now()->toDateString(),
                    'approval_status' => LhppBast::APPROVAL_IN_REVIEW,
                    'quality_control_status' => 'pending',
                    'created_by' => $this->admin->id,
                ]);
            },
        ];

        $counter = 1;
        foreach ($downstreamCases as $caseName => $attachDownstream) {
            $order = $this->makeEligibleOrder('ORD-DOWNSTREAM-00'.$counter);
            $hpp = $this->createSubmittedHppWithSignatures($order, 100000000, sprintf('01%d/HPP/25.10/12-2026', $counter));
            $hpp->update(['status' => Hpp::STATUS_APPROVED]);

            $attachDownstream($order, $hpp);

            $freshHpp = $hpp->fresh();
            $this->assertTrue($freshHpp->hasDownstreamProcess(), $caseName);
            $this->assertFalse($freshHpp->isEditable(), $caseName);

            $loadedHpp = Hpp::query()->with(['budgetVerification', 'purchaseOrder', 'lhppBasts'])->findOrFail($hpp->id);
            $this->assertTrue($loadedHpp->hasDownstreamProcess(), $caseName.' (eager loaded)');
            $this->assertFalse($loadedHpp->isEditable(), $caseName.' (eager loaded)');

            $this->actingAs($this->admin)
                ->get(route('admin.hpp.index', ['tab' => HppIndexTabs::HISTORY]))
                ->assertOk()
                ->assertDontSee(route('admin.hpp.edit.by-id', $hpp));

            $this->actingAs($this->admin)
                ->get(route('admin.hpp.edit.by-id', $hpp))
                ->assertForbidden();

            $this->actingAs($this->admin)
                ->put(route('admin.hpp.update', $hpp), $this->hppPayload($order, [
                    'action' => 'submit',
                    'confirm_restart_approval' => '1',
                ]))
                ->assertForbidden();

            $counter++;
        }
    }

    public function test_pkm_panel_remains_forbidden_for_in_review_and_approved_hpp_without_downstream(): void
    {
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);

        foreach ([Hpp::STATUS_IN_REVIEW, Hpp::STATUS_APPROVED] as $index => $status) {
            $order = $this->makeEligibleOrder('ORD-PKM-LOCK-00'.($index + 1));
            $hpp = $this->createSubmittedHppWithSignatures($order, 100000000, sprintf('02%d/HPP/25.10/12-2026', $index + 1));
            $hpp->update(['status' => $status]);

            $this->actingAs($pkm)
                ->get(route('pkm.hpp.edit', $hpp))
                ->assertForbidden();

            $this->actingAs($pkm)
                ->put(route('pkm.hpp.update', $hpp), [
                    ...$this->hppPayload($order),
                    'hpp_updated_at' => $hpp->getRawOriginal('updated_at'),
                ])
                ->assertSessionHasErrors('hpp');
        }
    }

    private function createSubmittedHppWithSignatures(Order $order, int $total, string $documentNo): Hpp
    {
        $bucket = HppApprovalFlow::resolveBucketFromTotal($total);
        $flow = HppApprovalFlow::resolveApprovalFlow('Fabrikasi', 'Dalam', $bucket);

        $hpp = Hpp::query()->create([
            'document_no' => $documentNo,
            'document_sequence' => (int) explode('/', $documentNo)[0],
            'document_year' => 2026,
            'order_id' => $order->id,
            'outline_agreement_id' => $this->outlineAgreement->id,
            'unit_work_id' => $this->outlineAgreement->unit_work_id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'departemen_peminta' => 'Requester Department',
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => HppApprovalFlow::displayArea('Dalam'),
            'nilai_hpp_bucket' => $bucket,
            'unit_kerja_pengendali' => 'Unit Workshop',
            'seksi_pengendali' => 'Controller Section',
            'departemen_pengendali' => 'Controller Department',
            'outline_agreement' => $this->outlineAgreement->nomor_oa,
            'periode_outline_agreement' => '01/01/2026 - 31/12/2026',
            'approval_case' => HppApprovalFlow::resolvePreviewCase('Fabrikasi', 'Dalam', $bucket),
            'approval_flow' => $flow,
            'item_groups' => [[
                'jenis_item' => 'Jasa',
                'subtotal' => number_format($total, 2, '.', ''),
                'items' => [[
                    'nama_item' => 'Item Awal',
                    'jumlah_item' => '1 lot',
                    'qty' => '1',
                    'satuan' => 'Lot',
                    'harga_satuan' => (string) $total,
                    'harga_total' => number_format($total, 2, '.', ''),
                    'keterangan' => 'Awal',
                ]],
            ]],
            'total_keseluruhan' => $total,
            'status' => Hpp::STATUS_IN_REVIEW,
            'submitted_at' => now(),
            'created_by' => $this->admin->id,
        ]);

        app(HppApprovalSignatureBuilder::class)->ensureSignatures($hpp);

        return $hpp->fresh('signatures');
    }

    private function makeEligibleOrder(string $nomorOrder): Order
    {
        $order = Order::query()->create([
            'nomor_order' => $nomorOrder,
            'notifikasi' => 'NOTIF-'.$nomorOrder,
            'nama_pekerjaan' => 'Pekerjaan '.$nomorOrder,
            'unit_kerja' => 'Unit Produksi Raw Mill',
            'seksi' => 'Maintenance',
            'deskripsi' => 'Deskripsi '.$nomorOrder,
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => '2026-12-01',
            'target_selesai' => '2026-12-20',
            'catatan_status' => OrderUserNoteStatus::ApprovedJasa->value,
            'created_by' => $this->admin->id,
        ]);

        OrderScopeOfWork::query()->create([
            'order_id' => $order->id,
            'nama_penginput' => $this->admin->name,
            'tanggal_dokumen' => '2026-12-01',
            'scope_items' => [['item' => 'Scope '.$nomorOrder]],
            'created_by' => $this->admin->id,
        ]);

        return $order;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function hppPayload(Order $order, array $overrides = []): array
    {
        return array_replace_recursive([
            'action' => 'submit',
            'order_id' => $order->id,
            'outline_agreement_id' => $this->outlineAgreement->id,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => HppApprovalFlow::displayArea('Dalam'),
            'cost_centre' => 'CC-TEST-01',
            'jenis_label_visible' => [0 => 'Jasa'],
            'nama_item' => [0 => ['Item Revisi']],
            'jumlah_item' => [0 => ['1 lot']],
            'qty' => [0 => [1]],
            'satuan' => [0 => ['Lot']],
            'harga_satuan' => [0 => [100000000]],
            'keterangan' => [0 => ['Revisi']],
        ], $overrides);
    }

    private function createApprovalStructureAndOutlineAgreement(User $admin): OutlineAgreement
    {
        $requesterManager = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'Req Manager']);
        $requesterSm = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'Req SM']);
        $requesterGm = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'Req GM']);
        $controllerManager = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'Ctrl Manager']);
        $controllerSm = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'Ctrl SM']);
        $controllerGm = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'Ctrl GM']);
        $dirops = User::factory()->create(['role' => User::ROLE_APPROVER, 'name' => 'DIROPS']);

        $requesterDepartment = Department::query()->create([
            'name' => 'Requester Department',
            'general_manager_id' => $requesterGm->id,
        ]);

        $requesterUnit = UnitWork::query()->create([
            'department_id' => $requesterDepartment->id,
            'name' => 'Unit Produksi Raw Mill',
            'senior_manager_id' => $requesterSm->id,
        ]);

        UnitWorkSection::query()->create([
            'unit_work_id' => $requesterUnit->id,
            'name' => 'Maintenance',
            'manager_id' => $requesterManager->id,
        ]);

        $controllerDepartment = Department::query()->create([
            'name' => 'Controller Department',
            'general_manager_id' => $controllerGm->id,
        ]);

        $controllerUnit = UnitWork::query()->create([
            'department_id' => $controllerDepartment->id,
            'name' => 'Unit Workshop',
            'senior_manager_id' => $controllerSm->id,
        ]);

        UnitWorkSection::query()->create([
            'unit_work_id' => $controllerUnit->id,
            'name' => 'Controller Section',
            'manager_id' => $controllerManager->id,
        ]);

        HppApprovalSetting::query()->create([
            'dirops_user_id' => $dirops->id,
        ]);

        return OutlineAgreement::query()->create([
            'nomor_oa' => 'OA/2026/EDIT-TEST',
            'unit_work_id' => $controllerUnit->id,
            'jenis_kontrak' => 'Controller Section',
            'nama_kontrak' => 'Kontrak Test Revisi HPP',
            'nilai_kontrak_awal' => 1000000000,
            'periode_awal_start' => '2026-01-01',
            'periode_awal_end' => '2026-12-31',
            'current_total_nilai' => 1000000000,
            'current_period_start' => '2026-01-01',
            'current_period_end' => '2026-12-31',
            'status' => OutlineAgreement::STATUS_ACTIVE,
            'created_by' => $admin->id,
        ]);
    }
}
