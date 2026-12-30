<?php

namespace Tests\Unit\Policies;

use App\Models\BudgetVerification;
use App\Models\Hpp;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\User;
use App\Models\WorkshopHandover;
use App\Policies\HppPolicy;
use App\Policies\LhppBastPolicy;
use App\Policies\WorkshopHandoverPolicy;
use App\Support\AdminMenuRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorePoliciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_lhpp_bast_policy_enforces_lock_item_source_and_delete_rules(): void
    {
        $policy = new LhppBastPolicy;
        $pkm = User::factory()->create(['role' => User::ROLE_PKM]);
        $order = $this->makeOrder($pkm, 'POLICY-BAST-001');

        $draftBast = LhppBast::query()->create([
            'order_id' => $order->id,
            'termin_type' => 'termin_1',
            'nomor_order' => $order->nomor_order,
            'deskripsi_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'seksi' => $order->seksi,
            'tanggal_bast' => now()->toDateString(),
            'approval_status' => LhppBast::APPROVAL_DRAFT,
            'quality_control_status' => 'pending',
            'created_by' => $pkm->id,
        ]);

        $this->assertTrue($policy->update($pkm, $draftBast)->allowed());
        $this->assertTrue($policy->changeItemSource($pkm, $draftBast)->allowed());
        $this->assertTrue($policy->delete($pkm, $draftBast)->allowed());

        $draftBast->signatures()->create([
            'step_order' => 1,
            'role_key' => 'manager_pkm',
            'role_label' => 'Manager PKM',
            'signer_user_id' => $pkm->id,
            'signer_name_snapshot' => $pkm->name,
            'status' => LhppBastSignature::STATUS_SIGNED,
            'signed_at' => now(),
        ]);
        $draftBast->update(['approval_status' => LhppBast::APPROVAL_IN_REVIEW]);
        $draftBast->refresh();

        $updateResponse = $policy->update($pkm, $draftBast);
        $itemSourceResponse = $policy->changeItemSource($pkm, $draftBast);
        $deleteResponse = $policy->delete($pkm, $draftBast);

        $this->assertTrue($updateResponse->denied());
        $this->assertSame('BAST/LHPP tidak dapat diubah setelah proses tanda tangan dimulai.', $updateResponse->message());
        $this->assertTrue($itemSourceResponse->denied());
        $this->assertSame('Sumber item BAST tidak dapat diubah setelah Quality Control atau proses approval dimulai.', $itemSourceResponse->message());
        $this->assertTrue($deleteResponse->denied());
        $this->assertSame('BAST/LHPP tidak dapat dihapus setelah proses approval menghasilkan keputusan.', $deleteResponse->message());

        $draftBast->update(['approval_status' => LhppBast::APPROVAL_REJECTED]);
        $this->assertTrue($policy->delete($pkm, $draftBast->fresh())->allowed());
    }

    public function test_hpp_policy_enforces_edit_delete_draft_and_super_admin_replace_rules(): void
    {
        $policy = new HppPolicy;
        $superAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN]);
        $regularAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'admin_role' => User::ADMIN_ROLE_ADMIN]);
        $order = $this->makeOrder($superAdmin, 'POLICY-HPP-001');

        $draftHpp = Hpp::query()->create([
            'order_id' => $order->id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => 'Dalam',
            'nilai_hpp_bucket' => 'under',
            'total_keseluruhan' => 1000000,
            'status' => Hpp::STATUS_DRAFT,
            'created_by' => $superAdmin->id,
        ]);

        $this->assertTrue($policy->update($superAdmin, $draftHpp)->allowed());
        $this->assertTrue($policy->editDraft($superAdmin, $draftHpp)->allowed());
        $this->assertTrue($policy->delete($superAdmin, $draftHpp)->allowed());
        $this->assertTrue($policy->replaceDiropsSignedDocument($superAdmin, $draftHpp)->allowed());
        $this->assertTrue($policy->replaceDiropsSignedDocument($regularAdmin, $draftHpp)->denied());

        $draftHpp->update(['status' => Hpp::STATUS_APPROVED]);
        $draftHpp->refresh();

        $this->assertTrue($policy->update($superAdmin, $draftHpp)->allowed());
        $this->assertTrue($policy->editDraft($superAdmin, $draftHpp)->denied());
        $this->assertTrue($policy->delete($superAdmin, $draftHpp)->denied());

        BudgetVerification::query()->create([
            'order_id' => $order->id,
            'hpp_id' => $draftHpp->id,
            'status_anggaran' => BudgetVerification::STATUS_AVAILABLE,
            'kategori_item' => 'jasa',
            'kategori_biaya' => 'pemeliharaan',
            'created_by' => $superAdmin->id,
        ]);
        $draftHpp->refresh();

        $downstreamDenied = $policy->update($superAdmin, $draftHpp);
        $this->assertTrue($downstreamDenied->denied());
        $this->assertSame(
            'HPP tidak dapat diubah karena sudah masuk tahap Verifikasi Anggaran, Purchase Order, atau BAST/LHPP.',
            $downstreamDenied->message(),
        );

        $rejectedOrder = $this->makeOrder($superAdmin, 'POLICY-HPP-002');
        $rejectedHpp = Hpp::query()->create([
            'order_id' => $rejectedOrder->id,
            'nomor_order' => $rejectedOrder->nomor_order,
            'nama_pekerjaan' => $rejectedOrder->nama_pekerjaan,
            'unit_kerja' => $rejectedOrder->unit_kerja,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => 'Dalam',
            'nilai_hpp_bucket' => 'under',
            'total_keseluruhan' => 1000000,
            'status' => Hpp::STATUS_REJECTED,
            'created_by' => $superAdmin->id,
        ]);

        $rejectedDenied = $policy->update($superAdmin, $rejectedHpp);
        $this->assertTrue($rejectedDenied->denied());
        $this->assertSame('HPP dengan status ini tidak dapat diubah.', $rejectedDenied->message());
    }

    public function test_workshop_handover_policy_allows_recipient_and_authorized_admin_only(): void
    {
        $policy = new WorkshopHandoverPolicy;
        $recipient = User::factory()->create(['role' => User::ROLE_USER]);
        $otherUser = User::factory()->create(['role' => User::ROLE_USER]);
        $superAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN]);
        $order = $this->makeOrder($superAdmin, 'POLICY-HANDOVER-001');

        $handover = new WorkshopHandover([
            'order_id' => $order->id,
            'recipient_user_id' => $recipient->id,
        ]);

        $this->assertTrue($policy->viewPdf($recipient, $handover)->allowed());
        $this->assertTrue($policy->viewPdf($superAdmin, $handover)->allowed());
        $this->assertTrue(AdminMenuRegistry::canAccess($superAdmin, AdminMenuRegistry::MENU_SERAH_TERIMA_BENGKEL));

        $denied = $policy->viewPdf($otherUser, $handover);
        $this->assertTrue($denied->denied());
        $this->assertSame('Dokumen Serah Terima hanya dapat dibuka oleh PIC User penerima.', $denied->message());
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
}
