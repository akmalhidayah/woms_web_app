<?php

namespace Tests\Feature\Admin;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Exceptions\AppSheet\GoogleOAuthException;
use App\Http\Controllers\Admin\WorkshopEfficiencyController;
use App\Models\AdminRoleMenuAccess;
use App\Models\Department;
use App\Models\FabricationConstructionContract;
use App\Models\Order;
use App\Models\ScrapMaterialUsage;
use App\Models\UnitWork;
use App\Models\UnitWorkSection;
use App\Models\User;
use App\Models\WorkshopConsumablePrice;
use App\Models\WorkshopConsumableUsage;
use App\Models\WorkshopOsLaborCost;
use App\Models\WorkshopReferencePrice;
use App\Services\AppSheet\GoogleDriveMediaService;
use App\Services\AppSheet\GoogleOAuthService;
use App\Services\AppSheet\GoogleSheetsReader;
use App\Services\WorkshopEfficiency\WorkshopEfficiencyAnalyticsService;
use App\Support\AdminMenuPermissions;
use App\Support\AdminMenuRegistry;
use App\Support\AppSheet\GoogleDriveMedia;
use Database\Seeders\WorkshopEfficiencyMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use ReflectionMethod;
use Tests\TestCase;

class WorkshopEfficiencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_access_control_enforces_efisiensi_material_bekas_permission(): void
    {
        $configurableKeys = array_column(AdminMenuRegistry::configurableItems(), 'key');
        $this->assertContains(AdminMenuRegistry::MENU_EFISIENSI_MATERIAL_BEKAS, $configurableKeys);

        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        $regularAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_ADMIN,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index'))
            ->assertOk()
            ->assertSee('Efisiensi &amp; Material Bekas', false);

        $this->actingAs($regularAdmin)
            ->get(route('admin.efficiency.index'))
            ->assertForbidden();

        AdminRoleMenuAccess::query()->create([
            'admin_role' => User::ADMIN_ROLE_ADMIN,
            'menu_key' => AdminMenuRegistry::MENU_EFISIENSI_MATERIAL_BEKAS,
        ]);
        app(AdminMenuPermissions::class)->forget();

        $this->actingAs($regularAdmin)
            ->get(route('admin.efficiency.index'))
            ->assertOk();
    }

    public function test_master_seeder_loads_complete_excel_catalog_and_master_price_crud_works(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        $this->seed(WorkshopEfficiencyMasterSeeder::class);
        $refCount = WorkshopReferencePrice::query()->count();
        $consCount = WorkshopConsumablePrice::query()->count();

        // 60 reference contract items (Steel Structure, Plate Work, Cutting, Repair, Machining, Material, Mechanical) & 19 consumables
        $this->assertSame(60, $refCount);
        $this->assertSame(19, $consCount);

        // Verify authentic AppSheet UIDs from Excel Sheet 7 & 9
        $this->assertDatabaseHas('workshop_consumable_prices', ['nama_barang' => 'OXIGEN', 'uid_appsheet' => 'SI00016766']);
        $this->assertDatabaseHas('workshop_consumable_prices', ['nama_barang' => 'ACETYLEN', 'uid_appsheet' => 'SI00016767']);
        $this->assertDatabaseHas('workshop_consumable_prices', ['nama_barang' => 'LPG', 'uid_appsheet' => 'SI00024532']);
        $this->assertDatabaseHas('workshop_consumable_prices', ['nama_barang' => 'G.STONE 4 INCH', 'uid_appsheet' => '618-000083']);
        $this->assertDatabaseHas('workshop_consumable_prices', ['nama_barang' => 'DISC CUTTING 14 INCH', 'uid_appsheet' => '618-000081']);

        // Idempotent re-seed
        $this->seed(WorkshopEfficiencyMasterSeeder::class);
        $this->assertSame($refCount, WorkshopReferencePrice::query()->count());
        $this->assertSame($consCount, WorkshopConsumablePrice::query()->count());

        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.reference-prices.store'), [
                'kode' => 'FAB-CUSTOM-01',
                'kategori' => 'Custom Work',
                'nama_item' => 'Custom Mild Steel Structure',
                'satuan' => 'Kg',
                'harga_material' => 25000,
                'harga_consumable' => 3000,
                'harga_upah' => 5000,
            ])
            ->assertRedirect();

        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.reference-prices.store'), [
                'kode' => 'FAB-CUSTOM-01',
                'kategori' => 'Custom Work',
                'nama_item' => 'Duplicate Code',
                'satuan' => 'Kg',
                'harga_material' => 10000,
                'harga_consumable' => 1000,
                'harga_upah' => 1000,
            ])
            ->assertSessionHasErrors('kode');

        $customRef = WorkshopReferencePrice::query()->where('kode', 'FAB-CUSTOM-01')->firstOrFail();
        $this->assertSame(33000.0, $customRef->totalCostPerUnit());

        $this->actingAs($superAdmin)
            ->patch(route('admin.efficiency.reference-prices.toggle', $customRef))
            ->assertRedirect();
        $this->assertFalse($customRef->fresh()->is_active);
    }

    public function test_scrap_crud_standard_profile_multi_row_prefill_and_price_snapshots(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        $materialContract = FabricationConstructionContract::query()->create([
            'tahun' => 2026,
            'jenis_item' => FabricationConstructionContract::JENIS_MATERIAL,
            'sub_jenis_item' => 'STEEL STRUCTURE',
            'kategori_item' => 'Profil',
            'nama_item' => 'Profil U, L, & Rebar',
            'satuan' => 'Kg',
            'harga_satuan' => 20812.50,
        ]);

        $serviceContract = FabricationConstructionContract::query()->create([
            'tahun' => 2026,
            'jenis_item' => FabricationConstructionContract::JENIS_JASA_FABRIKASI,
            'sub_jenis_item' => 'STEEL STRUCTURE',
            'kategori_item' => 'Fabrikasi',
            'nama_item' => 'Jasa Fabrikasi Profil U, L, & Rebar',
            'satuan' => 'Kg',
            'harga_satuan' => 8333.56,
        ]);

        $order = Order::query()->create([
            'nomor_order' => '17059988',
            'notifikasi' => '3000099988',
            'nama_pekerjaan' => 'Pemasangan Frame Baliho',
            'deskripsi' => 'Pemasangan Frame Baliho',
            'unit_kerja' => 'Raw Mill Maintenance',
            'seksi' => 'Mechanical Maintenance',
            'prioritas' => Order::PRIORITY_MEDIUM,
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop,
            'tanggal_order' => '2026-12-01',
            'target_selesai' => '2026-12-20',
            'created_by' => $superAdmin->id,
        ]);

        $this->actingAs($superAdmin)
            ->getJson(route('admin.efficiency.orders.search', ['q' => '17059988']))
            ->assertOk()
            ->assertJsonFragment([
                'nomor_order' => '17059988',
                'tipe_order' => 'bengkel',
            ]);

        // Validation error when weight <= 0
        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-10',
                'tipe_order' => 'bengkel',
                'nama_pekerjaan' => 'Tes Berat Nol',
                'material_contract_id' => $materialContract->id,
                'service_contract_id' => $serviceContract->id,
                'nama_material_bekas' => 'Plat MS Bekas',
                'bentuk_material' => 'manual',
                'berat_kg' => 0,
            ])
            ->assertSessionHasErrors('berat_kg');

        // Standard profile (Siku L50, 1050mm x 5 = 16.100 Kg) + save_and_add_more=1 flashes prefill_scrap_order!
        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-10',
                'order_id' => $order->id,
                'tipe_order' => 'bengkel',
                'sumber_material' => 'material_bekas',
                'material_contract_id' => $materialContract->id,
                'service_contract_id' => $serviceContract->id,
                'nama_material_bekas' => 'Besi Siku L50x50 Eks Bongkaran',
                'bentuk_material' => 'profil_standar',
                'profile_group' => 'besi_siku',
                'profile_code' => 'SIKU_50',
                'panjang_mm' => 1050,
                'qty' => 5,
                'save_and_add_more' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('prefill_scrap_order', fn (array $prefill): bool => $prefill['nomor_order'] === '17059988'
                && $prefill['nama_pekerjaan'] === 'Pemasangan Frame Baliho'
                && $prefill['material_contract_id'] === (string) $materialContract->id
                && $prefill['service_contract_id'] === (string) $serviceContract->id
                && $prefill['bentuk_material'] === 'profil_standar');

        $bengkelUsage = ScrapMaterialUsage::query()->where('order_id', $order->id)->firstOrFail();
        // 16.1 Kg x (20812.50 + 8333.56 = 29146.06) = Rp 469,251.57
        $this->assertSame('16.100', (string) $bengkelUsage->berat_kg);
        $this->assertSame('29146.06', (string) $bengkelUsage->snapshot_harga_satuan_efektif);
        $this->assertSame('469251.57', (string) $bengkelUsage->total_penghematan);

        // Master contract price changes -> historical snapshot remains immutable on edit
        $materialContract->update([
            'harga_satuan' => 55000.00,
        ]);

        $this->actingAs($superAdmin)
            ->put(route('admin.efficiency.scrap.update', $bengkelUsage), [
                'tanggal' => '2026-12-10',
                'order_id' => $order->id,
                'tipe_order' => 'bengkel',
                'sumber_material' => 'material_bekas',
                'material_contract_id' => $materialContract->id,
                'service_contract_id' => $serviceContract->id,
                'nama_material_bekas' => 'Besi Siku L50x50 Eks Bongkaran (Revisi Catatan)',
                'bentuk_material' => 'profil_standar',
                'profile_group' => 'besi_siku',
                'profile_code' => 'SIKU_50',
                'panjang_mm' => 1050,
                'qty' => 5,
            ])
            ->assertRedirect();

        $bengkelUsage->refresh();
        $this->assertSame('20812.50', (string) $bengkelUsage->snapshot_harga_material);
        $this->assertSame('469251.57', (string) $bengkelUsage->total_penghematan);
    }

    public function test_os_labor_cost_and_net_efficiency_formula_match_excel_pivot_sheet(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        // Replicate Excel PIVOT row 6 (July):
        // Potensi Biaya Pihak Ke-3 = 227,860,893.19 (e.g. 150,000,000 Scrap + 77,860,893.19 Fabrikasi Baru)
        ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-07-10',
            'nomor_order' => '17050001',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => 'Fabrikasi Scrap Chute',
            'nama_material_bekas' => 'Plat MS Bekas',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 1000,
            'snapshot_harga_material' => 100000,
            'snapshot_harga_consumable' => 25000,
            'snapshot_harga_upah' => 25000,
            'snapshot_harga_satuan_efektif' => 150000,
            'total_penghematan' => 150000000.00,
            'created_by' => $superAdmin->id,
        ]);

        ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-07-15',
            'nomor_order' => '17050002',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BARU,
            'nama_pekerjaan' => 'Fabrikasi Plate Safety Water Spray',
            'nama_material_bekas' => 'Wear Plate Baru',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 500,
            'snapshot_harga_material' => 100000,
            'snapshot_harga_consumable' => 30000,
            'snapshot_harga_upah' => 25721.786,
            'snapshot_harga_satuan_efektif' => 155721.79,
            'total_penghematan' => 77860893.19,
            'created_by' => $superAdmin->id,
        ]);

        // Consumable July = 25,875,600.00
        WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-07-20',
            'nama_barang' => 'ELECTRODA 7018',
            'kategori' => 'Kawat Las',
            'satuan' => 'Kg',
            'qty' => 100,
            'harga_satuan' => 258756.00,
            'total_biaya' => 25875600.00,
            'sumber' => WorkshopConsumableUsage::SUMBER_MANUAL,
            'created_by' => $superAdmin->id,
        ]);

        // Before OS cost is entered -> Dashboard shows "Biaya OS belum diinput" without error
        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'dashboard', 'year' => 2026, 'month' => 7]))
            ->assertOk()
            ->assertSee('Biaya OS belum diinput');

        // Input Biaya OS July: 25 personil x Rp 3,400,000 + Lembur Rp 8,668,300 = Rp 93,668,300 (Exact Excel PIVOT B6)
        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.os-cost.upsert'), [
                'year' => 2026,
                'month' => 7,
                'jumlah_personil' => 25,
                'gaji_pokok_per_personil' => 3400000,
                'lembur_fabrikasi' => 8668300,
                'lembur_refurbish' => 0,
                'catatan' => 'Fabrikasi 23 org, Refurbish 2 org',
            ])
            ->assertRedirect();

        $analytics = app(WorkshopEfficiencyAnalyticsService::class);
        $recapJuly = $analytics->buildMonthlyRecap(2026, 7, 'all', 'all');

        $this->assertSame(227860893.19, $recapJuly['totals']['scrap_total_rp']);
        $this->assertSame(150000000.00, $recapJuly['totals']['scrap_only_rp']);
        $this->assertSame(77860893.19, $recapJuly['totals']['new_material_rp']);
        $this->assertSame(93668300.00, $recapJuly['totals']['os_total_rp']);
        $this->assertSame(25875600.00, $recapJuly['totals']['consumable_total_rp']);
        // Exact Excel PIVOT N6: 227,860,893.19 - (93,668,300 + 25,875,600) = 108,316,993.19
        $this->assertSame(108316993.19, $recapJuly['totals']['net_efficiency_rp']);

        // Copy Biaya OS from July -> August ("Salin dari Bulan Sebelumnya")
        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.os-cost.copy-previous'), [
                'year' => 2026,
                'month' => 8,
            ])
            ->assertRedirect();

        $augustOs = WorkshopOsLaborCost::query()->where('year', 2026)->where('month', 8)->firstOrFail();
        $this->assertSame(25, $augustOs->jumlah_personil);
        $this->assertSame('93668300.00', (string) $augustOs->total_biaya_os);
    }

    public function test_consumable_sync_matches_authentic_excel_uids_and_prevents_duplicates(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        $this->seed(WorkshopEfficiencyMasterSeeder::class);

        $fakeSheetRows = [
            [
                'INPUT DATE' => '15/12/2026 08:30:00',
                'UID' => 'SI00016766',
                'DESC.' => 'OXYGEN',
                'CATEGORY' => 'CONSUMABLE',
                'INPUT TYPE' => 'STOCK OUT',
                'QTY' => 5,
                'TUJUAN PENGGUNAAN' => 'Cutting Torch',
                'JENIS PERMINTAAN' => 'HARIAN',
                'INPUT BY' => 'Akbar',
            ],
            [
                'INPUT DATE' => '16/12/2026 09:00:00',
                'UID' => '618-000083',
                'DESC.' => 'GRINDING STONE: 4IN',
                'CATEGORY' => 'CONSUMABLE',
                'INPUT TYPE' => 'KELUAR',
                'QTY' => 10,
                'TUJUAN PENGGUNAAN' => 'Gerinda Las',
                'JENIS PERMINTAAN' => 'HARIAN',
                'INPUT BY' => 'Dahlan',
            ],
            [
                'INPUT DATE' => '17/12/2026 10:00:00',
                'UID' => 'SI99999999',
                'DESC.' => 'SARUNG TANGAN LAS KULIT',
                'CATEGORY' => 'CONSUMABLE',
                'INPUT TYPE' => 'OUT',
                'QTY' => 4,
                'TUJUAN PENGGUNAAN' => 'APD Las',
                'JENIS PERMINTAAN' => 'HARIAN',
                'INPUT BY' => 'Dahlan',
            ],
            [
                'INPUT DATE' => '17/12/2026 11:00:00',
                'UID' => 'SI00016766',
                'DESC.' => 'OXYGEN',
                'CATEGORY' => 'CONSUMABLE',
                'INPUT TYPE' => 'STOCK IN',
                'QTY' => 50,
                'TUJUAN PENGGUNAAN' => 'Restock',
                'JENIS PERMINTAAN' => '-',
                'INPUT BY' => 'Admin',
            ],
        ];

        $this->mock(GoogleSheetsReader::class, function (MockInterface $mock) use ($fakeSheetRows): void {
            $mock->shouldReceive('historyConsumable')
                ->twice()
                ->andReturn($fakeSheetRows);
        });

        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.consumable.sync'), [
                'year' => 2026,
                'month' => 12,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $msg): bool => str_contains($msg, '3 data baru berhasil ditarik'));

        // OXYGEN matched via UID SI00016766 -> OXIGEN @ Rp 77,615 x 5 = Rp 388,075 (exact Excel PEMAKAIAN BMS G10!)
        $this->assertDatabaseHas('workshop_consumable_usages', [
            'uid_appsheet' => 'SI00016766',
            'harga_satuan' => 77615.00,
            'total_biaya' => 388075.00,
        ]);

        // GRINDING STONE: 4IN matched via UID 618-000083 -> G.STONE 4 INCH @ Rp 6,500 x 10 = Rp 65,000
        $this->assertDatabaseHas('workshop_consumable_usages', [
            'uid_appsheet' => '618-000083',
            'harga_satuan' => 6500.00,
            'total_biaya' => 65000.00,
        ]);

        // Re-sync does not duplicate
        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.consumable.sync'), [
                'year' => 2026,
                'month' => 12,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $msg): bool => str_contains($msg, '0 data baru berhasil ditarik') && str_contains($msg, '3 dilewati karena duplikat'));

        $this->assertSame(3, WorkshopConsumableUsage::query()->count());
    }

    public function test_dashboard_rekap_tabs_and_all_three_pdf_endpoints_render_successfully(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-12-12',
            'nomor_order' => '17051234',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => 'Pembuatan Support Belt Conveyor',
            'unit_kerja' => 'Packer Maintenance',
            'nama_material_bekas' => 'Besi Siku L70 Bekas',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_PROFIL_STANDAR,
            'dimensi_json' => ['profile_group' => 'besi_siku', 'profile_code' => 'SIKU_70', 'panjang_mm' => 6000, 'qty' => 1],
            'berat_kg' => 45.0,
            'snapshot_harga_material' => 20812.50,
            'snapshot_harga_consumable' => 3733.56,
            'snapshot_harga_upah' => 4600.00,
            'snapshot_harga_satuan_efektif' => 29146.06,
            'total_penghematan' => 1311572.70,
            'created_by' => $superAdmin->id,
        ]);

        WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-12-12',
            'nama_barang' => 'G.STONE 4 INCH',
            'kategori' => 'Gerinda',
            'satuan' => 'Pcs',
            'qty' => 20,
            'harga_satuan' => 6500.00,
            'total_biaya' => 130000.00,
            'sumber' => WorkshopConsumableUsage::SUMBER_MANUAL,
            'created_by' => $superAdmin->id,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'dashboard', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('GENERAL EFISIENSI &amp; MATERIAL BEKAS', false)
            ->assertSee('MATERIAL BEKAS (SCRAP)')
            ->assertSee('PENGHEMATAN BIAYA')
            ->assertSee('CONSUMABLE BULANAN')
            ->assertSee('TOP 5 CONSUMABLE BULAN INI')
            ->assertSee('PEMAKAIAN MATERIAL BEKAS TERBARU');

        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('Order &amp; Tanggal', false)
            ->assertSee('17051234')
            ->assertSee('Total Periode');

        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'rekap-pdf', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('Pusat Cetak Laporan PDF')
            ->assertSee('Cetak PDF Material Bekas per Order')
            ->assertSee('Cetak PDF Consumable Bengkel Bulanan')
            ->assertSee('Cetak PDF Laporan Gabungan');

        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'master-harga', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('Harga Pembanding Kontrak')
            ->assertSee('Harga Consumable');

        foreach ([
            route('admin.efficiency.pdf.scrap', ['year' => 2026, 'month' => 12]),
            route('admin.efficiency.pdf.consumable', ['year' => 2026, 'month' => 12]),
            route('admin.efficiency.pdf.combined', ['year' => 2026, 'month' => 12]),
        ] as $pdfUrl) {
            $response = $this->actingAs($superAdmin)->get($pdfUrl);
            $response->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        }
    }

    public function test_consumable_grouped_view_merges_same_items_and_setting_price_syncs_master_and_all_rows(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        $firstUsage = WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-12-28',
            'uid_appsheet' => 'BMS-C01',
            'nama_barang' => 'METERAN 5M',
            'kategori' => 'PERALATAN KHUSUS',
            'satuan' => 'Pcs',
            'qty' => 1,
            'harga_satuan' => 0,
            'total_biaya' => 0,
            'sumber' => WorkshopConsumableUsage::SUMBER_HISTORY_CONSUMABLE,
            'external_hash' => hash('sha256', 'meteran-1'),
        ]);

        WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-12-17',
            'uid_appsheet' => 'BMS-C01',
            'nama_barang' => 'METERAN 5M',
            'kategori' => 'PERALATAN KHUSUS',
            'satuan' => 'Pcs',
            'qty' => 2,
            'harga_satuan' => 0,
            'total_biaya' => 0,
            'sumber' => WorkshopConsumableUsage::SUMBER_HISTORY_CONSUMABLE,
            'external_hash' => hash('sha256', 'meteran-2'),
        ]);

        // Default grouped view merges the 2 transactions into 1 item row
        $groupedResponse = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'consumable', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('Rekap per Barang')
            ->assertSee('Rincian Harian')
            ->assertSee('METERAN 5M')
            ->assertSee('2x');

        $groupedItems = $groupedResponse->viewData('consumableGrouped');
        $this->assertCount(1, $groupedItems);
        $this->assertSame(3.0, (float) $groupedItems->first()['total_qty']);
        $this->assertSame(2, $groupedItems->first()['transaksi_count']);

        // Detail view shows both individual rows
        $detailResponse = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'consumable', 'year' => 2026, 'month' => 12, 'consumable_view' => 'detail']))
            ->assertOk();
        $this->assertSame(2, $detailResponse->viewData('consumableUsages')->total());

        // Set item price once from grouped modal -> saves to Master Harga & updates all rows in month
        $this->actingAs($superAdmin)
            ->post(route('admin.efficiency.consumable.set-item-price'), [
                'year' => 2026,
                'month' => 12,
                'nama_barang' => 'METERAN 5M',
                'uid_appsheet' => 'BMS-C01',
                'kategori' => 'PERALATAN KHUSUS',
                'satuan' => 'Pcs',
                'harga_satuan' => 20000,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('workshop_consumable_prices', [
            'uid_appsheet' => 'BMS-C01',
            'nama_barang' => 'METERAN 5M',
            'harga_satuan' => 20000.00,
            'is_active' => 1,
        ]);

        $this->assertSame(0, WorkshopConsumableUsage::query()->where('nama_barang', 'METERAN 5M')->where('harga_satuan', '<=', 0)->count());
        $this->assertSame(60000.0, round((float) WorkshopConsumableUsage::query()->where('nama_barang', 'METERAN 5M')->sum('total_biaya'), 2));

        // Add another Rp 0 row later, edit 1 row with sync_to_master=1 -> auto-fills the other Rp 0 row too
        $extraZero = WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-12-29',
            'uid_appsheet' => 'BMS-C01',
            'nama_barang' => 'METERAN 5M',
            'kategori' => 'PERALATAN KHUSUS',
            'satuan' => 'Pcs',
            'qty' => 1,
            'harga_satuan' => 0,
            'total_biaya' => 0,
            'sumber' => WorkshopConsumableUsage::SUMBER_HISTORY_CONSUMABLE,
            'external_hash' => hash('sha256', 'meteran-3'),
        ]);

        $this->actingAs($superAdmin)
            ->put(route('admin.efficiency.consumable.update', $firstUsage), [
                'tanggal' => '2026-12-28',
                'nama_barang' => 'METERAN 5M',
                'kategori' => 'PERALATAN KHUSUS',
                'satuan' => 'Pcs',
                'qty' => 1,
                'harga_satuan' => 25000,
                'sync_to_master' => 1,
            ])
            ->assertRedirect();

        $extraZero->refresh();
        $this->assertSame(25000.0, (float) $extraZero->harga_satuan);
        $this->assertSame(25000.0, (float) $extraZero->total_biaya);
    }

    public function test_pdf_resolves_machine_workshop_manager_instead_of_other_workshop_section_manager(): void
    {
        $otherManager = User::factory()->create([
            'name' => 'Manager Seksi Lain',
            'role' => User::ROLE_APPROVER,
        ]);
        $machineWorkshopManager = User::factory()->create([
            'name' => 'Manager Machine Workshop Asli',
            'role' => User::ROLE_APPROVER,
        ]);

        $department = Department::query()->create(['name' => 'Dept. of Project Management & Main Support']);
        $workshopUnit = UnitWork::query()->create([
            'department_id' => $department->id,
            'name' => 'Workshop',
        ]);
        UnitWorkSection::query()->create([
            'unit_work_id' => $workshopUnit->id,
            'name' => 'Electrical Workshop',
            'manager_id' => $otherManager->id,
        ]);
        UnitWorkSection::query()->create([
            'unit_work_id' => $workshopUnit->id,
            'name' => 'Machine Workshop',
            'manager_id' => $machineWorkshopManager->id,
        ]);

        $controller = app(WorkshopEfficiencyController::class);
        $method = new ReflectionMethod($controller, 'resolveWorkshopManagerName');

        $this->assertSame('Manager Machine Workshop Asli', $method->invoke($controller));
    }

    public function test_efficiency_index_lazy_loads_data_per_active_tab(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        $contract = FabricationConstructionContract::query()->create([
            'tahun' => 2026,
            'jenis_item' => FabricationConstructionContract::JENIS_MATERIAL,
            'sub_jenis_item' => 'PLATE WORK',
            'kategori_item' => 'Mild Steel',
            'nama_item' => 'Plat MS Lazy Test',
            'satuan' => 'Kg',
            'harga_satuan' => 20000,
        ]);

        WorkshopConsumablePrice::query()->create([
            'nama_barang' => 'KAWAT LAS LAZY',
            'kategori' => 'Kawat Las',
            'satuan' => 'Kg',
            'harga_satuan' => 30000,
            'is_active' => true,
        ]);

        ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-12-10',
            'nomor_order' => '17059901',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => 'Lazy Test Job',
            'material_contract_id' => $contract->id,
            'kode_harga_snapshot' => 'KTR-2026 (Mat)',
            'contract_year_snapshot' => '2026',
            'material_contract_name_snapshot' => $contract->nama_item,
            'nama_material_bekas' => 'Plat 10mm',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 100.0,
            'snapshot_harga_material' => 20000,
            'snapshot_harga_consumable' => 0,
            'snapshot_harga_upah' => 10000,
            'snapshot_harga_satuan_efektif' => 30000,
            'total_penghematan' => 3000000,
            'created_by' => $superAdmin->id,
        ]);

        WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-12-10',
            'nama_barang' => 'KAWAT LAS LAZY',
            'kategori' => 'Kawat Las',
            'satuan' => 'Kg',
            'qty' => 5,
            'harga_satuan' => 30000,
            'total_biaya' => 150000,
            'sumber' => WorkshopConsumableUsage::SUMBER_MANUAL,
            'created_by' => $superAdmin->id,
        ]);

        // Dashboard tab: loads dashboard payload, skips scrap pagination, consumable rows, recap, and master lists
        $dashRes = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'dashboard', 'year' => 2026, 'month' => 12]))
            ->assertOk();
        $this->assertSame(2850000.0, (float) $dashRes->viewData('dashboard')['kpi']['net_savings_rp']);
        $this->assertSame(0, $dashRes->viewData('scrapUsages')->total());
        $this->assertSame([], $dashRes->viewData('recap'));
        $this->assertCount(0, $dashRes->viewData('officialContracts'));
        $this->assertSame(1, $dashRes->viewData('stats')['scrap_usages_count']);
        $this->assertSame(1, $dashRes->viewData('stats')['consumable_usages_count']);
        $this->assertSame(1, $dashRes->viewData('stats')['reference_prices_count']);

        // Material Bekas tab: loads scrapUsages & official contracts for calculator, skips recap & consumable rows
        $scrapRes = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => 2026, 'month' => 12]))
            ->assertOk();
        $this->assertSame(1, $scrapRes->viewData('scrapUsages')->total());
        $this->assertSame(2850000.0, (float) $scrapRes->viewData('dashboard')['kpi']['net_savings_rp']);
        $this->assertCount(1, $scrapRes->viewData('materialContracts'));
        $this->assertCount(0, $scrapRes->viewData('consumableGrouped'));
        $this->assertSame([], $scrapRes->viewData('recap'));

        // Consumable tab (grouped): loads grouped only, leaves detail paginator empty
        $consGroupedRes = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'consumable', 'year' => 2026, 'month' => 12, 'consumable_view' => 'grouped']))
            ->assertOk();
        $this->assertCount(1, $consGroupedRes->viewData('consumableGrouped'));
        $this->assertSame(0, $consGroupedRes->viewData('consumableUsages')->total());
        $this->assertSame(1, $consGroupedRes->viewData('consumableDetailCount'));

        // Consumable tab (detail): loads detail paginator only, leaves grouped collection empty
        $consDetailRes = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'consumable', 'year' => 2026, 'month' => 12, 'consumable_view' => 'detail']))
            ->assertOk();
        $this->assertSame(1, $consDetailRes->viewData('consumableUsages')->total());
        $this->assertCount(0, $consDetailRes->viewData('consumableGrouped'));
        $this->assertSame(1, $consDetailRes->viewData('consumableGroupedCount'));

        // Rekap & PDF tab: loads recap only
        $recapRes = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'rekap-pdf', 'year' => 2026, 'month' => 12]))
            ->assertOk();
        $this->assertNotEmpty($recapRes->viewData('recap'));
        $this->assertSame(0, $recapRes->viewData('scrapUsages')->total());
        $this->assertCount(0, $recapRes->viewData('officialContracts'));

        // Master Harga tab: loads live official contracts & consumable prices only
        $masterRes = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'master-harga', 'year' => 2026, 'month' => 12]))
            ->assertOk();
        $this->assertCount(1, $masterRes->viewData('officialContracts'));
        $this->assertCount(1, $masterRes->viewData('consumablePrices'));
        $this->assertSame(0, $masterRes->viewData('scrapUsages')->total());
    }

    public function test_yearly_mode_month_zero_aggregates_full_year_for_html_pdfs_and_excel_export(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        // Month 1 & Month 6 entries in 2026 (plus an entry in 2025 that must be excluded)
        ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-01-15',
            'nomor_order' => '17060001',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => 'Job Januari 2026',
            'nama_material_bekas' => 'Plat MS Jan',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 100,
            'snapshot_harga_material' => 20000,
            'snapshot_harga_consumable' => 5000,
            'snapshot_harga_upah' => 5000,
            'snapshot_harga_satuan_efektif' => 30000,
            'total_penghematan' => 3000000,
            'created_by' => $superAdmin->id,
        ]);

        ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-06-20',
            'nomor_order' => '17060002',
            'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => 'Job Juni 2026',
            'nama_material_bekas' => 'Plat WP Jun',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 50,
            'snapshot_harga_material' => 40000,
            'snapshot_harga_consumable' => 0,
            'snapshot_harga_upah' => 0,
            'snapshot_harga_satuan_efektif' => 40000,
            'total_penghematan' => 2000000,
            'created_by' => $superAdmin->id,
        ]);

        ScrapMaterialUsage::query()->create([
            'tanggal' => '2025-12-20',
            'nomor_order' => '17059999',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => 'Job Tahun Lalu',
            'nama_material_bekas' => 'Plat 2025',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 200,
            'snapshot_harga_material' => 10000,
            'snapshot_harga_consumable' => 0,
            'snapshot_harga_upah' => 0,
            'snapshot_harga_satuan_efektif' => 10000,
            'total_penghematan' => 2000000,
            'created_by' => $superAdmin->id,
        ]);

        WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-02-10',
            'nama_barang' => 'OXIGEN',
            'kategori' => 'Gas Las',
            'satuan' => 'Tbg',
            'qty' => 2,
            'harga_satuan' => 150000,
            'total_biaya' => 300000,
            'sumber' => WorkshopConsumableUsage::SUMBER_MANUAL,
            'created_by' => $superAdmin->id,
        ]);

        WorkshopOsLaborCost::query()->create([
            'year' => 2026,
            'month' => 1,
            'jumlah_personil' => 10,
            'gaji_pokok_per_personil' => 100000,
            'total_gaji_pokok' => 1000000,
            'lembur_fabrikasi' => 100000,
            'lembur_refurbish' => 0,
            'total_biaya_os' => 1100000,
        ]);

        WorkshopOsLaborCost::query()->create([
            'year' => 2026,
            'month' => 6,
            'jumlah_personil' => 10,
            'gaji_pokok_per_personil' => 100000,
            'total_gaji_pokok' => 1000000,
            'lembur_fabrikasi' => 0,
            'lembur_refurbish' => 100000,
            'total_biaya_os' => 1100000,
        ]);

        // Rekap tab with month=0: Potensi 5.000.000 - (OS 2.200.000 + Consumable 300.000) = 2.500.000
        $rekapRes = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'rekap-pdf', 'year' => 2026, 'month' => 0]))
            ->assertOk()
            ->assertSee('Tahun 2026 (Januari – Desember)')
            ->assertSee('Setahun Penuh')
            ->assertSee('Export Excel (.xlsx)')
            ->assertSee('17060001')
            ->assertSee('17060002')
            ->assertDontSee('17059999');

        $totals = $rekapRes->viewData('recap')['totals'];
        $this->assertSame(5000000.0, (float) $totals['scrap_total_rp']);
        $this->assertSame(2200000.0, (float) $totals['os_total_rp']);
        $this->assertSame(300000.0, (float) $totals['consumable_total_rp']);
        $this->assertSame(2500000.0, (float) $totals['net_efficiency_rp']);

        // Dashboard & Consumable tabs also work smoothly in month=0
        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'dashboard', 'year' => 2026, 'month' => 0]))
            ->assertOk()
            ->assertDontSee('0 2026');

        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'dashboard', 'year' => 2024, 'month' => 0]))
            ->assertOk()
            ->assertSee('Belum ada catatan pemakaian material pada periode Setahun Penuh 2024.')
            ->assertDontSee('0 2024');

        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => 2024, 'month' => 0]))
            ->assertOk()
            ->assertSee('Belum ada catatan pemakaian material pada periode Setahun Penuh 2024.')
            ->assertDontSee('0 2024');

        $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'consumable', 'year' => 2026, 'month' => 0]))
            ->assertOk()
            ->assertSee('Sync AppSheet dilakukan per bulan')
            ->assertSee('Atur harga satuan sekaligus tersedia pada mode bulanan')
            ->assertDontSee('Atur Harga Barang Consumable')
            ->assertDontSee('0 2026');

        // All 3 PDF endpoints support month=0 with -2026-tahunan.pdf filename
        foreach ([
            route('admin.efficiency.pdf.scrap', ['year' => 2026, 'month' => 0]),
            route('admin.efficiency.pdf.consumable', ['year' => 2026, 'month' => 0]),
            route('admin.efficiency.pdf.combined', ['year' => 2026, 'month' => 0]),
        ] as $pdfUrl) {
            $pdfRes = $this->actingAs($superAdmin)->get($pdfUrl);
            $pdfRes->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
            $this->assertStringContainsString('-2026-tahunan.pdf', (string) $pdfRes->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());
        }

        // Export Excel (.xlsx) endpoint verification (HTTP 200, MIME type, valid ZIP with 3 worksheets)
        $excelRes = $this->actingAs($superAdmin)
            ->get(route('admin.efficiency.export.excel', ['year' => 2026, 'month' => 0]));

        $excelRes->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $excelRes->headers->get('Content-Type'),
        );
        $this->assertStringContainsString('laporan-efisiensi-bengkel-2026-tahunan.xlsx', (string) $excelRes->headers->get('Content-Disposition'));

        $tmpZip = tempnam(sys_get_temp_dir(), 'test_eff_xlsx_');
        file_put_contents($tmpZip, (string) $excelRes->getContent());

        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($tmpZip) === true);

            foreach ([
                '[Content_Types].xml',
                '_rels/.rels',
                'xl/workbook.xml',
                'xl/_rels/workbook.xml.rels',
                'xl/styles.xml',
                'xl/worksheets/sheet1.xml',
                'xl/worksheets/sheet2.xml',
                'xl/worksheets/sheet3.xml',
            ] as $requiredEntry) {
                $this->assertNotFalse($zip->locateName($requiredEntry), "Missing OOXML entry: {$requiredEntry}");
            }

            $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
            $this->assertStringContainsString('Ringkasan Efisiensi', $workbookXml);
            $this->assertStringContainsString('Material Bekas', $workbookXml);
            $this->assertStringContainsString('Consumable &amp; Biaya OS', $workbookXml);

            $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('Tahun 2026 (Januari – Desember)', $sheet1);
            $this->assertStringContainsString('2500000', $sheet1);

            $sheet2 = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
            $this->assertStringContainsString('17060001', $sheet2);
            $this->assertStringContainsString('17060002', $sheet2);

            $sheet3 = (string) $zip->getFromName('xl/worksheets/sheet3.xml');
            $this->assertStringContainsString('OXIGEN', $sheet3);
            $this->assertStringContainsString('2200000', $sheet3);

            $zip->close();
        } finally {
            @unlink($tmpZip);
        }
    }

    public function test_artisan_sync_consumables_command_imports_data_and_handles_google_errors(): void
    {
        WorkshopConsumablePrice::query()->create([
            'uid_appsheet' => 'SI00016766',
            'nama_barang' => 'OXIGEN',
            'kategori' => 'Gas Las',
            'satuan' => 'Tbg',
            'harga_satuan' => 125000,
            'is_active' => true,
        ]);

        $mockReader = \Mockery::mock(GoogleSheetsReader::class);
        $mockReader->shouldReceive('historyConsumable')
            ->once()
            ->andReturn([
                [
                    'INPUT DATE' => '18/12/2026 08:30:00',
                    'UID' => 'SI00016766',
                    'DESC.' => 'OXYGEN TABUNG',
                    'CATEGORY' => 'Gas Las',
                    'INPUT TYPE' => 'STOCK OUT',
                    'QTY' => '3',
                    'TUJUAN PENGGUNAAN' => 'Potong Plat',
                    'JENIS PERMINTAAN' => 'Rutin',
                    'INPUT BY' => 'Operator',
                ],
            ]);
        $this->app->instance(GoogleSheetsReader::class, $mockReader);

        $this->artisan('woms:sync-consumables', ['--year' => 2026, '--month' => 12])
            ->expectsOutputToContain('imported=1, skipped_duplicate=0, imported_unpriced=0')
            ->assertExitCode(0);

        $this->assertDatabaseHas('workshop_consumable_usages', [
            'uid_appsheet' => 'SI00016766',
            'qty' => 3.000,
            'total_biaya' => 375000.00,
        ]);

        // Error case: GoogleOAuthException returns FAILURE exit code
        $failingReader = \Mockery::mock(GoogleSheetsReader::class);
        $failingReader->shouldReceive('historyConsumable')
            ->once()
            ->andThrow(new GoogleOAuthException('Token Google kedaluwarsa.'));
        $this->app->instance(GoogleSheetsReader::class, $failingReader);

        $this->artisan('woms:sync-consumables', ['--year' => 2026, '--month' => 12])
            ->expectsOutputToContain('Gagal sinkronisasi History Consumable')
            ->assertExitCode(1);
    }

    public function test_dashboard_top_five_consumables_attach_appsheet_thumbnails_and_allow_efficiency_admin_media_access(): void
    {
        $efficiencyAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_ADMIN,
        ]);

        AdminRoleMenuAccess::query()->create([
            'admin_role' => User::ADMIN_ROLE_ADMIN,
            'menu_key' => AdminMenuRegistry::MENU_EFISIENSI_MATERIAL_BEKAS,
        ]);
        app(AdminMenuPermissions::class)->forget();

        WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-12-10',
            'uid_appsheet' => 'BMS-C88',
            'nama_barang' => 'CUTTING TORCH (BLANDER POTONG)',
            'kategori' => 'PERALATAN KHUSUS',
            'satuan' => 'Pcs',
            'qty' => 1,
            'harga_satuan' => 250000,
            'total_biaya' => 250000,
            'sumber' => WorkshopConsumableUsage::SUMBER_HISTORY_CONSUMABLE,
            'created_by' => $efficiencyAdmin->id,
        ]);

        WorkshopConsumableUsage::query()->create([
            'tanggal' => '2026-12-11',
            'uid_appsheet' => null,
            'nama_barang' => 'METERAN 5M',
            'kategori' => 'PERALATAN KHUSUS',
            'satuan' => 'Pcs',
            'qty' => 5,
            'harga_satuan' => 20000,
            'total_biaya' => 100000,
            'sumber' => WorkshopConsumableUsage::SUMBER_MANUAL,
            'created_by' => $efficiencyAdmin->id,
        ]);

        $mockOAuth = \Mockery::mock(GoogleOAuthService::class);
        $mockOAuth->shouldReceive('isConnected')->andReturn(true);
        $mockOAuth->shouldReceive('hasDriveReadScope')->andReturn(true);
        $this->app->instance(GoogleOAuthService::class, $mockOAuth);

        $mockReader = \Mockery::mock(GoogleSheetsReader::class);
        $mockReader->shouldReceive('stockConsumable')->once()->andReturn([
            [
                'UID' => 'BMS-C88',
                'DESC.' => 'CUTTING TORCH (BLANDER POTONG)',
                'CATEGORY' => 'CONSUMABLE',
                'IMG' => 'STOCK CONS BMS_Images/torch.jpg',
            ],
            [
                'UID' => 'BMS-C01',
                'DESC.' => 'METERAN 5M',
                'CATEGORY' => 'CONSUMABLE',
                'IMG' => 'STOCK CONS BMS_Images/meteran.jpg',
            ],
        ]);
        $this->app->instance(GoogleSheetsReader::class, $mockReader);

        $torchKey = str_repeat('1', 64);
        $meteranKey = str_repeat('2', 64);
        $torchUrl = route('admin.appsheet.media.show', ['key' => $torchKey]);
        $meteranUrl = route('admin.appsheet.media.show', ['key' => $meteranKey]);

        $mockMedia = \Mockery::mock(GoogleDriveMediaService::class);
        $mockMedia->shouldReceive('mediaUrl')
            ->once()
            ->with(GoogleDriveMediaService::STOCK_COLLECTION, 'STOCK CONS BMS_Images/torch.jpg', GoogleDriveMediaService::VARIANT_THUMB)
            ->andReturn($torchUrl);
        $mockMedia->shouldReceive('mediaUrl')
            ->once()
            ->with(GoogleDriveMediaService::STOCK_COLLECTION, 'STOCK CONS BMS_Images/meteran.jpg', GoogleDriveMediaService::VARIANT_THUMB)
            ->andReturn($meteranUrl);
        $mockMedia->shouldReceive('media')
            ->once()
            ->with($torchKey)
            ->andReturn(new GoogleDriveMedia('fake-jpg', 'image/jpeg'));
        $this->app->instance(GoogleDriveMediaService::class, $mockMedia);

        // Non-dashboard tab must NOT trigger stockConsumable lookup
        $this->actingAs($efficiencyAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'consumable', 'year' => 2026, 'month' => 12]))
            ->assertOk();

        // Dashboard tab resolves thumbnails for Top 5 consumables
        $response = $this->actingAs($efficiencyAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'dashboard', 'year' => 2026, 'month' => 12]))
            ->assertOk();

        $topConsumables = collect($response->viewData('dashboard')['top_consumables'])->keyBy('nama_barang');
        $this->assertSame($torchUrl, $topConsumables['CUTTING TORCH (BLANDER POTONG)']['image_url']);
        $this->assertSame($meteranUrl, $topConsumables['METERAN 5M']['image_url']);

        // Admin with ONLY efisiensi_material_bekas access can fetch the proxied thumbnail image
        $this->actingAs($efficiencyAdmin)
            ->get($torchUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }
}
