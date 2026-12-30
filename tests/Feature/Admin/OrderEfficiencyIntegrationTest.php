<?php

namespace Tests\Feature\Admin;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\AdminRoleMenuAccess;
use App\Models\Department;
use App\Models\FabricationConstructionContract;
use App\Models\Order;
use App\Models\ScrapMaterialUsage;
use App\Models\UnitWork;
use App\Models\UnitWorkSection;
use App\Models\User;
use App\Models\WorkshopReferencePrice;
use App\Support\AdminMenuPermissions;
use App\Support\AdminMenuRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderEfficiencyIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private UnitWork $unitWork;

    private UnitWorkSection $section;

    private FabricationConstructionContract $materialContract;

    private FabricationConstructionContract $serviceContract;

    private FabricationConstructionContract $latheServiceContract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->superAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);

        $department = Department::query()->create(['name' => 'Dept Integrasi Efisiensi']);
        $this->unitWork = UnitWork::query()->create([
            'department_id' => $department->id,
            'name' => 'Unit Tonasa 4',
        ]);
        $this->section = $this->unitWork->sections()->create([
            'name' => 'Seksi Raw Mill',
        ]);

        $this->materialContract = FabricationConstructionContract::query()->create([
            'tahun' => 2026,
            'jenis_item' => FabricationConstructionContract::JENIS_MATERIAL,
            'sub_jenis_item' => 'PLATE WORK',
            'kategori_item' => 'Mild Steel',
            'nama_item' => 'Plat MS SS400 10mm',
            'satuan' => 'Kg',
            'harga_satuan' => 20000,
        ]);

        $this->serviceContract = FabricationConstructionContract::query()->create([
            'tahun' => 2026,
            'jenis_item' => FabricationConstructionContract::JENIS_JASA_FABRIKASI,
            'sub_jenis_item' => 'FABRIKASI PLATE WORK',
            'kategori_item' => 'Plate Work',
            'nama_item' => 'Jasa Fabrikasi Plate Work <= 12mm',
            'satuan' => 'Kg',
            'harga_satuan' => 15000,
        ]);

        $this->latheServiceContract = FabricationConstructionContract::query()->create([
            'tahun' => 2026,
            'jenis_item' => FabricationConstructionContract::JENIS_JASA_KONSTRUKSI,
            'sub_jenis_item' => 'MACHINING',
            'kategori_item' => 'Bubut',
            'nama_item' => 'Jasa Bubut / Machining',
            'satuan' => 'Jam',
            'harga_satuan' => 175000,
        ]);
    }

    public function test_create_workshop_order_flashes_efficiency_prompt_with_bengkel_type_and_renders_recycle_button(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->post(route('admin.orders.workshop.store'), $this->baseOrderPayload('ORD-BENGKEL-EFF-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]));

        $order = Order::query()->where('nomor_order', 'ORD-BENGKEL-EFF-001')->firstOrFail();

        $response
            ->assertRedirect(route('admin.orders.workshop.index', ['search' => 'ORD-BENGKEL-EFF-001']))
            ->assertSessionHas('work_package_order')
            ->assertSessionHas('efficiency_prompt_order', function (array $prompt) use ($order): bool {
                return (int) $prompt['order_id'] === $order->id
                    && $prompt['nomor_order'] === 'ORD-BENGKEL-EFF-001'
                    && $prompt['tipe_order'] === ScrapMaterialUsage::TIPE_BENGKEL;
            });

        $this->actingAs($this->superAdmin)
            ->get(route('admin.orders.workshop.index', ['search' => 'ORD-BENGKEL-EFF-001']))
            ->assertOk()
            ->assertSee('data-efficiency-order-id="'.$order->id.'"', false)
            ->assertSee('Catat Efisiensi &amp; Material Bekas', false);
    }

    public function test_create_service_order_approved_workshop_jasa_flashes_prompt_and_renders_recycle_button(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->post(route('admin.orders.store'), $this->baseOrderPayload('ORD-JASA-EFF-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]));

        $order = Order::query()->where('nomor_order', 'ORD-JASA-EFF-001')->firstOrFail();

        $response
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('efficiency_prompt_order', function (array $prompt) use ($order): bool {
                return (int) $prompt['order_id'] === $order->id
                    && $prompt['nomor_order'] === 'ORD-JASA-EFF-001'
                    && $prompt['tipe_order'] === ScrapMaterialUsage::TIPE_JASA;
            });

        $this->actingAs($this->superAdmin)
            ->get(route('admin.orders.index', ['search' => 'ORD-JASA-EFF-001']))
            ->assertOk()
            ->assertSee('data-efficiency-order-id="'.$order->id.'"', false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Catat Efisiensi')
            ->assertSee('data-efficiency-order-id="'.$order->id.'"', false);
    }

    public function test_create_service_order_with_non_workshop_jasa_statuses_does_not_flash_prompt_or_show_recycle_button(): void
    {
        $cases = [
            'pending' => [
                'status' => OrderUserNoteStatus::Pending->value,
                'catatan' => 'Menunggu review',
            ],
            'approved_jasa' => [
                'status' => OrderUserNoteStatus::ApprovedJasa->value,
                'catatan' => 'Jasa Fabrikasi',
            ],
            'reject' => [
                'status' => OrderUserNoteStatus::Reject->value,
                'catatan' => 'Ditolak',
            ],
        ];

        $createdIds = [];

        foreach ($cases as $suffix => $case) {
            $nomor = 'ORD-NON-EFF-'.strtoupper($suffix);

            $this->actingAs($this->superAdmin)
                ->post(route('admin.orders.store'), $this->baseOrderPayload($nomor, [
                    'catatan_status' => $case['status'],
                    'catatan' => $case['catatan'],
                ]))
                ->assertSessionMissing('efficiency_prompt_order');

            $createdIds[] = Order::query()->where('nomor_order', $nomor)->value('id');
        }

        $indexHtml = $this->actingAs($this->superAdmin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->getContent();

        foreach ($createdIds as $orderId) {
            $this->assertStringNotContainsString('data-efficiency-order-id="'.$orderId.'"', (string) $indexHtml);
        }
    }

    public function test_edit_service_order_flashes_prompt_only_on_first_transition_to_approved_workshop_jasa_without_existing_scrap(): void
    {
        // 1. Transition pending -> approved_workshop_jasa MUST flash prompt
        $this->actingAs($this->superAdmin)
            ->post(route('admin.orders.store'), $this->baseOrderPayload('ORD-TRANS-001', [
                'catatan_status' => OrderUserNoteStatus::Pending->value,
                'catatan' => 'Awal pending',
            ]))
            ->assertSessionMissing('efficiency_prompt_order');

        $order = Order::query()->where('nomor_order', 'ORD-TRANS-001')->firstOrFail();

        $this->actingAs($this->superAdmin)
            ->put(route('admin.orders.update', $order), $this->baseOrderPayload('ORD-TRANS-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]))
            ->assertSessionHas('efficiency_prompt_order', fn (array $p): bool => (int) $p['order_id'] === $order->id && $p['tipe_order'] === ScrapMaterialUsage::TIPE_JASA);

        // 2. Re-editing an order that is ALREADY approved_workshop_jasa MUST NOT flash prompt again
        $order->refresh();
        $this->actingAs($this->superAdmin)
            ->put(route('admin.orders.update', $order), $this->baseOrderPayload('ORD-TRANS-001', [
                'nama_pekerjaan' => 'Nama Pekerjaan Direvisi',
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]))
            ->assertSessionMissing('efficiency_prompt_order');

        // 3. Transitioning an order that ALREADY has ScrapMaterialUsage MUST NOT flash prompt
        $this->actingAs($this->superAdmin)
            ->post(route('admin.orders.store'), $this->baseOrderPayload('ORD-TRANS-HAS-SCRAP', [
                'catatan_status' => OrderUserNoteStatus::Pending->value,
                'catatan' => 'Awal pending',
            ]));
        $orderWithScrap = Order::query()->where('nomor_order', 'ORD-TRANS-HAS-SCRAP')->firstOrFail();

        ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-12-30',
            'order_id' => $orderWithScrap->id,
            'nomor_order' => $orderWithScrap->nomor_order,
            'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => $orderWithScrap->nama_pekerjaan,
            'nama_material_bekas' => 'Plat MS 8mm',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 25,
            'snapshot_harga_material' => 20000,
            'snapshot_harga_consumable' => 0,
            'snapshot_harga_upah' => 0,
            'snapshot_harga_satuan_efektif' => 20000,
            'total_penghematan' => 500000,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.orders.update', $orderWithScrap), $this->baseOrderPayload('ORD-TRANS-HAS-SCRAP', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]))
            ->assertSessionMissing('efficiency_prompt_order');
    }

    public function test_efficiency_prompt_shows_only_two_actions_and_efficiency_icons_always_show_for_eligible_orders(): void
    {
        $workshopResponse = $this->actingAs($this->superAdmin)
            ->post(route('admin.orders.workshop.store'), $this->baseOrderPayload('ORD-PROMPT-2BTN-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]));

        $workshopOrder = Order::query()->where('nomor_order', 'ORD-PROMPT-2BTN-001')->firstOrFail();

        $workshopResponse->assertSessionHas('efficiency_prompt_order', function (array $prompt) use ($workshopOrder): bool {
            return (int) $prompt['order_id'] === $workshopOrder->id
                && ! array_key_exists('exclusion_url', $prompt);
        });

        $this->actingAs($this->superAdmin)
            ->get(route('admin.orders.workshop.index', ['search' => 'ORD-PROMPT-2BTN-001']))
            ->assertOk()
            ->assertSee('Ingin langsung mencatat material &amp; efisiensi bengkel untuk order ini?', false)
            ->assertSee('Nanti Saja')
            ->assertSee('Catat Material Sekarang')
            ->assertDontSee('Material Baru (Tanpa Efisiensi)')
            ->assertDontSee('sembunyikan ikon efisiensi')
            ->assertSee('data-efficiency-order-id="'.$workshopOrder->id.'"', false);

        $jasaOrder = Order::query()->create([
            ...$this->baseOrderPayload('ORD-PROMPT-2BTN-JASA', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]),
            'created_by' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.orders.index', ['search' => 'ORD-PROMPT-2BTN-JASA']))
            ->assertOk()
            ->assertSee('Nanti Saja')
            ->assertSee('Catat Material Sekarang')
            ->assertDontSee('Material Baru (Tanpa Efisiensi)')
            ->assertDontSee('sembunyikan ikon efisiensi')
            ->assertSee('data-efficiency-order-id="'.$jasaOrder->id.'"', false);
    }

    public function test_store_scrap_with_internal_return_url_redirects_back_and_shows_recorded_indicator(): void
    {
        $order = Order::query()->create([
            ...$this->baseOrderPayload('ORD-SCRAP-RET-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]),
            'created_by' => $this->superAdmin->id,
        ]);

        $returnUrl = '/admin/orders?search=ORD-SCRAP-RET-001';

        $response = $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'form_context' => 'efficiency_scrap',
                '_return_url' => $returnUrl,
                'tanggal' => '2026-12-30',
                'order_id' => $order->id,
                'nomor_order' => $order->nomor_order,
                'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => $order->nama_pekerjaan,
                'unit_kerja' => $order->unit_kerja,
                'seksi' => $order->seksi,
                'material_contract_id' => $this->materialContract->id,
                'nama_material_bekas' => 'Plat MS 10mm Eks Chute',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 125.5,
            ]);

        $response
            ->assertRedirect($returnUrl)
            ->assertSessionHas('efficiency_saved_notice', function (array $notice): bool {
                return str_contains((string) ($notice['url'] ?? ''), 'search=ORD-SCRAP-RET-001')
                    && str_contains((string) ($notice['url'] ?? ''), 'tab=material-bekas')
                    && ($notice['nomor_order'] ?? '') === 'ORD-SCRAP-RET-001';
            });

        $this->assertDatabaseHas('scrap_material_usages', [
            'order_id' => $order->id,
            'nomor_order' => 'ORD-SCRAP-RET-001',
            'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
            'reference_price_id' => null,
            'material_contract_id' => $this->materialContract->id,
            'service_contract_id' => null,
            'contract_year_snapshot' => '2026',
            'material_contract_name_snapshot' => 'Plat MS SS400 10mm',
            'service_contract_name_snapshot' => null,
            'kode_harga_snapshot' => 'KTR-2026 (Mat)',
            'berat_kg' => 125.5,
            'snapshot_harga_material' => 20000.00,
            'snapshot_harga_consumable' => 0.00,
            'snapshot_harga_upah' => 0.00,
            'snapshot_harga_satuan_efektif' => 20000.00,
            'total_penghematan' => 2510000.00,
        ]);

        // Table shows recorded count & Kg tooltip indicator
        $this->actingAs($this->superAdmin)
            ->get($returnUrl)
            ->assertOk()
            ->assertSee('Sudah tercatat 1 item · 125,50 Kg — klik untuk tambah material');
    }

    public function test_store_scrap_with_save_and_add_more_keeps_return_url_and_prefills_order_on_order_page(): void
    {
        $order = Order::query()->create([
            ...$this->baseOrderPayload('ORD-MULTI-ROW-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]),
            'created_by' => $this->superAdmin->id,
        ]);

        $returnUrl = '/admin/orders/workshop/list?search=ORD-MULTI-ROW-001';

        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'form_context' => 'efficiency_scrap',
                '_return_url' => $returnUrl,
                'save_and_add_more' => '1',
                'tanggal' => '2026-12-30',
                'order_id' => $order->id,
                'nomor_order' => $order->nomor_order,
                'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => $order->nama_pekerjaan,
                'unit_kerja' => $order->unit_kerja,
                'seksi' => $order->seksi,
                'material_contract_id' => $this->materialContract->id,
                'service_contract_id' => $this->serviceContract->id,
                'nama_material_bekas' => 'Besi Siku L50',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 40,
            ])
            ->assertRedirect($returnUrl)
            ->assertSessionHas('prefill_scrap_order', function (array $prefill) use ($order, $returnUrl): bool {
                return $prefill['order_id'] === (string) $order->id
                    && $prefill['nomor_order'] === 'ORD-MULTI-ROW-001'
                    && $prefill['return_url'] === $returnUrl
                    && $prefill['contract_year'] === '2026'
                    && $prefill['material_contract_id'] === (string) $this->materialContract->id
                    && $prefill['service_contract_id'] === (string) $this->serviceContract->id
                    && (int) $prefill['existing_count'] === 1
                    && (float) $prefill['existing_total_kg'] === 40.0;
            })
            ->assertSessionHas('efficiency_saved_notice');
    }

    public function test_store_scrap_rejects_external_return_url_and_falls_back_to_efficiency_index(): void
    {
        foreach (['https://evil.example.com/phish', '//evil.example.com/phish'] as $index => $maliciousUrl) {
            $this->actingAs($this->superAdmin)
                ->post(route('admin.efficiency.scrap.store'), [
                    'form_context' => 'efficiency_scrap',
                    '_return_url' => $maliciousUrl,
                    'tanggal' => '2026-12-30',
                    'nomor_order' => 'ORD-SEC-00'.($index + 1),
                    'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                    'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                    'nama_pekerjaan' => 'Tes Anti Open Redirect',
                    'material_contract_id' => $this->materialContract->id,
                    'nama_material_bekas' => 'Plat MS 6mm',
                    'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                    'berat_kg' => 15,
                ])
                ->assertRedirect(route('admin.efficiency.index', [
                    'tab' => 'material-bekas',
                    'year' => 2026,
                    'month' => 12,
                ]));
        }
    }

    public function test_changing_order_status_to_reject_or_approved_jasa_preserves_historical_scrap_records(): void
    {
        $order = Order::query()->create([
            ...$this->baseOrderPayload('ORD-HIST-KEEP-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]),
            'created_by' => $this->superAdmin->id,
        ]);

        $usage = ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-12-30',
            'order_id' => $order->id,
            'nomor_order' => $order->nomor_order,
            'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => $order->nama_pekerjaan,
            'nama_material_bekas' => 'Plat Wear Plate 12mm',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 88.5,
            'snapshot_harga_material' => 20000,
            'snapshot_harga_consumable' => 0,
            'snapshot_harga_upah' => 0,
            'snapshot_harga_satuan_efektif' => 20000,
            'total_penghematan' => 1770000,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.orders.update', $order), $this->baseOrderPayload('ORD-HIST-KEEP-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedJasa->value,
                'catatan' => 'Jasa Fabrikasi',
            ]))
            ->assertRedirect();

        $this->assertDatabaseHas('scrap_material_usages', [
            'id' => $usage->id,
            'order_id' => $order->id,
            'berat_kg' => 88.5,
        ]);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.orders.update', $order->fresh()), $this->baseOrderPayload('ORD-HIST-KEEP-001', [
                'catatan_status' => OrderUserNoteStatus::Reject->value,
                'catatan' => 'Batal dikerjakan',
            ]))
            ->assertRedirect();

        $this->assertDatabaseHas('scrap_material_usages', [
            'id' => $usage->id,
            'order_id' => $order->id,
            'berat_kg' => 88.5,
        ]);
    }

    public function test_admin_without_efficiency_menu_access_does_not_receive_prompt_or_recycle_buttons(): void
    {
        $orderOnlyAdmin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_ADMIN,
        ]);

        AdminRoleMenuAccess::query()->create([
            'admin_role' => User::ADMIN_ROLE_ADMIN,
            'menu_key' => AdminMenuRegistry::MENU_ORDER_BENGKEL,
        ]);
        app(AdminMenuPermissions::class)->forget();

        $this->actingAs($orderOnlyAdmin)
            ->post(route('admin.orders.workshop.store'), $this->baseOrderPayload('ORD-NO-EFF-PERM-001', [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ]))
            ->assertSessionMissing('efficiency_prompt_order');

        $order = Order::query()->where('nomor_order', 'ORD-NO-EFF-PERM-001')->firstOrFail();

        $this->actingAs($orderOnlyAdmin)
            ->get(route('admin.orders.workshop.index', ['search' => 'ORD-NO-EFF-PERM-001']))
            ->assertOk()
            ->assertDontSee('data-efficiency-order-id="'.$order->id.'"', false);
    }

    public function test_validation_error_on_scrap_modal_isolates_errors_from_order_modals_and_inline_user_note_returns_prompt(): void
    {
        $order = Order::query()->create([
            ...$this->baseOrderPayload('ORD-INLINE-NOTE-001', [
                'catatan_status' => OrderUserNoteStatus::Pending->value,
                'catatan' => null,
            ]),
            'created_by' => $this->superAdmin->id,
        ]);

        // Inline updateUserNote pending -> approved_workshop_jasa returns efficiency_prompt_order
        $this->actingAs($this->superAdmin)
            ->patchJson(route('admin.orders.user-note.update', $order), [
                'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
            ])
            ->assertOk()
            ->assertJsonPath('efficiency_prompt_order.order_id', $order->id)
            ->assertJsonPath('efficiency_prompt_order.tipe_order', ScrapMaterialUsage::TIPE_JASA);

        // Validation error (berat_kg = 0) from order page redirects back and isolates error inside calculator modal
        $fromUrl = route('admin.orders.index', ['search' => 'ORD-INLINE-NOTE-001']);
        $this->actingAs($this->superAdmin)
            ->from($fromUrl)
            ->post(route('admin.efficiency.scrap.store'), [
                'form_context' => 'efficiency_scrap',
                '_return_url' => '/admin/orders?search=ORD-INLINE-NOTE-001',
                'tanggal' => '2026-12-30',
                'order_id' => $order->id,
                'nomor_order' => $order->nomor_order,
                'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
                'nama_pekerjaan' => $order->nama_pekerjaan,
                'material_contract_id' => $this->materialContract->id,
                'nama_material_bekas' => 'Plat Kosong',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 0,
            ])
            ->assertRedirect($fromUrl)
            ->assertSessionHasErrors('berat_kg');

        $this->actingAs($this->superAdmin)
            ->get($fromUrl)
            ->assertOk()
            ->assertDontSee('id="flash-error"', false)
            ->assertSee('Periksa kembali data material yang diinput:');
    }

    public function test_order_listings_eager_load_scrap_counts_and_sums_without_n_plus_one_queries(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $order = Order::query()->create([
                ...$this->baseOrderPayload('ORD-N1-00'.$i, [
                    'catatan_status' => OrderUserNoteStatus::ApprovedWorkshopJasa->value,
                    'catatan' => Order::WORKSHOP_REGU_FABRIKASI,
                ]),
                'created_by' => $this->superAdmin->id,
            ]);

            ScrapMaterialUsage::query()->create([
                'tanggal' => '2026-12-30',
                'order_id' => $order->id,
                'nomor_order' => $order->nomor_order,
                'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => $order->nama_pekerjaan,
                'nama_material_bekas' => 'Plat '.$i,
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 10 * $i,
                'snapshot_harga_material' => 20000,
                'snapshot_harga_consumable' => 0,
                'snapshot_harga_upah' => 0,
                'snapshot_harga_satuan_efektif' => 20000,
                'total_penghematan' => 200000 * $i,
                'created_by' => $this->superAdmin->id,
            ]);
        }

        DB::enableQueryLog();
        $this->actingAs($this->superAdmin)->get(route('admin.orders.index'))->assertOk();
        $scrapQueriesOnJasa = collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains($q['query'], 'scrap_material_usages') && ! str_contains($q['query'], 'select "orders".*'))
            ->count();
        DB::flushQueryLog();

        $this->actingAs($this->superAdmin)->get(route('admin.orders.workshop.index'))->assertOk();
        $scrapQueriesOnBengkel = collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_contains($q['query'], 'scrap_material_usages') && ! str_contains($q['query'], 'select "orders".*'))
            ->count();
        DB::disableQueryLog();

        $this->assertSame(0, $scrapQueriesOnJasa, 'OrderController::index must not run per-row scrap_material_usages queries.');
        $this->assertSame(0, $scrapQueriesOnBengkel, 'OrderWorkshopController::index must not run per-row scrap_material_usages queries.');
    }

    public function test_master_harga_tab_displays_live_fabrication_construction_contracts_without_seed_button(): void
    {
        WorkshopReferencePrice::query()->create([
            'kode' => 'DUMMY-EXCEL-999',
            'kategori' => 'Dummy',
            'nama_item' => 'Dummy Item Excel Yang Tidak Boleh Muncul',
            'satuan' => 'Kg',
            'harga_material' => 11111,
            'harga_consumable' => 0,
            'harga_upah' => 0,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.efficiency.index', ['tab' => 'master-harga', 'year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('Plat MS SS400 10mm')
            ->assertSee('Jasa Fabrikasi Plate Work &lt;= 12mm', false)
            ->assertSee('Jasa Bubut / Machining')
            ->assertSee('Kelola di Master Data Kontrak')
            ->assertSee(route('admin.fabrication-construction-contracts.index'), false)
            ->assertDontSee('Muat Harga Standar')
            ->assertDontSee('Tambah Harga Pembanding')
            ->assertDontSee('Dummy Item Excel Yang Tidak Boleh Muncul');

        $this->assertSame(3, $response->viewData('stats')['reference_prices_count']);

        // Filter by jenis_item = MATERIAL shows only material contract
        $this->actingAs($this->superAdmin)
            ->get(route('admin.efficiency.index', [
                'tab' => 'master-harga',
                'year' => 2026,
                'month' => 12,
                'contract_year' => '2026',
                'contract_jenis' => FabricationConstructionContract::JENIS_MATERIAL,
            ]))
            ->assertOk()
            ->assertSee('Plat MS SS400 10mm')
            ->assertDontSee('Jasa Bubut / Machining');
    }

    public function test_official_contract_rules_for_jasa_bengkel_service_only_and_validations(): void
    {
        // 1. Order Jasa with material_contract_id + service_contract_id -> ignores service_contract_id (upah = 0)
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'nomor_order' => 'ORD-KTR-JASA-01',
                'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => 'Fabrikasi Hopper Vendor',
                'material_contract_id' => $this->materialContract->id,
                'service_contract_id' => $this->serviceContract->id,
                'nama_material_bekas' => 'Plat MS 10mm',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 50,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('scrap_material_usages', [
            'nomor_order' => 'ORD-KTR-JASA-01',
            'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
            'reference_price_id' => null,
            'material_contract_id' => $this->materialContract->id,
            'service_contract_id' => null,
            'kode_harga_snapshot' => 'KTR-2026 (Mat)',
            'snapshot_harga_material' => 20000.00,
            'snapshot_harga_consumable' => 0.00,
            'snapshot_harga_upah' => 0.00,
            'snapshot_harga_satuan_efektif' => 20000.00,
            'total_penghematan' => 1000000.00,
        ]);

        // 2. Order Bengkel with material_contract_id + service_contract_id -> sums both
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'nomor_order' => 'ORD-KTR-BENGKEL-BOTH',
                'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => 'Fabrikasi Ducting Bengkel',
                'material_contract_id' => $this->materialContract->id,
                'service_contract_id' => $this->serviceContract->id,
                'nama_material_bekas' => 'Plat MS 10mm Bekas',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 100,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('scrap_material_usages', [
            'nomor_order' => 'ORD-KTR-BENGKEL-BOTH',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'reference_price_id' => null,
            'material_contract_id' => $this->materialContract->id,
            'service_contract_id' => $this->serviceContract->id,
            'contract_year_snapshot' => '2026',
            'material_contract_name_snapshot' => 'Plat MS SS400 10mm',
            'service_contract_name_snapshot' => 'Jasa Fabrikasi Plate Work <= 12mm',
            'kode_harga_snapshot' => 'KTR-2026 (Mat + Jasa)',
            'snapshot_harga_material' => 20000.00,
            'snapshot_harga_consumable' => 0.00,
            'snapshot_harga_upah' => 15000.00,
            'snapshot_harga_satuan_efektif' => 35000.00,
            'total_penghematan' => 3500000.00,
        ]);

        // 3. Order Bengkel with ONLY service_contract_id (e.g. jasa bubut per Jam) -> material = 0
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'nomor_order' => 'ORD-KTR-BENGKEL-JASA-ONLY',
                'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BARU,
                'nama_pekerjaan' => 'Bubut Poros Coupling',
                'service_contract_id' => $this->latheServiceContract->id,
                'nama_material_bekas' => 'Bubut Poros 4 Jam',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 4,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('scrap_material_usages', [
            'nomor_order' => 'ORD-KTR-BENGKEL-JASA-ONLY',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'reference_price_id' => null,
            'material_contract_id' => null,
            'service_contract_id' => $this->latheServiceContract->id,
            'contract_year_snapshot' => '2026',
            'material_contract_name_snapshot' => null,
            'service_contract_name_snapshot' => 'Jasa Bubut / Machining',
            'kode_harga_snapshot' => 'KTR-2026 (Jasa)',
            'snapshot_harga_material' => 0.00,
            'snapshot_harga_consumable' => 0.00,
            'snapshot_harga_upah' => 175000.00,
            'snapshot_harga_satuan_efektif' => 175000.00,
            'total_penghematan' => 700000.00,
        ]);

        // 4a. Validation rejects Order Jasa without material_contract_id
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
                'nama_pekerjaan' => 'Jasa Tanpa Material',
                'nama_material_bekas' => 'Plat MS',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 10,
            ])
            ->assertSessionHasErrors('material_contract_id');

        // 4b. Validation rejects Order Bengkel without both material_contract_id and service_contract_id
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                'nama_pekerjaan' => 'Bengkel Tanpa Kontrak',
                'nama_material_bekas' => 'Plat MS',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 10,
            ])
            ->assertSessionHasErrors('material_contract_id');

        // 4c. Validation rejects wrong jenis_item in material_contract_id
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
                'nama_pekerjaan' => 'Jenis Salah Material',
                'material_contract_id' => $this->serviceContract->id,
                'nama_material_bekas' => 'Plat MS',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 10,
            ])
            ->assertSessionHasErrors('material_contract_id');

        // 4d. Validation rejects wrong jenis_item in service_contract_id
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                'nama_pekerjaan' => 'Jenis Salah Jasa',
                'service_contract_id' => $this->materialContract->id,
                'nama_material_bekas' => 'Plat MS',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 10,
            ])
            ->assertSessionHasErrors('service_contract_id');

        // 5. Unified single-dropdown contract_item_id works for both MATERIAL and JASA FABRIKASI / KONSTRUKSI
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'nomor_order' => 'ORD-SINGLE-MAT-01',
                'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => 'Single Dropdown Material',
                'contract_item_id' => $this->materialContract->id,
                'nama_material_bekas' => 'Plat MS 10mm',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 10,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('scrap_material_usages', [
            'nomor_order' => 'ORD-SINGLE-MAT-01',
            'material_contract_id' => $this->materialContract->id,
            'service_contract_id' => null,
            'snapshot_harga_satuan_efektif' => 20000.00,
            'total_penghematan' => 200000.00,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'nomor_order' => 'ORD-SINGLE-JASA-01',
                'tipe_order' => ScrapMaterialUsage::TIPE_JASA,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => 'Single Dropdown Jasa',
                'contract_item_id' => $this->serviceContract->id,
                'nama_material_bekas' => 'Fabrikasi Plate Work',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 10,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('scrap_material_usages', [
            'nomor_order' => 'ORD-SINGLE-JASA-01',
            'material_contract_id' => null,
            'service_contract_id' => $this->serviceContract->id,
            'snapshot_harga_satuan_efektif' => 15000.00,
            'total_penghematan' => 150000.00,
        ]);
    }

    public function test_historical_snapshot_remains_immutable_after_contract_price_change_and_legacy_edit(): void
    {
        // 1. Official contract snapshot immutability when master contract price is later updated
        $this->actingAs($this->superAdmin)
            ->post(route('admin.efficiency.scrap.store'), [
                'tanggal' => '2026-12-30',
                'nomor_order' => 'ORD-SNAP-OFFICIAL',
                'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => 'Fabrikasi Chute Snapshot',
                'material_contract_id' => $this->materialContract->id,
                'service_contract_id' => $this->serviceContract->id,
                'nama_material_bekas' => 'Plat MS 10mm',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 20,
            ])
            ->assertRedirect();

        $officialUsage = ScrapMaterialUsage::query()->where('nomor_order', 'ORD-SNAP-OFFICIAL')->firstOrFail();
        $this->assertSame('35000.00', (string) $officialUsage->snapshot_harga_satuan_efektif);
        $this->assertSame('700000.00', (string) $officialUsage->total_penghematan);

        // Update master prices in FabricationConstructionContract
        $this->materialContract->update(['harga_satuan' => 99000]);
        $this->serviceContract->update(['harga_satuan' => 88000]);

        $officialUsage->refresh();
        $this->assertSame('20000.00', (string) $officialUsage->snapshot_harga_material);
        $this->assertSame('15000.00', (string) $officialUsage->snapshot_harga_upah);
        $this->assertSame('700000.00', (string) $officialUsage->total_penghematan);

        // Editing notes/material without refresh_price_snapshot keeps historical snapshot untouched
        $this->actingAs($this->superAdmin)
            ->put(route('admin.efficiency.scrap.update', $officialUsage), [
                'tanggal' => '2026-12-30',
                'nomor_order' => 'ORD-SNAP-OFFICIAL',
                'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => 'Fabrikasi Chute Snapshot (Revisi)',
                'material_contract_id' => $this->materialContract->id,
                'service_contract_id' => $this->serviceContract->id,
                'nama_material_bekas' => 'Plat MS 10mm Revisi',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 20,
            ])
            ->assertRedirect();

        $officialUsage->refresh();
        $this->assertSame('20000.00', (string) $officialUsage->snapshot_harga_material);
        $this->assertSame('15000.00', (string) $officialUsage->snapshot_harga_upah);
        $this->assertSame('700000.00', (string) $officialUsage->total_penghematan);

        // 2. Editing a legacy row (only reference_price_id) without selecting new contracts keeps legacy snapshot intact
        $legacyRef = WorkshopReferencePrice::query()->create([
            'kode' => 'LEGACY-MS',
            'kategori' => 'Plate Work',
            'nama_item' => 'Legacy Excel Item',
            'satuan' => 'Kg',
            'harga_material' => 21000,
            'harga_consumable' => 4000,
            'harga_upah' => 5000,
            'is_active' => true,
        ]);

        $legacyUsage = ScrapMaterialUsage::query()->create([
            'tanggal' => '2026-11-15',
            'nomor_order' => 'ORD-LEGACY-001',
            'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
            'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
            'nama_pekerjaan' => 'Pekerjaan Historis Lama',
            'reference_price_id' => $legacyRef->id,
            'kode_harga_snapshot' => 'LEGACY-MS',
            'nama_material_bekas' => 'Plat Lama 8mm',
            'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
            'berat_kg' => 10,
            'snapshot_harga_material' => 21000,
            'snapshot_harga_consumable' => 4000,
            'snapshot_harga_upah' => 5000,
            'snapshot_harga_satuan_efektif' => 30000,
            'total_penghematan' => 300000,
            'created_by' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.efficiency.scrap.update', $legacyUsage), [
                'tanggal' => '2026-11-15',
                'nomor_order' => 'ORD-LEGACY-001',
                'tipe_order' => ScrapMaterialUsage::TIPE_BENGKEL,
                'sumber_material' => ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                'nama_pekerjaan' => 'Pekerjaan Historis Lama (Catatan Diperbarui)',
                'nama_material_bekas' => 'Plat Lama 8mm Revisi',
                'bentuk_material' => ScrapMaterialUsage::BENTUK_MANUAL,
                'berat_kg' => 10,
                'catatan' => 'Keterangan tambahan',
            ])
            ->assertRedirect();

        $legacyUsage->refresh();
        $this->assertSame($legacyRef->id, $legacyUsage->reference_price_id);
        $this->assertNull($legacyUsage->material_contract_id);
        $this->assertNull($legacyUsage->service_contract_id);
        $this->assertSame('LEGACY-MS', $legacyUsage->kode_harga_snapshot);
        $this->assertSame('21000.00', (string) $legacyUsage->snapshot_harga_material);
        $this->assertSame('4000.00', (string) $legacyUsage->snapshot_harga_consumable);
        $this->assertSame('5000.00', (string) $legacyUsage->snapshot_harga_upah);
        $this->assertSame('30000.00', (string) $legacyUsage->snapshot_harga_satuan_efektif);
        $this->assertSame('300000.00', (string) $legacyUsage->total_penghematan);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function baseOrderPayload(string $nomorOrder, array $overrides = []): array
    {
        return array_merge([
            'nomor_order' => $nomorOrder,
            'notifikasi' => 'NOTIF-'.$nomorOrder,
            'nama_pekerjaan' => 'Fabrikasi Chute '.$nomorOrder,
            'unit_kerja' => $this->unitWork->name,
            'seksi' => $this->section->name,
            'deskripsi' => 'Deskripsi pekerjaan '.$nomorOrder,
            'prioritas' => Order::PRIORITY_LOW,
            'tanggal_order' => '2026-12-30',
            'target_selesai' => '2027-01-10',
            'catatan_status' => OrderUserNoteStatus::Pending->value,
            'catatan' => null,
        ], $overrides);
    }
}
