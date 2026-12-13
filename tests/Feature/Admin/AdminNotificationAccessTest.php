<?php

namespace Tests\Feature\Admin;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\AdminNotificationRead;
use App\Models\AdminRoleMenuAccess;
use App\Models\Hpp;
use App\Models\HppSignature;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\Order;
use App\Models\User;
use App\Support\AdminActionCenter;
use App\Support\AdminMenuRegistry;
use App\Support\AdminNotificationCenter;
use App\Support\BastIndexTabs;
use App\Support\HppIndexTabs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminNotificationAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_information_is_filtered_by_access_panel(): void
    {
        $regularAdmin = $this->admin(User::ADMIN_ROLE_ADMIN);
        $superAdmin = $this->admin(User::ADMIN_ROLE_SUPER_ADMIN);
        $this->signedHppInformation($superAdmin, 'INFO-HPP');

        $this->assertCount(0, app(AdminNotificationCenter::class)->informationNotifications($regularAdmin));

        AdminRoleMenuAccess::query()->create([
            'admin_role' => User::ADMIN_ROLE_ADMIN,
            'menu_key' => AdminMenuRegistry::MENU_CREATE_HPP,
        ]);

        $this->assertCount(1, app(AdminNotificationCenter::class)->informationNotifications($regularAdmin));
        $this->assertCount(1, app(AdminNotificationCenter::class)->informationNotifications($superAdmin));
        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Tandai semua dibaca');
    }

    public function test_reading_information_does_not_remove_business_action(): void
    {
        $admin = $this->admin(User::ADMIN_ROLE_SUPER_ADMIN);
        $this->signedHppInformation($admin, 'INFO-READ');
        $order = $this->order($admin, 'ACTION-READ');
        $actionKey = 'order-sow:'.$order->id;
        $information = app(AdminNotificationCenter::class)->informationNotifications($admin)->firstOrFail();

        $this->actingAs($admin)->post(route('admin.notifications.read'), [
            'notification_key' => $information['key'],
            'redirect_url' => route('admin.dashboard'),
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertTrue(app(AdminActionCenter::class)->actions($admin, 20)->contains('key', $actionKey));
        $this->assertDatabaseHas('admin_notification_reads', [
            'user_id' => $admin->id,
            'notification_key' => $information['key'],
        ]);
        $this->assertDatabaseMissing('admin_notification_reads', [
            'user_id' => $admin->id,
            'notification_key' => $actionKey,
        ]);
    }

    public function test_read_all_marks_only_information_keys(): void
    {
        $admin = $this->admin(User::ADMIN_ROLE_SUPER_ADMIN);
        $this->signedHppInformation($admin, 'INFO-ALL');
        $order = $this->order($admin, 'ACTION-ALL');

        $this->actingAs($admin)->post(route('admin.notifications.read-all'))->assertRedirect();

        $informationKeys = AdminNotificationRead::query()->where('user_id', $admin->id)->pluck('notification_key');
        $this->assertCount(1, $informationKeys);
        $this->assertStringStartsWith('hpp-signature:', $informationKeys->first());
        $this->assertFalse($informationKeys->contains('order-sow:'.$order->id));
    }

    public function test_hpp_and_bast_information_open_their_approval_tabs(): void
    {
        $admin = $this->admin(User::ADMIN_ROLE_SUPER_ADMIN);
        $hppSignature = $this->signedHppInformation($admin, 'INFO-HPP-TAB');
        $bastSignature = $this->signedBastInformation($admin, 'INFO-BAST-TAB');

        $notifications = app(AdminNotificationCenter::class)
            ->informationNotifications($admin, 10)
            ->keyBy('key');

        $hppNotification = $notifications->get('hpp-signature:'.$hppSignature->id);
        $bastNotification = $notifications->get('bast-signature:'.$bastSignature->id);
        $expectedHppUrl = route('admin.hpp.index', [
            'tab' => HppIndexTabs::IN_APPROVAL,
            'search' => 'INFO-HPP-TAB',
        ]);
        $expectedBastUrl = route('admin.lhpp.index', [
            'tab' => BastIndexTabs::TAB_IN_PROGRESS,
            'search' => 'INFO-BAST-TAB',
        ]);

        $this->assertSame($expectedHppUrl, $hppNotification['url'] ?? null);
        $this->assertSame($expectedBastUrl, $bastNotification['url'] ?? null);

        $this->actingAs($admin)->post(route('admin.notifications.read'), [
            'notification_key' => $hppNotification['key'],
            'redirect_url' => $hppNotification['url'],
        ])->assertRedirect($expectedHppUrl);

        $this->actingAs($admin)->post(route('admin.notifications.read'), [
            'notification_key' => $bastNotification['key'],
            'redirect_url' => $bastNotification['url'],
        ])->assertRedirect($expectedBastUrl);
    }

    public function test_lazy_panel_cache_keeps_read_state_private_and_refreshes_after_read(): void
    {
        $first = $this->admin(User::ADMIN_ROLE_SUPER_ADMIN);
        $second = $this->admin(User::ADMIN_ROLE_SUPER_ADMIN);
        $signature = $this->signedHppInformation($first, 'PRIVATE-READ');
        $notificationKey = 'hpp-signature:'.$signature->id;
        $notificationField = 'name="notification_key" value="'.$notificationKey.'"';

        $this->actingAs($first)->getJson(route('admin.notifications.panel'))
            ->assertOk()->assertJsonPath('unread_count', 1);
        $this->actingAs($second)->getJson(route('admin.notifications.panel'))
            ->assertOk()->assertJsonPath('unread_count', 1);

        $this->actingAs($first)->post(route('admin.notifications.read'), [
            'notification_key' => $notificationKey,
        ])->assertRedirect();

        $response = $this->getJson(route('admin.notifications.panel'))
            ->assertOk()->assertJsonPath('unread_count', 0);
        $this->assertStringNotContainsString($notificationField, $response->json('html'));
        $this->assertStringContainsString('Order PRIVATE-READ belum memiliki Scope of Work.', $response->json('html'));

        $secondPanel = $this->actingAs($second)->getJson(route('admin.notifications.panel'))
            ->assertOk()->assertJsonPath('unread_count', 1);
        $this->assertStringContainsString($notificationField, $secondPanel->json('html'));
    }

    public function test_cached_panel_does_not_keep_revoked_menu_information(): void
    {
        $admin = $this->admin(User::ADMIN_ROLE_ADMIN);
        $permission = AdminRoleMenuAccess::query()->create([
            'admin_role' => User::ADMIN_ROLE_ADMIN,
            'menu_key' => AdminMenuRegistry::MENU_CREATE_HPP,
        ]);
        $this->signedHppInformation($admin, 'REVOKED-INFO');
        $response = $this->actingAs($admin)->getJson(route('admin.notifications.panel'))
            ->assertOk()->assertJsonPath('unread_count', 1);
        $this->assertStringContainsString('REVOKED-INFO', $response->json('html'));

        $permission->delete();
        $response = $this->getJson(route('admin.notifications.panel'))
            ->assertOk()->assertJsonPath('unread_count', 0);
        $this->assertStringNotContainsString('REVOKED-INFO', $response->json('html'));
    }

    public function test_manual_actual_bast_notifies_admin_and_renders_compact_label_on_qc_table(): void
    {
        $admin = $this->admin(User::ADMIN_ROLE_SUPER_ADMIN);
        $order = $this->order($admin, 'MANUAL-BAST-OVER');
        $bast = LhppBast::query()->create([
            'order_id' => $order->id,
            'termin_type' => 'termin_1',
            'item_source' => LhppBast::ITEM_SOURCE_MANUAL,
            'nomor_order' => $order->nomor_order,
            'deskripsi_pekerjaan' => $order->nama_pekerjaan,
            'tanggal_bast' => '2026-12-11',
            'nilai_hpp' => '13500000.00',
            'total_aktual_biaya' => '15000000.00',
            'quality_control_status' => 'pending',
            'approval_status' => LhppBast::APPROVAL_IN_REVIEW,
            'created_by' => $admin->id,
        ]);

        $notifications = app(AdminNotificationCenter::class)->informationNotifications($admin, 10);
        $manualNotification = $notifications->first(
            fn (array $item): bool => str_starts_with((string) ($item['key'] ?? ''), 'bast-manual-actual:'.$bast->id.':')
        );

        $this->assertNotNull($manualNotification);
        $this->assertSame('rose', $manualNotification['tone']);
        $this->assertStringContainsString('melebihi HPP', $manualNotification['message']);

        $action = app(AdminActionCenter::class)->actions($admin, 20)->firstWhere('key', 'check-bast:'.$bast->id);
        $this->assertNotNull($action);
        $this->assertSame('rose', $action['tone']);
        $this->assertSame('BAST · Input Manual', $action['type']);

        $this->actingAs($admin)
            ->get(route('admin.lhpp.index', ['tab' => BastIndexTabs::TAB_ACTION]))
            ->assertOk()
            ->assertSee('Input Manual · > HPP')
            ->assertSee('+Rp1.500.000 dr HPP')
            ->assertSee('js-admin-bast-qc-select', false);
    }

    private function admin(string $adminRole): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => $adminRole,
        ]);
    }

    private function signedHppInformation(User $creator, string $number): HppSignature
    {
        $order = $this->order($creator, $number);
        $hpp = Hpp::query()->create([
            'order_id' => $order->id,
            'nomor_order' => $order->nomor_order,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'unit_kerja' => $order->unit_kerja,
            'kategori_pekerjaan' => 'Fabrikasi',
            'area_pekerjaan' => 'Dalam',
            'nilai_hpp_bucket' => 'under',
            'item_groups' => [],
            'total_keseluruhan' => 1000000,
            'status' => Hpp::STATUS_IN_REVIEW,
            'created_by' => $creator->id,
        ]);
        $token = Str::random(48);

        return HppSignature::query()->create([
            'hpp_id' => $hpp->id,
            'step_order' => 1,
            'role_key' => 'manager_peminta',
            'role_label' => 'Manager Peminta',
            'signer_user_id' => $creator->id,
            'signer_name_snapshot' => $creator->name,
            'signer_position_snapshot' => 'Manager Peminta',
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'token_expires_at' => now()->addDay(),
            'status' => HppSignature::STATUS_SIGNED,
            'signed_at' => now(),
        ]);
    }

    private function signedBastInformation(User $creator, string $number): LhppBastSignature
    {
        $order = $this->order($creator, $number);
        $bast = LhppBast::query()->create([
            'order_id' => $order->id,
            'termin_type' => 'termin_1',
            'nomor_order' => $order->nomor_order,
            'tanggal_bast' => '2026-08-10',
            'quality_control_status' => 'approved',
            'approval_status' => LhppBast::APPROVAL_IN_REVIEW,
            'created_by' => $creator->id,
        ]);

        return LhppBastSignature::query()->create([
            'lhpp_bast_id' => $bast->id,
            'step_order' => 1,
            'role_key' => 'manager_pkm',
            'role_label' => 'Manager PKM',
            'signer_user_id' => $creator->id,
            'signer_name_snapshot' => $creator->name,
            'signer_position_snapshot' => 'Manager PKM',
            'status' => LhppBastSignature::STATUS_SIGNED,
            'signed_at' => now(),
        ]);
    }

    private function order(User $creator, string $number): Order
    {
        return Order::query()->create([
            'nomor_order' => $number,
            'notifikasi' => 'NOTIF-'.$number,
            'nama_pekerjaan' => 'Pekerjaan '.$number,
            'unit_kerja' => 'Unit Test',
            'seksi' => 'Seksi Test',
            'deskripsi' => 'Deskripsi test',
            'catatan_status' => OrderUserNoteStatus::ApprovedJasa->value,
            'prioritas' => Order::PRIORITY_MEDIUM,
            'tanggal_order' => '2026-08-01',
            'target_selesai' => '2026-08-10',
            'created_by' => $creator->id,
        ]);
    }
}
