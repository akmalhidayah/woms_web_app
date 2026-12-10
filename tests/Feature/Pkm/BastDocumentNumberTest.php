<?php

namespace Tests\Feature\Pkm;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\Department;
use App\Models\FabricationConstructionContract;
use App\Models\Garansi;
use App\Models\Hpp;
use App\Models\HppApprovalSetting;
use App\Models\LhppBast;
use App\Models\Order;
use App\Models\OutlineAgreement;
use App\Models\PurchaseOrder;
use App\Models\UnitWork;
use App\Models\UnitWorkSection;
use App\Models\User;
use App\Models\VendorWorkType;
use App\Models\VendorWorkTypeSection;
use App\Support\HppApprovalFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BastDocumentNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_bast_termin_one_receives_yearly_sequence_document_number_on_submit(): void
    {
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $outlineAgreement = $this->createApprovalStructureAndOutlineAgreement();

        $firstOrder = $this->createEligibleOrder('ORD-BAST-DOC-001', $outlineAgreement);
        $secondOrder = $this->createEligibleOrder('ORD-BAST-DOC-002', $outlineAgreement);

        $this->actingAs($pkm)
            ->post(route('pkm.lhpp.store'), $this->bastPayload($firstOrder, [
                'tanggal_bast' => '2026-07-05',
            ]))
            ->assertRedirect(route('pkm.lhpp.index'));

        $this->actingAs($pkm)
            ->post(route('pkm.lhpp.store'), $this->bastPayload($secondOrder, [
                'tanggal_bast' => '2026-08-05',
            ]))
            ->assertRedirect(route('pkm.lhpp.index'));

        $firstBast = LhppBast::query()->where('order_id', $firstOrder->id)->where('termin_type', 'termin_1')->firstOrFail();
        $secondBast = LhppBast::query()->where('order_id', $secondOrder->id)->where('termin_type', 'termin_1')->firstOrFail();

        $this->assertSame('001/BAST/25.10/07-2026', $firstBast->document_no);
        $this->assertSame(1, $firstBast->document_sequence);
        $this->assertSame(2026, $firstBast->document_year);

        $this->assertSame('002/BAST/25.10/08-2026', $secondBast->document_no);
        $this->assertSame(2, $secondBast->document_sequence);
        $this->assertSame(2026, $secondBast->document_year);
    }

    public function test_bast_termin_two_copies_document_number_from_termin_one_without_incrementing_sequence(): void
    {
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $outlineAgreement = $this->createApprovalStructureAndOutlineAgreement();
        $this->createVendorApprovalStructure();

        $firstOrder = $this->createEligibleOrder('ORD-BAST-T2-001', $outlineAgreement);
        $secondOrder = $this->createEligibleOrder('ORD-BAST-T2-002', $outlineAgreement);

        $this->actingAs($pkm)
            ->post(route('pkm.lhpp.store'), $this->bastPayload($firstOrder, [
                'tanggal_bast' => '2026-07-05',
            ]))
            ->assertRedirect(route('pkm.lhpp.index'));

        $terminOne = LhppBast::query()
            ->where('order_id', $firstOrder->id)
            ->where('termin_type', 'termin_1')
            ->firstOrFail();

        $terminOne->forceFill([
            'termin1_status' => 'sudah',
        ])->save();

        Garansi::query()
            ->where('order_id', $firstOrder->id)
            ->update(['lhpp_bast_id' => $terminOne->id]);

        $terminTwoPayload = $this->bastPayload($firstOrder, [
            'termin_type' => 'termin_2',
            'tanggal_bast' => '2026-07-20',
            'item_source' => LhppBast::ITEM_SOURCE_HPP_SNAPSHOT,
        ]);
        FabricationConstructionContract::query()->delete();

        $this->actingAs($pkm)
            ->post(route('pkm.lhpp.store'), $terminTwoPayload)
            ->assertRedirect(route('pkm.lhpp.index'));

        $this->actingAs($pkm)
            ->post(route('pkm.lhpp.store'), $this->bastPayload($secondOrder, [
                'tanggal_bast' => '2026-08-05',
            ]))
            ->assertRedirect(route('pkm.lhpp.index'));

        $terminTwo = LhppBast::query()
            ->where('order_id', $firstOrder->id)
            ->where('termin_type', 'termin_2')
            ->firstOrFail();
        $nextTerminOne = LhppBast::query()
            ->where('order_id', $secondOrder->id)
            ->where('termin_type', 'termin_1')
            ->firstOrFail();

        $this->assertSame($terminOne->document_no, $terminTwo->document_no);
        $this->assertSame($terminOne->document_sequence, $terminTwo->document_sequence);
        $this->assertSame($terminOne->document_year, $terminTwo->document_year);
        $this->assertSame('002/BAST/25.10/08-2026', $nextTerminOne->document_no);
        $this->assertSame(LhppBast::ITEM_SOURCE_MANUAL, $terminOne->item_source);
        $this->assertSame($terminOne->item_source, $terminTwo->item_source);
        $this->assertSame($terminOne->material_items, $terminTwo->material_items);
        $this->assertSame($terminOne->service_items, $terminTwo->service_items);
        $this->assertSame($terminOne->subtotal_material, $terminTwo->subtotal_material);
        $this->assertSame($terminOne->subtotal_jasa, $terminTwo->subtotal_jasa);
        $this->assertSame($terminOne->total_aktual_biaya, $terminTwo->total_aktual_biaya);
        $this->assertSame($terminOne->termin_1_nilai, $terminTwo->termin_1_nilai);
        $this->assertSame($terminOne->termin_2_nilai, $terminTwo->termin_2_nilai);
    }

    public function test_bast_termin_two_allows_selecting_active_tipe_pekerjaan_when_termin_one_section_was_deleted(): void
    {
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $outlineAgreement = $this->createApprovalStructureAndOutlineAgreement();

        $oldManager = User::factory()->create([
            'name' => 'Irham',
            'role' => User::ROLE_APPROVER,
        ]);
        $newManager = User::factory()->create([
            'name' => 'Manager Mesin Baru',
            'role' => User::ROLE_APPROVER,
        ]);

        $vendor = VendorWorkType::query()->firstOrCreate(['name' => VendorWorkType::FIXED_VENDOR_NAME]);
        $oldSection = VendorWorkTypeSection::query()->create([
            'vendor_work_type_id' => $vendor->id,
            'name' => 'Pengerjaan Mesin',
            'normalized_name' => 'pengerjaan mesin',
            'manager_id' => $oldManager->id,
        ]);

        $order = $this->createEligibleOrder('ORD-BAST-T2-TIPE-001', $outlineAgreement);

        $this->actingAs($pkm)
            ->post(route('pkm.lhpp.store'), $this->bastPayload($order, [
                'tanggal_bast' => '2026-08-13',
                'tipe_pekerjaan' => 'Pengerjaan Mesin',
            ]))
            ->assertRedirect(route('pkm.lhpp.index'));

        $terminOne = LhppBast::query()
            ->where('order_id', $order->id)
            ->where('termin_type', 'termin_1')
            ->firstOrFail();

        $terminOne->forceFill([
            'termin1_status' => 'sudah',
        ])->save();

        Garansi::query()
            ->where('order_id', $order->id)
            ->update(['lhpp_bast_id' => $terminOne->id]);

        $oldSection->delete();

        $newSection = VendorWorkTypeSection::query()->create([
            'vendor_work_type_id' => $vendor->id,
            'name' => 'Workshop Mesin',
            'normalized_name' => 'workshop mesin',
            'manager_id' => $newManager->id,
        ]);

        $this->actingAs($pkm)
            ->get(route('pkm.lhpp.termin2.create', ['nomorOrder' => $order->nomor_order]))
            ->assertOk()
            ->assertSee('isTipePekerjaanLocked: false', false)
            ->assertSee('Workshop Mesin');

        $this->actingAs($pkm)
            ->post(route('pkm.lhpp.store'), $this->bastPayload($order, [
                'termin_type' => 'termin_2',
                'tanggal_bast' => '2026-12-10',
                'tipe_pekerjaan' => 'Workshop Mesin',
                'item_source' => LhppBast::ITEM_SOURCE_HPP_SNAPSHOT,
            ]))
            ->assertRedirect(route('pkm.lhpp.index'));

        $terminTwo = LhppBast::query()
            ->with('signatures')
            ->where('order_id', $order->id)
            ->where('termin_type', 'termin_2')
            ->firstOrFail();

        $managerPkmSignature = $terminTwo->signatures->firstWhere('role_key', 'manager_pkm');

        $this->assertSame('Workshop Mesin', $terminTwo->tipe_pekerjaan);
        $this->assertSame($newSection->id, $terminTwo->vendor_work_type_section_id);
        $this->assertNotNull($managerPkmSignature);
        $this->assertSame($newManager->id, $managerPkmSignature->signer_user_id);
        $this->assertSame('Manager Mesin Baru', $managerPkmSignature->signer_name_snapshot);
        $this->assertSame('Pengerjaan Mesin', $terminOne->fresh()->tipe_pekerjaan);
    }

    private function createEligibleOrder(string $nomorOrder, OutlineAgreement $outlineAgreement): Order
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $order = Order::query()->create([
            'nomor_order' => $nomorOrder,
            'notifikasi' => 'NOTIF-'.$nomorOrder,
            'nama_pekerjaan' => 'Pekerjaan BAST '.$nomorOrder,
            'unit_kerja' => 'Unit Produksi Raw Mill',
            'seksi' => 'Maintenance',
            'deskripsi' => 'Pekerjaan selesai untuk BAST.',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'catatan_status' => OrderUserNoteStatus::ApprovedJasa->value,
            'tanggal_order' => '2026-07-01',
            'target_selesai' => '2026-07-10',
            'created_by' => $admin->id,
        ]);

        $hpp = Hpp::query()->create([
            'order_id' => $order->id,
            'outline_agreement_id' => $outlineAgreement->id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'departemen_peminta' => 'Requester Department',
            'unit_work_id' => $outlineAgreement->unit_work_id,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => HppApprovalFlow::displayArea('Dalam'),
            'nilai_hpp_bucket' => 'under',
            'unit_kerja_pengendali' => 'Unit Workshop',
            'seksi_pengendali' => 'Controller Section',
            'departemen_pengendali' => 'Controller Department',
            'outline_agreement' => $outlineAgreement->nomor_oa,
            'periode_outline_agreement' => '01/01/2026 - 31/12/2026',
            'approval_case' => 'FAB-DALAM-UNDER250',
            'approval_flow' => HppApprovalFlow::resolveApprovalFlow('Fabrikasi', 'dalam', 'under'),
            'item_groups' => [[
                'jenis_item' => 'Jasa',
                'subtotal' => '1000000.00',
                'items' => [[
                    'nama_item' => 'Jasa test',
                    'qty' => '1',
                    'satuan' => 'Lot',
                    'harga_satuan' => '1000000.00',
                    'harga_total' => '1000000.00',
                ]],
            ]],
            'total_keseluruhan' => 1000000,
            'status' => Hpp::STATUS_APPROVED,
            'submitted_at' => '2026-07-02 08:00:00',
            'created_by' => $admin->id,
        ]);

        PurchaseOrder::query()->create([
            'order_id' => $order->id,
            'hpp_id' => $hpp->id,
            'purchase_order_number' => 'PO-'.$nomorOrder,
            'approve_manager' => true,
            'progress_pekerjaan' => 100,
            'tanggal_mulai_pekerjaan' => '2026-07-03',
            'tanggal_selesai_pekerjaan' => '2026-07-04',
            'created_by' => $admin->id,
        ]);

        $garansiSeed = LhppBast::query()->create([
            'order_id' => $order->id,
            'termin_type' => 'garansi_seed',
            'hpp_id' => $hpp->id,
            'nomor_order' => $order->nomor_order,
            'notifikasi' => $order->notifikasi,
            'deskripsi_pekerjaan' => $order->nama_pekerjaan,
            'tipe_pekerjaan' => 'pekerjaan_fabrikasi',
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'tanggal_bast' => '2026-07-04',
            'nilai_hpp' => $hpp->total_keseluruhan,
            'approval_status' => LhppBast::APPROVAL_IN_REVIEW,
            'created_by' => $admin->id,
        ]);

        Garansi::query()->create([
            'order_id' => $order->id,
            'lhpp_bast_id' => $garansiSeed->id,
            'garansi_months' => 3,
            'start_date' => '2026-07-05',
            'created_by' => $admin->id,
        ]);

        return $order;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function bastPayload(Order $order, array $overrides = []): array
    {
        $contractItem = FabricationConstructionContract::query()->firstOrCreate([
            'tahun' => 2026,
            'jenis_item' => 'JASA FABRIKASI',
            'nama_item' => 'Pekerjaan test',
        ], [
            'kategori_item' => null,
            'satuan' => 'Lot',
            'harga_satuan' => 1000000,
        ]);

        return array_replace_recursive([
            'termin_type' => 'termin_1',
            'tanggal_bast' => '2026-07-05',
            'nomor_order' => $order->nomor_order,
            'approval_threshold' => 'under_250',
            'tipe_pekerjaan' => 'pekerjaan_fabrikasi',
            'tanggal_mulai_pekerjaan' => '2026-07-03',
            'tanggal_selesai_pekerjaan' => '2026-07-04',
            'material_rows' => [],
            'service_rows' => [[
                'contract_item_id' => $contractItem->id,
                'jenis_item' => 'JASA FABRIKASI',
                'kategori_item' => '',
                'name' => 'Pekerjaan test',
                'volume' => '1',
                'unit' => 'Lot',
                'unit_price' => '1000000',
            ]],
        ], $overrides);
    }

    private function createVendorApprovalStructure(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_APPROVER]);

        $vendor = VendorWorkType::query()->firstOrCreate(['name' => VendorWorkType::FIXED_VENDOR_NAME]);
        VendorWorkTypeSection::query()->create([
            'vendor_work_type_id' => $vendor->id,
            'name' => 'pekerjaan_fabrikasi',
            'normalized_name' => 'pekerjaan_fabrikasi',
            'manager_id' => $manager->id,
        ]);
    }

    private function createApprovalStructureAndOutlineAgreement(): OutlineAgreement
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $requesterManager = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $requesterSm = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $requesterGm = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $controllerManager = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $controllerSm = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $controllerGm = User::factory()->create(['role' => User::ROLE_APPROVER]);
        $dirops = User::factory()->create(['role' => User::ROLE_APPROVER]);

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
            'nomor_oa' => 'OA/BAST/2026/001',
            'unit_work_id' => $controllerUnit->id,
            'jenis_kontrak' => 'Controller Section',
            'nama_kontrak' => 'Kontrak Test BAST',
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
