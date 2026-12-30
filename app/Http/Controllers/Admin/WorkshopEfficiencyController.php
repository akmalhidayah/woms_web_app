<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Exceptions\AppSheet\GoogleOAuthException;
use App\Exceptions\AppSheet\GoogleSheetsException;
use App\Http\Controllers\Controller;
use App\Models\FabricationConstructionContract;
use App\Models\Order;
use App\Models\ScrapMaterialUsage;
use App\Models\UnitWorkSection;
use App\Models\User;
use App\Models\WorkshopConsumablePrice;
use App\Models\WorkshopConsumableUsage;
use App\Models\WorkshopOsLaborCost;
use App\Models\WorkshopReferencePrice;
use App\Services\AppSheet\GoogleDriveMediaService;
use App\Services\AppSheet\GoogleOAuthService;
use App\Services\AppSheet\GoogleSheetsReader;
use App\Services\WorkshopEfficiency\HistoryConsumableSyncService;
use App\Services\WorkshopEfficiency\ScrapWeightCalculator;
use App\Services\WorkshopEfficiency\WorkshopEfficiencyAnalyticsService;
use App\Services\WorkshopEfficiency\WorkshopEfficiencyExcelExporter;
use App\Support\AdminMenuRegistry;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\WorkshopEfficiencyMasterSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class WorkshopEfficiencyController extends Controller
{
    private const ALLOWED_TABS = [
        'dashboard',
        'material-bekas',
        'consumable',
        'rekap-pdf',
        'master-harga',
    ];

    public function __construct(
        private readonly ScrapWeightCalculator $calculator,
        private readonly HistoryConsumableSyncService $syncService,
        private readonly WorkshopEfficiencyAnalyticsService $analyticsService,
        private readonly WorkshopEfficiencyExcelExporter $excelExporter,
        private readonly GoogleOAuthService $googleOAuth,
        private readonly GoogleSheetsReader $googleSheetsReader,
        private readonly GoogleDriveMediaService $googleDriveMedia,
    ) {}

    /**
     * Data ringan khusus modal kalkulator material bekas untuk halaman Order & Efisiensi (tanpa query analitik).
     *
     * @return array{
     *     canManageEfficiency: bool,
     *     contractYears: list<int>,
     *     defaultContractYear: int,
     *     allContracts: Collection<int, FabricationConstructionContract>,
     *     materialContracts: Collection<int, FabricationConstructionContract>,
     *     serviceContracts: Collection<int, FabricationConstructionContract>,
     *     densityPresets: list<array<string, mixed>>,
     *     standardProfileGroups: array<string, mixed>
     * }
     */
    public static function calculatorModalViewData(?User $user): array
    {
        $canManageEfficiency = AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_EFISIENSI_MATERIAL_BEKAS);
        $currentYear = (int) now()->year;

        if (! $canManageEfficiency) {
            return [
                'canManageEfficiency' => false,
                'contractYears' => [],
                'defaultContractYear' => $currentYear,
                'allContracts' => collect(),
                'materialContracts' => collect(),
                'serviceContracts' => collect(),
                'densityPresets' => [],
                'standardProfileGroups' => [],
            ];
        }

        $contracts = FabricationConstructionContract::query()
            ->orderByDesc('tahun')
            ->orderBy('jenis_item')
            ->orderBy('sub_jenis_item')
            ->orderBy('kategori_item')
            ->orderBy('nama_item')
            ->get(['id', 'tahun', 'jenis_item', 'sub_jenis_item', 'kategori_item', 'nama_item', 'satuan', 'harga_satuan']);

        $contractYears = $contracts
            ->pluck('tahun')
            ->map(static fn (mixed $year): int => (int) $year)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $defaultContractYear = in_array($currentYear, $contractYears, true)
            ? $currentYear
            : ($contractYears[0] ?? $currentYear);

        $materialContracts = $contracts
            ->filter(static fn (FabricationConstructionContract $item): bool => strtoupper(trim((string) $item->jenis_item)) === FabricationConstructionContract::JENIS_MATERIAL)
            ->values();

        $serviceContracts = $contracts
            ->filter(static fn (FabricationConstructionContract $item): bool => in_array(strtoupper(trim((string) $item->jenis_item)), FabricationConstructionContract::SERVICE_JENIS_ITEMS, true))
            ->values();

        return [
            'canManageEfficiency' => true,
            'contractYears' => $contractYears,
            'defaultContractYear' => $defaultContractYear,
            'allContracts' => $contracts,
            'materialContracts' => $materialContracts,
            'serviceContracts' => $serviceContracts,
            'densityPresets' => ScrapWeightCalculator::densityPresets(),
            'standardProfileGroups' => ScrapWeightCalculator::standardProfileGroups(),
        ];
    }

    public function index(Request $request): View
    {
        [$year, $month, $tipe, $sumber] = $this->resolvePeriodAndTypeFilters($request);

        $activeTab = (string) $request->query('tab', 'dashboard');
        if (! in_array($activeTab, self::ALLOWED_TABS, true)) {
            $activeTab = 'dashboard';
        }

        $search = trim((string) $request->query('search', ''));
        $masterStatus = (string) $request->query('status', 'all');
        if (! in_array($masterStatus, ['all', 'active', 'inactive'], true)) {
            $masterStatus = 'all';
        }
        $contractYearFilter = trim((string) $request->query('contract_year', ''));
        if ($contractYearFilter !== '' && ! ctype_digit($contractYearFilter)) {
            $contractYearFilter = '';
        }
        $rawContractJenis = trim((string) $request->query('contract_jenis', 'all'));
        $allowedContractJenis = [
            FabricationConstructionContract::JENIS_MATERIAL,
            FabricationConstructionContract::JENIS_JASA_FABRIKASI,
            FabricationConstructionContract::JENIS_JASA_KONSTRUKSI,
        ];
        $contractJenisFilter = in_array(strtoupper($rawContractJenis), $allowedContractJenis, true)
            ? strtoupper($rawContractJenis)
            : 'all';

        $consumableView = $request->query('consumable_view') === 'detail' ? 'detail' : 'grouped';

        $scrapPeriodQuery = ScrapMaterialUsage::query()
            ->whereYear('tanggal', $year)
            ->when($month > 0, fn ($query) => $query->whereMonth('tanggal', $month))
            ->when(
                in_array($tipe, [ScrapMaterialUsage::TIPE_BENGKEL, ScrapMaterialUsage::TIPE_JASA], true),
                fn ($query) => $query->where('tipe_order', $tipe),
            )
            ->when(
                in_array($sumber, [ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS, ScrapMaterialUsage::SUMBER_MATERIAL_BARU], true),
                fn ($query) => $query->where('sumber_material', $sumber),
            );

        $consumablePeriodQuery = WorkshopConsumableUsage::query()
            ->whereYear('tanggal', $year)
            ->when($month > 0, fn ($query) => $query->whereMonth('tanggal', $month));

        // Query ringan yang selalu dibutuhkan Hero Header & badge angka tab
        $scrapCount = (clone $scrapPeriodQuery)->count();
        $consumableCount = (clone $consumablePeriodQuery)->count();
        $officialContractsCount = FabricationConstructionContract::query()->count();
        $activeConsumablePricesCount = WorkshopConsumablePrice::query()->where('is_active', true)->count();

        // Fallback aman untuk tab yang tidak aktif
        $dashboard = ['kpi' => ['net_savings_rp' => 0.0], 'trend' => ['months' => [], 'max_value' => 0.0], 'top_consumables' => [], 'latest_scraps' => collect()];
        $recap = [];
        $scrapSummary = [
            'total_kg' => 0.0,
            'bengkel_kg' => 0.0,
            'jasa_kg' => 0.0,
            'scrap_only_kg' => 0.0,
            'scrap_only_rp' => 0.0,
            'new_material_kg' => 0.0,
            'new_material_rp' => 0.0,
            'total_savings' => 0.0,
            'bengkel_savings' => 0.0,
            'jasa_savings' => 0.0,
            'count' => $scrapCount,
            'filtered_count' => $scrapCount,
        ];
        $scrapUsages = new LengthAwarePaginator([], 0, 20, 1, [
            'path' => $request->url(),
            'pageName' => 'scrap_page',
        ]);
        $consumableSummary = [
            'total_cost' => 0.0,
            'total_qty' => 0.0,
            'count' => $consumableCount,
            'missing_price_count' => 0,
            'manual_count' => 0,
            'synced_count' => 0,
        ];
        $consumableUsages = new LengthAwarePaginator([], 0, 25, 1, [
            'path' => $request->url(),
            'pageName' => 'consumable_page',
        ]);
        $consumableGrouped = collect();
        $consumableGroupedCount = 0;
        $consumableDetailCount = $consumableCount;
        $osLaborCost = null;
        $previousOsLaborCost = null;
        $osSummaryDetail = null;
        $contractYears = [];
        $defaultContractYear = (int) now()->year;
        $allContracts = collect();
        $materialContracts = collect();
        $serviceContracts = collect();
        $officialContracts = collect();
        $masterContractYears = [];
        $canManageMasterContracts = false;
        $consumablePrices = collect();
        $activeConsumablePrices = collect();

        // Lazy-load query berat HANYA untuk tab aktif
        if ($activeTab === 'dashboard') {
            $dashboard = $this->analyticsService->buildDashboardPayload($year, $month, $tipe, $sumber);
            $dashboard['top_consumables'] = $this->attachTopConsumableThumbnails($dashboard['top_consumables'] ?? []);
        } elseif ($activeTab === 'material-bekas') {
            $heroKpi = $this->analyticsService->buildHeroKpiSummary($year, $month, $tipe, $sumber);
            $dashboard['kpi'] = $heroKpi;

            $scrapAgg = (clone $scrapPeriodQuery)
                ->selectRaw("
                    COALESCE(SUM(berat_kg), 0) as total_kg,
                    COALESCE(SUM(CASE WHEN tipe_order = 'bengkel' THEN berat_kg ELSE 0 END), 0) as bengkel_kg,
                    COALESCE(SUM(CASE WHEN tipe_order = 'jasa' THEN berat_kg ELSE 0 END), 0) as jasa_kg,
                    COALESCE(SUM(CASE WHEN sumber_material = 'material_baru' THEN 0 ELSE berat_kg END), 0) as scrap_only_kg,
                    COALESCE(SUM(CASE WHEN sumber_material = 'material_baru' THEN 0 ELSE total_penghematan END), 0) as scrap_only_rp,
                    COALESCE(SUM(CASE WHEN sumber_material = 'material_baru' THEN berat_kg ELSE 0 END), 0) as new_material_kg,
                    COALESCE(SUM(CASE WHEN sumber_material = 'material_baru' THEN total_penghematan ELSE 0 END), 0) as new_material_rp,
                    COALESCE(SUM(total_penghematan), 0) as total_savings,
                    COALESCE(SUM(CASE WHEN tipe_order = 'bengkel' THEN total_penghematan ELSE 0 END), 0) as bengkel_savings,
                    COALESCE(SUM(CASE WHEN tipe_order = 'jasa' THEN total_penghematan ELSE 0 END), 0) as jasa_savings
                ")
                ->first();

            $scrapFilteredQuery = (clone $scrapPeriodQuery)
                ->with([
                    'materialContract:id,tahun,jenis_item,nama_item,satuan,harga_satuan',
                    'serviceContract:id,tahun,jenis_item,sub_jenis_item,nama_item,satuan,harga_satuan',
                    'referencePrice:id,kode,nama_item,is_active',
                ])
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($sub) use ($search): void {
                        $sub->where('nomor_order', 'like', "%{$search}%")
                            ->orWhere('nama_pekerjaan', 'like', "%{$search}%")
                            ->orWhere('nama_material_bekas', 'like', "%{$search}%")
                            ->orWhere('unit_kerja', 'like', "%{$search}%")
                            ->orWhere('seksi', 'like', "%{$search}%")
                            ->orWhere('kode_harga_snapshot', 'like', "%{$search}%")
                            ->orWhere('material_contract_name_snapshot', 'like', "%{$search}%")
                            ->orWhere('service_contract_name_snapshot', 'like', "%{$search}%");
                    });
                });

            $scrapUsages = $scrapFilteredQuery
                ->orderByDesc('tanggal')
                ->orderByDesc('id')
                ->paginate(20, ['*'], 'scrap_page')
                ->withQueryString();

            $scrapSummary = [
                'total_kg' => round((float) ($scrapAgg?->total_kg ?? 0), 3),
                'bengkel_kg' => round((float) ($scrapAgg?->bengkel_kg ?? 0), 3),
                'jasa_kg' => round((float) ($scrapAgg?->jasa_kg ?? 0), 3),
                'scrap_only_kg' => round((float) ($scrapAgg?->scrap_only_kg ?? 0), 3),
                'scrap_only_rp' => round((float) ($scrapAgg?->scrap_only_rp ?? 0), 2),
                'new_material_kg' => round((float) ($scrapAgg?->new_material_kg ?? 0), 3),
                'new_material_rp' => round((float) ($scrapAgg?->new_material_rp ?? 0), 2),
                'total_savings' => round((float) ($scrapAgg?->total_savings ?? 0), 2),
                'bengkel_savings' => round((float) ($scrapAgg?->bengkel_savings ?? 0), 2),
                'jasa_savings' => round((float) ($scrapAgg?->jasa_savings ?? 0), 2),
                'count' => $scrapCount,
                'filtered_count' => $scrapUsages->total(),
            ];

            $modalData = self::calculatorModalViewData($request->user());
            $contractYears = $modalData['contractYears'];
            $defaultContractYear = $modalData['defaultContractYear'];
            $allContracts = $modalData['allContracts'];
            $materialContracts = $modalData['materialContracts'];
            $serviceContracts = $modalData['serviceContracts'];
        } elseif ($activeTab === 'consumable') {
            $heroKpi = $this->analyticsService->buildHeroKpiSummary($year, $month, $tipe, $sumber);
            $dashboard['kpi'] = $heroKpi;

            $consumableAgg = (clone $consumablePeriodQuery)
                ->selectRaw("
                    COALESCE(SUM(total_biaya), 0) as total_cost,
                    COALESCE(SUM(qty), 0) as total_qty,
                    COALESCE(SUM(CASE WHEN harga_satuan <= 0 THEN 1 ELSE 0 END), 0) as missing_price_count,
                    COALESCE(SUM(CASE WHEN sumber = 'manual' THEN 1 ELSE 0 END), 0) as manual_count,
                    COALESCE(SUM(CASE WHEN sumber = 'history_consumable' THEN 1 ELSE 0 END), 0) as synced_count
                ")
                ->first();

            $consumableSummary = [
                'total_cost' => round((float) ($consumableAgg?->total_cost ?? 0), 2),
                'total_qty' => round((float) ($consumableAgg?->total_qty ?? 0), 3),
                'count' => $consumableCount,
                'missing_price_count' => (int) ($consumableAgg?->missing_price_count ?? 0),
                'manual_count' => (int) ($consumableAgg?->manual_count ?? 0),
                'synced_count' => (int) ($consumableAgg?->synced_count ?? 0),
            ];

            $consumableFilteredQuery = (clone $consumablePeriodQuery)
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($sub) use ($search): void {
                        $sub->where('nama_barang', 'like', "%{$search}%")
                            ->orWhere('uid_appsheet', 'like', "%{$search}%")
                            ->orWhere('kategori', 'like', "%{$search}%")
                            ->orWhere('tujuan_penggunaan', 'like', "%{$search}%");
                    });
                });

            if ($consumableView === 'detail') {
                $consumableUsages = (clone $consumableFilteredQuery)
                    ->orderByDesc('tanggal')
                    ->orderByDesc('id')
                    ->paginate(25, ['*'], 'consumable_page')
                    ->withQueryString();
                $consumableDetailCount = $consumableUsages->total();
                $consumableGroupedCount = (clone $consumableFilteredQuery)
                    ->get(['nama_barang', 'satuan'])
                    ->groupBy(function (WorkshopConsumableUsage $item): string {
                        $normalizedName = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($item->nama_barang)) ?? trim($item->nama_barang));
                        $normalizedUnit = mb_strtoupper(trim((string) ($item->satuan ?: 'Pcs')));

                        return $normalizedName.'|'.$normalizedUnit;
                    })
                    ->count();
            } else {
                $consumableGrouped = (clone $consumableFilteredQuery)
                    ->orderByDesc('tanggal')
                    ->orderByDesc('id')
                    ->get()
                    ->groupBy(function (WorkshopConsumableUsage $item): string {
                        $normalizedName = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($item->nama_barang)) ?? trim($item->nama_barang));
                        $normalizedUnit = mb_strtoupper(trim((string) ($item->satuan ?: 'Pcs')));

                        return $normalizedName.'|'.$normalizedUnit;
                    })
                    ->map(function ($group): array {
                        /** @var WorkshopConsumableUsage $first */
                        $first = $group->first();
                        $totalQty = round((float) $group->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->qty), 3);
                        $totalBiaya = round((float) $group->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->total_biaya), 2);
                        $nonZeroRow = $group->first(fn (WorkshopConsumableUsage $row): bool => (float) $row->harga_satuan > 0);
                        $zeroPriceCount = $group->filter(fn (WorkshopConsumableUsage $row): bool => (float) $row->harga_satuan <= 0)->count();
                        $uidRow = $group->first(fn (WorkshopConsumableUsage $row): bool => trim((string) ($row->uid_appsheet ?? '')) !== '');
                        $priceIdRow = $group->first(fn (WorkshopConsumableUsage $row): bool => $row->consumable_price_id !== null);
                        $sources = $group->pluck('sumber')->filter()->unique()->values()->all();
                        $displayUnitPrice = $nonZeroRow !== null
                            ? round((float) $nonZeroRow->harga_satuan, 2)
                            : 0.0;

                        return [
                            'nama_barang' => $first->nama_barang,
                            'uid_appsheet' => $uidRow?->uid_appsheet,
                            'consumable_price_id' => $priceIdRow?->consumable_price_id,
                            'kategori' => $first->kategori ?: 'Consumable Bengkel',
                            'satuan' => $first->satuan ?: 'Pcs',
                            'transaksi_count' => $group->count(),
                            'total_qty' => $totalQty,
                            'harga_satuan' => $displayUnitPrice,
                            'total_biaya' => $totalBiaya,
                            'zero_price_count' => $zeroPriceCount,
                            'has_missing_price' => $zeroPriceCount > 0,
                            'sources' => $sources,
                            'latest_date' => $first->tanggal?->format('d/m/Y') ?? '-',
                            'latest_sort' => ($first->tanggal?->format('Y-m-d') ?? '0000-00-00').'-'.str_pad((string) $first->id, 10, '0', STR_PAD_LEFT),
                        ];
                    })
                    ->sortByDesc('latest_sort')
                    ->values();
                $consumableGroupedCount = $consumableGrouped->count();
                $consumableDetailCount = (int) $consumableGrouped->sum('transaksi_count');
            }

            if ($month > 0) {
                $osLaborCost = WorkshopOsLaborCost::query()
                    ->where('year', $year)
                    ->where('month', $month)
                    ->first();
                $previousOsLaborCost = $this->findPreviousOsLaborCost($year, $month);
            } else {
                $osSummaryDetail = $this->analyticsService->resolveOsDetail($year, 0);
            }

            $activeConsumablePrices = WorkshopConsumablePrice::query()
                ->where('is_active', true)
                ->orderBy('kategori')
                ->orderBy('nama_barang')
                ->get();
        } elseif ($activeTab === 'rekap-pdf') {
            $recap = $this->analyticsService->buildMonthlyRecap($year, $month, $tipe, $sumber);
            $dashboard['kpi'] = [
                'net_savings_rp' => $recap['totals']['net_efficiency_rp'] ?? 0.0,
            ];
        } elseif ($activeTab === 'master-harga') {
            $heroKpi = $this->analyticsService->buildHeroKpiSummary($year, $month, $tipe, $sumber);
            $dashboard['kpi'] = $heroKpi;

            $canManageMasterContracts = AdminMenuRegistry::canAccess(
                $request->user(),
                AdminMenuRegistry::MENU_KONTRAK_JASA_FABRIKASI_KONSTRUKSI,
            );

            $masterContractYears = FabricationConstructionContract::query()
                ->select('tahun')
                ->distinct()
                ->orderByDesc('tahun')
                ->pluck('tahun')
                ->map(static fn (mixed $y): int => (int) $y)
                ->values()
                ->all();

            $officialContracts = FabricationConstructionContract::query()
                ->when($contractYearFilter !== '', fn ($query) => $query->where('tahun', (int) $contractYearFilter))
                ->when($contractJenisFilter !== 'all', fn ($query) => $query->where('jenis_item', $contractJenisFilter))
                ->when($search !== '', fn ($query) => $query->search($search))
                ->orderByDesc('tahun')
                ->orderBy('jenis_item')
                ->orderBy('sub_jenis_item')
                ->orderBy('kategori_item')
                ->orderBy('nama_item')
                ->get(['id', 'tahun', 'jenis_item', 'sub_jenis_item', 'kategori_item', 'nama_item', 'satuan', 'harga_satuan']);

            $consumablePrices = WorkshopConsumablePrice::query()
                ->when($masterStatus !== 'all', function ($query) use ($masterStatus): void {
                    $query->where('is_active', $masterStatus === 'active');
                })
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($sub) use ($search): void {
                        $sub->where('nama_barang', 'like', "%{$search}%")
                            ->orWhere('uid_appsheet', 'like', "%{$search}%")
                            ->orWhere('kategori', 'like', "%{$search}%");
                    });
                })
                ->orderBy('kategori')
                ->orderBy('nama_barang')
                ->get();
        }

        return view('admin.efficiency.index', [
            'activeTab' => $activeTab,
            'year' => $year,
            'month' => $month,
            'isYearly' => $month === 0,
            'periodLabel' => WorkshopEfficiencyAnalyticsService::periodLabel($year, $month),
            'periodShortLabel' => WorkshopEfficiencyAnalyticsService::shortPeriodLabel($year, $month),
            'monthOptions' => WorkshopEfficiencyAnalyticsService::monthOptions(),
            'monthFilterOptions' => WorkshopEfficiencyAnalyticsService::monthFilterOptions(),
            'yearOptions' => $this->buildYearOptions($year),
            'tipe' => $tipe,
            'sumber' => $sumber,
            'search' => $search,
            'masterStatus' => $masterStatus,
            'contractYearFilter' => $contractYearFilter,
            'contractJenisFilter' => $contractJenisFilter,
            'dashboard' => $dashboard,
            'recap' => $recap,
            'scrapSummary' => $scrapSummary,
            'consumableSummary' => $consumableSummary,
            'osLaborCost' => $osLaborCost,
            'previousOsLaborCost' => $previousOsLaborCost,
            'osSummaryDetail' => $osSummaryDetail,
            'densityPresets' => ScrapWeightCalculator::densityPresets(),
            'standardProfileGroups' => ScrapWeightCalculator::standardProfileGroups(),
            'scrapUsages' => $scrapUsages,
            'consumableView' => $consumableView,
            'consumableGrouped' => $consumableGrouped,
            'consumableGroupedCount' => $consumableGroupedCount,
            'consumableDetailCount' => $consumableDetailCount,
            'consumableUsages' => $consumableUsages,
            'contractYears' => $contractYears,
            'defaultContractYear' => $defaultContractYear,
            'allContracts' => $allContracts,
            'materialContracts' => $materialContracts,
            'serviceContracts' => $serviceContracts,
            'officialContracts' => $officialContracts,
            'officialContractsCount' => $officialContractsCount,
            'masterContractYears' => $masterContractYears,
            'canManageMasterContracts' => $canManageMasterContracts,
            'consumablePrices' => $consumablePrices,
            'activeConsumablePrices' => $activeConsumablePrices,
            'stats' => [
                'reference_prices_count' => $officialContractsCount,
                'official_contracts_count' => $officialContractsCount,
                'consumable_prices_count' => $activeConsumablePricesCount,
                'scrap_usages_count' => $scrapCount,
                'consumable_usages_count' => $consumableCount,
            ],
        ]);
    }

    public function searchOrders(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $orders = Order::query()
            ->with('orderWorkshop:id,order_id')
            ->when($q !== '', fn ($query) => $query->search($q))
            ->orderByDesc('id')
            ->limit(40)
            ->get(['id', 'nomor_order', 'nama_pekerjaan', 'unit_kerja', 'seksi', 'catatan_status'])
            ->map(fn (Order $order): array => $this->mapOrderLookupItem($order))
            ->values();

        return response()->json(['orders' => $orders]);
    }

    public function storeScrap(Request $request): RedirectResponse
    {
        $payload = $this->validateAndBuildScrapPayload($request);
        $payload['created_by'] = $request->user()?->id;

        $usage = ScrapMaterialUsage::query()->create($payload);

        $safeReturnUrl = $this->resolveSafeInternalReturnUrl(
            is_string($request->input('_return_url')) ? $request->input('_return_url') : null,
            $request,
        );

        $efficiencyLink = route('admin.efficiency.index', [
            'tab' => 'material-bekas',
            'year' => $usage->tanggal->year,
            'month' => $usage->tanggal->month,
            'search' => $usage->nomor_order,
        ]);

        if ($safeReturnUrl !== null) {
            $redirectResponse = redirect()->to($safeReturnUrl);

            if ($request->boolean('save_and_add_more')) {
                $dim = is_array($usage->dimensi_json) ? $usage->dimensi_json : [];
                $existingCount = $usage->order_id
                    ? ScrapMaterialUsage::query()->where('order_id', $usage->order_id)->count()
                    : 0;
                $existingTotalKg = $usage->order_id
                    ? round((float) ScrapMaterialUsage::query()->where('order_id', $usage->order_id)->sum('berat_kg'), 3)
                    : 0.0;

                return $redirectResponse
                    ->with('prefill_scrap_order', [
                        'tanggal' => $usage->tanggal->format('Y-m-d'),
                        'order_id' => $usage->order_id ? (string) $usage->order_id : '',
                        'nomor_order' => (string) ($usage->nomor_order ?? ''),
                        'tipe_order' => $usage->tipe_order,
                        'sumber_material' => $usage->sumber_material ?: ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                        'nama_pekerjaan' => $usage->nama_pekerjaan,
                        'unit_kerja' => (string) ($usage->unit_kerja ?? ''),
                        'seksi' => (string) ($usage->seksi ?? ''),
                        'contract_year' => (string) ($usage->contract_year_snapshot ?? ''),
                        'contract_item_id' => (string) ($usage->material_contract_id ?: ($usage->service_contract_id ?: '')),
                        'material_contract_id' => $usage->material_contract_id ? (string) $usage->material_contract_id : '',
                        'service_contract_id' => $usage->service_contract_id ? (string) $usage->service_contract_id : '',
                        'bentuk_material' => $usage->bentuk_material,
                        'profile_group' => (string) ($dim['profile_group'] ?? 'besi_siku'),
                        'density' => (float) ($dim['density'] ?? ScrapWeightCalculator::DEFAULT_STEEL_DENSITY),
                        'return_url' => $safeReturnUrl,
                        'existing_count' => $existingCount,
                        'existing_total_kg' => $existingTotalKg,
                        'efficiency_url' => $efficiencyLink,
                    ])
                    ->with('efficiency_saved_notice', [
                        'message' => 'Baris material berhasil disimpan. Silakan lanjutkan input baris berikutnya untuk Order yang sama.',
                        'url' => $efficiencyLink,
                        'nomor_order' => (string) ($usage->nomor_order ?? ''),
                    ]);
            }

            return $redirectResponse->with('efficiency_saved_notice', [
                'message' => sprintf(
                    'Pemakaian material bekas untuk Order %s berhasil dicatat (%s Kg).',
                    $usage->nomor_order ?: '-',
                    number_format((float) $usage->berat_kg, 2, ',', '.'),
                ),
                'url' => $efficiencyLink,
                'nomor_order' => (string) ($usage->nomor_order ?? ''),
            ]);
        }

        $redirectResponse = redirect()
            ->route('admin.efficiency.index', [
                'tab' => $request->input('_return_tab', 'material-bekas'),
                'year' => $usage->tanggal->year,
                'month' => $usage->tanggal->month,
            ]);

        if ($request->boolean('save_and_add_more')) {
            $dim = is_array($usage->dimensi_json) ? $usage->dimensi_json : [];

            return $redirectResponse
                ->with('prefill_scrap_order', [
                    'tanggal' => $usage->tanggal->format('Y-m-d'),
                    'order_id' => $usage->order_id ? (string) $usage->order_id : '',
                    'nomor_order' => (string) ($usage->nomor_order ?? ''),
                    'tipe_order' => $usage->tipe_order,
                    'sumber_material' => $usage->sumber_material ?: ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                    'nama_pekerjaan' => $usage->nama_pekerjaan,
                    'unit_kerja' => (string) ($usage->unit_kerja ?? ''),
                    'seksi' => (string) ($usage->seksi ?? ''),
                    'contract_year' => (string) ($usage->contract_year_snapshot ?? ''),
                    'contract_item_id' => (string) ($usage->material_contract_id ?: ($usage->service_contract_id ?: '')),
                    'material_contract_id' => $usage->material_contract_id ? (string) $usage->material_contract_id : '',
                    'service_contract_id' => $usage->service_contract_id ? (string) $usage->service_contract_id : '',
                    'bentuk_material' => $usage->bentuk_material,
                    'profile_group' => (string) ($dim['profile_group'] ?? 'besi_siku'),
                    'density' => (float) ($dim['density'] ?? ScrapWeightCalculator::DEFAULT_STEEL_DENSITY),
                ])
                ->with('success', 'Baris material berhasil disimpan. Silakan lanjutkan input baris berikutnya untuk Order yang sama.');
        }

        return $redirectResponse->with('success', 'Pemakaian material & pekerjaan berhasil dicatat.');
    }

    private function resolveSafeInternalReturnUrl(?string $url, Request $request): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || preg_match('/[\r\n\0\\\\]/', $trimmed) === 1) {
            return null;
        }

        if (str_starts_with($trimmed, '/')) {
            return str_starts_with($trimmed, '//') ? null : $trimmed;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || $host !== strtolower($request->getHost())
            || isset($parts['user'])
            || isset($parts['pass'])
            || ($path !== '' && str_starts_with($path, '//'))) {
            return null;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== (int) $request->getPort()) {
            return null;
        }

        $safePath = $path !== '' ? $path : '/';
        if (! str_starts_with($safePath, '/')) {
            $safePath = '/'.$safePath;
        }

        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) && $parts['fragment'] !== '' ? '#'.$parts['fragment'] : '';

        return $safePath.$query.$fragment;
    }

    public function updateScrap(Request $request, ScrapMaterialUsage $scrapUsage): RedirectResponse
    {
        $payload = $this->validateAndBuildScrapPayload($request, $scrapUsage);
        $scrapUsage->update($payload);

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => $request->input('_return_tab', 'material-bekas'),
                'year' => $scrapUsage->tanggal->year,
                'month' => $scrapUsage->tanggal->month,
            ])
            ->with('success', 'Catatan pemakaian material berhasil diperbarui.');
    }

    public function destroyScrap(Request $request, ScrapMaterialUsage $scrapUsage): RedirectResponse
    {
        $year = $scrapUsage->tanggal?->year ?? now()->year;
        $month = $scrapUsage->tanggal?->month ?? now()->month;
        $scrapUsage->delete();

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => $request->input('_return_tab', 'material-bekas'),
                'year' => $year,
                'month' => $month,
            ])
            ->with('success', 'Catatan pemakaian material berhasil dihapus.');
    }

    public function upsertOsLaborCost(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'jumlah_personil' => ['required', 'integer', 'min:0', 'max:10000'],
            'gaji_pokok_per_personil' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'lembur_fabrikasi' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'lembur_refurbish' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'jumlah_personil.required' => 'Jumlah personil outsourcing wajib diisi.',
            'jumlah_personil.min' => 'Jumlah personil tidak boleh negatif.',
            'gaji_pokok_per_personil.required' => 'Gaji pokok per personil wajib diisi.',
            'gaji_pokok_per_personil.min' => 'Gaji pokok per personil tidak boleh negatif.',
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $personil = (int) $validated['jumlah_personil'];
        $gajiPokok = round((float) $validated['gaji_pokok_per_personil'], 2);
        $lemburFab = round((float) ($validated['lembur_fabrikasi'] ?? 0), 2);
        $lemburRef = round((float) ($validated['lembur_refurbish'] ?? 0), 2);

        $totals = WorkshopOsLaborCost::calculateTotals($personil, $gajiPokok, $lemburFab, $lemburRef);

        WorkshopOsLaborCost::query()->updateOrCreate(
            ['year' => $year, 'month' => $month],
            [
                'jumlah_personil' => $personil,
                'gaji_pokok_per_personil' => $gajiPokok,
                'total_gaji_pokok' => $totals['total_gaji_pokok'],
                'lembur_fabrikasi' => $lemburFab,
                'lembur_refurbish' => $lemburRef,
                'total_biaya_os' => $totals['total_biaya_os'],
                'catatan' => trim((string) ($validated['catatan'] ?? '')) ?: null,
                'updated_by' => $request->user()?->id,
            ],
        );

        $periodLabel = WorkshopEfficiencyAnalyticsService::monthName($month).' '.$year;

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => $request->input('_return_tab', 'consumable'),
                'year' => $year,
                'month' => $month,
            ])
            ->with('success', sprintf(
                'Biaya Tenaga Kerja OS (%s) berhasil disimpan: Rp %s.',
                $periodLabel,
                number_format($totals['total_biaya_os'], 0, ',', '.'),
            ));
    }

    public function copyPreviousOsLaborCost(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $returnTab = (string) $request->input('_return_tab', 'consumable');

        $previous = $this->findPreviousOsLaborCost($year, $month);
        if ($previous === null) {
            return redirect()
                ->route('admin.efficiency.index', [
                    'tab' => $returnTab,
                    'year' => $year,
                    'month' => $month,
                ])
                ->with('error', 'Belum ada data Biaya Tenaga Kerja OS pada bulan-bulan sebelumnya untuk disalin.');
        }

        $totals = WorkshopOsLaborCost::calculateTotals(
            (int) $previous->jumlah_personil,
            (float) $previous->gaji_pokok_per_personil,
            (float) $previous->lembur_fabrikasi,
            (float) $previous->lembur_refurbish,
        );

        $sourceLabel = WorkshopEfficiencyAnalyticsService::monthName($previous->month).' '.$previous->year;
        $targetLabel = WorkshopEfficiencyAnalyticsService::monthName($month).' '.$year;

        WorkshopOsLaborCost::query()->updateOrCreate(
            ['year' => $year, 'month' => $month],
            [
                'jumlah_personil' => (int) $previous->jumlah_personil,
                'gaji_pokok_per_personil' => round((float) $previous->gaji_pokok_per_personil, 2),
                'total_gaji_pokok' => $totals['total_gaji_pokok'],
                'lembur_fabrikasi' => round((float) $previous->lembur_fabrikasi, 2),
                'lembur_refurbish' => round((float) $previous->lembur_refurbish, 2),
                'total_biaya_os' => $totals['total_biaya_os'],
                'catatan' => $previous->catatan ?: ('Disalin dari periode '.$sourceLabel),
                'updated_by' => $request->user()?->id,
            ],
        );

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => $returnTab,
                'year' => $year,
                'month' => $month,
            ])
            ->with('success', sprintf(
                'Biaya Tenaga Kerja OS dari %s berhasil disalin ke %s (Rp %s). Silakan sesuaikan lembur bila perlu.',
                $sourceLabel,
                $targetLabel,
                number_format($totals['total_biaya_os'], 0, ',', '.'),
            ));
    }

    public function syncHistoryConsumable(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $periodLabel = WorkshopEfficiencyAnalyticsService::monthName($month).' '.$year;

        try {
            $result = $this->syncService->syncMonth($year, $month, $request->user()?->id);
        } catch (GoogleOAuthException|GoogleSheetsException $exception) {
            return redirect()
                ->route('admin.efficiency.index', [
                    'tab' => 'consumable',
                    'year' => $year,
                    'month' => $month,
                ])
                ->with('error', 'Gagal menarik History Consumable: '.$exception->getMessage());
        }

        $message = sprintf(
            'Tarik History Consumable (%s) selesai: %d data baru berhasil ditarik, %d dilewati karena duplikat.',
            $periodLabel,
            $result['imported'],
            $result['skipped_duplicate'],
        );

        if ($result['imported_unpriced'] > 0) {
            $message .= sprintf(
                ' Terdapat %d item baru dengan harga Rp 0 (lengkapi di Master Harga lalu klik "Terapkan Harga dari Master").',
                $result['imported_unpriced'],
            );
        }

        if ($result['unpriced_samples'] !== []) {
            $message .= ' Contoh item belum berharga: '.implode(', ', $result['unpriced_samples']).'.';
        }

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => 'consumable',
                'year' => $year,
                'month' => $month,
            ])
            ->with('success', $message);
    }

    public function applyConsumableMasterPrices(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $periodLabel = WorkshopEfficiencyAnalyticsService::monthName($month).' '.$year;

        $result = $this->syncService->applyMasterPricesForMonth($year, $month);

        $message = sprintf(
            'Terapkan Harga dari Master (%s): %d item Rp 0 berhasil diperbarui.',
            $periodLabel,
            $result['updated'],
        );

        if ($result['remaining_unpriced'] > 0) {
            $message .= sprintf(
                ' Masih ada %d item Rp 0 yang belum cocok dengan Master Harga Consumable aktif.',
                $result['remaining_unpriced'],
            );
        }

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => 'consumable',
                'year' => $year,
                'month' => $month,
            ])
            ->with('success', $message);
    }

    public function storeConsumable(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'consumable_price_id' => ['nullable', 'integer', 'exists:workshop_consumable_prices,id'],
            'uid_appsheet' => ['nullable', 'string', 'max:100'],
            'nama_barang' => ['nullable', 'string', 'max:255'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['nullable', 'string', 'max:40'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'harga_satuan' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'tujuan_penggunaan' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'tanggal.required' => 'Tanggal pemakaian consumable wajib diisi.',
            'qty.required' => 'Jumlah (Qty) consumable wajib diisi.',
            'qty.gt' => 'Jumlah (Qty) consumable harus lebih besar dari 0.',
            'harga_satuan.min' => 'Harga satuan tidak boleh bernilai negatif.',
        ]);

        $masterPrice = ! empty($validated['consumable_price_id'])
            ? WorkshopConsumablePrice::query()->find((int) $validated['consumable_price_id'])
            : null;

        $namaBarang = trim((string) ($validated['nama_barang'] ?? '')) ?: ($masterPrice?->nama_barang ?? '');
        if ($namaBarang === '') {
            throw ValidationException::withMessages([
                'nama_barang' => 'Pilih barang dari Master Harga Consumable atau isi Nama Barang.',
            ]);
        }

        $hargaSatuan = isset($validated['harga_satuan']) && $validated['harga_satuan'] !== '' && $validated['harga_satuan'] !== null
            ? round((float) $validated['harga_satuan'], 2)
            : round((float) ($masterPrice?->harga_satuan ?? 0), 2);

        $qty = round((float) $validated['qty'], 3);

        $usage = WorkshopConsumableUsage::query()->create([
            'tanggal' => $validated['tanggal'],
            'consumable_price_id' => $masterPrice?->id,
            'uid_appsheet' => trim((string) ($validated['uid_appsheet'] ?? '')) ?: $masterPrice?->uid_appsheet,
            'nama_barang' => $namaBarang,
            'kategori' => trim((string) ($validated['kategori'] ?? '')) ?: $masterPrice?->kategori,
            'satuan' => trim((string) ($validated['satuan'] ?? '')) ?: ($masterPrice?->satuan ?: 'Pcs'),
            'qty' => $qty,
            'harga_satuan' => $hargaSatuan,
            'total_biaya' => round($qty * $hargaSatuan, 2),
            'tujuan_penggunaan' => trim((string) ($validated['tujuan_penggunaan'] ?? '')) ?: null,
            'sumber' => WorkshopConsumableUsage::SUMBER_MANUAL,
            'external_hash' => null,
            'catatan' => trim((string) ($validated['catatan'] ?? '')) ?: null,
            'created_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => 'consumable',
                'year' => $usage->tanggal->year,
                'month' => $usage->tanggal->month,
            ])
            ->with('success', 'Pemakaian consumable manual berhasil dicatat.');
    }

    public function updateConsumable(Request $request, WorkshopConsumableUsage $consumableUsage): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'consumable_price_id' => ['nullable', 'integer', 'exists:workshop_consumable_prices,id'],
            'uid_appsheet' => ['nullable', 'string', 'max:100'],
            'nama_barang' => ['required', 'string', 'max:255'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:40'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'harga_satuan' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'tujuan_penggunaan' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'tanggal.required' => 'Tanggal pemakaian consumable wajib diisi.',
            'nama_barang.required' => 'Nama barang consumable wajib diisi.',
            'satuan.required' => 'Satuan barang wajib diisi.',
            'qty.gt' => 'Jumlah (Qty) consumable harus lebih besar dari 0.',
            'harga_satuan.min' => 'Harga satuan tidak boleh bernilai negatif.',
        ]);

        $qty = round((float) $validated['qty'], 3);
        $hargaSatuan = round((float) $validated['harga_satuan'], 2);

        $consumableUsage->update([
            'tanggal' => $validated['tanggal'],
            'consumable_price_id' => $validated['consumable_price_id'] ?? $consumableUsage->consumable_price_id,
            'uid_appsheet' => trim((string) ($validated['uid_appsheet'] ?? '')) ?: $consumableUsage->uid_appsheet,
            'nama_barang' => trim($validated['nama_barang']),
            'kategori' => trim((string) ($validated['kategori'] ?? '')) ?: null,
            'satuan' => trim($validated['satuan']),
            'qty' => $qty,
            'harga_satuan' => $hargaSatuan,
            'total_biaya' => round($qty * $hargaSatuan, 2),
            'tujuan_penggunaan' => trim((string) ($validated['tujuan_penggunaan'] ?? '')) ?: null,
            'catatan' => trim((string) ($validated['catatan'] ?? '')) ?: null,
        ]);

        $message = 'Catatan pemakaian consumable berhasil diperbarui.';

        if ($request->boolean('sync_to_master') && $hargaSatuan > 0) {
            $syncResult = $this->syncService->syncPriceToMasterAndMonth(
                $consumableUsage->tanggal->year,
                $consumableUsage->tanggal->month,
                $consumableUsage->nama_barang,
                $consumableUsage->uid_appsheet,
                $consumableUsage->kategori,
                $consumableUsage->satuan,
                $hargaSatuan,
                false,
            );

            $message = $syncResult['updated_count'] > 0
                ? sprintf(
                    'Catatan diperbarui, harga disimpan ke Master Harga, dan otomatis diterapkan ke %d transaksi lain yang masih Rp 0 pada bulan ini.',
                    $syncResult['updated_count'],
                )
                : 'Catatan diperbarui dan harga disimpan ke Master Harga Consumable.';
        }

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => 'consumable',
                'year' => $consumableUsage->tanggal->year,
                'month' => $consumableUsage->tanggal->month,
                'consumable_view' => $request->input('_consumable_view', 'detail'),
            ])
            ->with('success', $message);
    }

    public function setConsumableItemPrice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'nama_barang' => ['required', 'string', 'max:255'],
            'uid_appsheet' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:40'],
            'harga_satuan' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ], [
            'nama_barang.required' => 'Nama barang consumable wajib diisi.',
            'satuan.required' => 'Satuan barang wajib diisi.',
            'harga_satuan.required' => 'Harga satuan wajib diisi.',
            'harga_satuan.min' => 'Harga satuan tidak boleh bernilai negatif.',
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $hargaSatuan = round((float) $validated['harga_satuan'], 2);

        $result = $this->syncService->syncPriceToMasterAndMonth(
            $year,
            $month,
            $validated['nama_barang'],
            $validated['uid_appsheet'] ?? null,
            $validated['kategori'] ?? null,
            $validated['satuan'],
            $hargaSatuan,
            true,
        );

        $periodLabel = WorkshopEfficiencyAnalyticsService::monthName($month).' '.$year;

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => 'consumable',
                'year' => $year,
                'month' => $month,
                'consumable_view' => $request->input('_consumable_view', 'grouped'),
            ])
            ->with('success', sprintf(
                'Harga %s (Rp %s/%s) berhasil disimpan ke Master Harga dan diterapkan ke %d transaksi pada %s.',
                trim($validated['nama_barang']),
                number_format($hargaSatuan, 0, ',', '.'),
                trim($validated['satuan']),
                $result['updated_count'],
                $periodLabel,
            ));
    }

    public function destroyConsumable(WorkshopConsumableUsage $consumableUsage): RedirectResponse
    {
        $year = $consumableUsage->tanggal?->year ?? now()->year;
        $month = $consumableUsage->tanggal?->month ?? now()->month;
        $consumableUsage->delete();

        return redirect()
            ->route('admin.efficiency.index', [
                'tab' => 'consumable',
                'year' => $year,
                'month' => $month,
            ])
            ->with('success', 'Catatan pemakaian consumable berhasil dihapus.');
    }

    public function storeReferencePrice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:60', 'unique:workshop_reference_prices,kode'],
            'kategori' => ['required', 'string', 'max:80'],
            'nama_item' => ['required', 'string', 'max:255'],
            'satuan' => ['required', 'string', 'max:30'],
            'harga_material' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'harga_consumable' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'harga_upah' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'kode.required' => 'Kode harga pembanding wajib diisi.',
            'kode.unique' => 'Kode harga pembanding sudah terdaftar. Gunakan kode yang berbeda.',
            'kategori.required' => 'Kategori pekerjaan wajib diisi.',
            'nama_item.required' => 'Uraian item pembanding wajib diisi.',
            'satuan.required' => 'Satuan wajib diisi.',
        ]);

        WorkshopReferencePrice::query()->create([
            'kode' => trim($validated['kode']),
            'kategori' => trim($validated['kategori']),
            'nama_item' => trim($validated['nama_item']),
            'satuan' => trim($validated['satuan']),
            'harga_material' => round((float) $validated['harga_material'], 2),
            'harga_consumable' => round((float) $validated['harga_consumable'], 2),
            'harga_upah' => round((float) $validated['harga_upah'], 2),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga'])
            ->with('success', 'Master harga pembanding baru berhasil ditambahkan.');
    }

    public function updateReferencePrice(Request $request, WorkshopReferencePrice $referencePrice): RedirectResponse
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:60', Rule::unique('workshop_reference_prices', 'kode')->ignore($referencePrice->id)],
            'kategori' => ['required', 'string', 'max:80'],
            'nama_item' => ['required', 'string', 'max:255'],
            'satuan' => ['required', 'string', 'max:30'],
            'harga_material' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'harga_consumable' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'harga_upah' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'kode.required' => 'Kode harga pembanding wajib diisi.',
            'kode.unique' => 'Kode harga pembanding sudah digunakan oleh item lain.',
            'kategori.required' => 'Kategori pekerjaan wajib diisi.',
            'nama_item.required' => 'Uraian item pembanding wajib diisi.',
            'satuan.required' => 'Satuan wajib diisi.',
        ]);

        $referencePrice->update([
            'kode' => trim($validated['kode']),
            'kategori' => trim($validated['kategori']),
            'nama_item' => trim($validated['nama_item']),
            'satuan' => trim($validated['satuan']),
            'harga_material' => round((float) $validated['harga_material'], 2),
            'harga_consumable' => round((float) $validated['harga_consumable'], 2),
            'harga_upah' => round((float) $validated['harga_upah'], 2),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $referencePrice->is_active,
        ]);

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga'])
            ->with('success', 'Master harga pembanding berhasil diperbarui (snapshot historis tetap terjaga).');
    }

    public function toggleReferencePrice(WorkshopReferencePrice $referencePrice): RedirectResponse
    {
        $referencePrice->update([
            'is_active' => ! $referencePrice->is_active,
        ]);

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga'])
            ->with('success', sprintf(
                'Item pembanding %s berhasil %s.',
                $referencePrice->kode,
                $referencePrice->is_active ? 'diaktifkan' : 'dinonaktifkan',
            ));
    }

    public function destroyReferencePrice(WorkshopReferencePrice $referencePrice): RedirectResponse
    {
        ScrapMaterialUsage::query()
            ->where('reference_price_id', $referencePrice->id)
            ->update(['reference_price_id' => null]);

        $referencePrice->delete();

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga'])
            ->with('success', 'Item master harga pembanding berhasil dihapus (snapshot transaksi lama tetap aman).');
    }

    public function storeConsumablePrice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'uid_appsheet' => ['nullable', 'string', 'max:100'],
            'nama_barang' => ['required', 'string', 'max:255', 'unique:workshop_consumable_prices,nama_barang'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:40'],
            'harga_satuan' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'nama_barang.required' => 'Nama barang consumable wajib diisi.',
            'nama_barang.unique' => 'Nama barang consumable sudah terdaftar di Master Harga.',
            'satuan.required' => 'Satuan barang wajib diisi.',
            'harga_satuan.required' => 'Harga satuan wajib diisi.',
        ]);

        WorkshopConsumablePrice::query()->create([
            'uid_appsheet' => trim((string) ($validated['uid_appsheet'] ?? '')) ?: null,
            'nama_barang' => trim($validated['nama_barang']),
            'kategori' => trim((string) ($validated['kategori'] ?? '')) ?: null,
            'satuan' => trim($validated['satuan']),
            'harga_satuan' => round((float) $validated['harga_satuan'], 2),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga', 'master_section' => 'consumable'])
            ->with('success', 'Master harga consumable bengkel berhasil ditambahkan.');
    }

    public function updateConsumablePrice(Request $request, WorkshopConsumablePrice $consumablePrice): RedirectResponse
    {
        $validated = $request->validate([
            'uid_appsheet' => ['nullable', 'string', 'max:100'],
            'nama_barang' => ['required', 'string', 'max:255', Rule::unique('workshop_consumable_prices', 'nama_barang')->ignore($consumablePrice->id)],
            'kategori' => ['nullable', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:40'],
            'harga_satuan' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'nama_barang.required' => 'Nama barang consumable wajib diisi.',
            'nama_barang.unique' => 'Nama barang consumable sudah digunakan oleh item lain.',
            'satuan.required' => 'Satuan barang wajib diisi.',
            'harga_satuan.required' => 'Harga satuan wajib diisi.',
        ]);

        $consumablePrice->update([
            'uid_appsheet' => trim((string) ($validated['uid_appsheet'] ?? '')) ?: null,
            'nama_barang' => trim($validated['nama_barang']),
            'kategori' => trim((string) ($validated['kategori'] ?? '')) ?: null,
            'satuan' => trim($validated['satuan']),
            'harga_satuan' => round((float) $validated['harga_satuan'], 2),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $consumablePrice->is_active,
        ]);

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga', 'master_section' => 'consumable'])
            ->with('success', 'Master harga consumable bengkel berhasil diperbarui.');
    }

    public function toggleConsumablePrice(WorkshopConsumablePrice $consumablePrice): RedirectResponse
    {
        $consumablePrice->update([
            'is_active' => ! $consumablePrice->is_active,
        ]);

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga', 'master_section' => 'consumable'])
            ->with('success', sprintf(
                'Consumable %s berhasil %s.',
                $consumablePrice->nama_barang,
                $consumablePrice->is_active ? 'diaktifkan' : 'dinonaktifkan',
            ));
    }

    public function destroyConsumablePrice(WorkshopConsumablePrice $consumablePrice): RedirectResponse
    {
        WorkshopConsumableUsage::query()
            ->where('consumable_price_id', $consumablePrice->id)
            ->update(['consumable_price_id' => null]);

        $consumablePrice->delete();

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga', 'master_section' => 'consumable'])
            ->with('success', 'Item master harga consumable berhasil dihapus.');
    }

    public function seedDefaultPrices(): RedirectResponse
    {
        app(WorkshopEfficiencyMasterSeeder::class)->run();

        return redirect()
            ->route('admin.efficiency.index', ['tab' => 'master-harga'])
            ->with('success', 'Master Harga standar bengkel berhasil dimuat/disinkronkan.');
    }

    public function pdfScrap(Request $request): Response
    {
        [$year, $month, $tipe, $sumber] = $this->resolvePeriodAndTypeFilters($request);
        $recap = $this->analyticsService->buildMonthlyRecap($year, $month, $tipe, $sumber);

        $pdf = Pdf::loadView('admin.efficiency.pdf.scrap', [
            'recap' => $recap,
            'year' => $year,
            'month' => $month,
            'tipeOrder' => $tipe,
            'sumberMaterial' => $sumber,
            'printedBy' => $request->user()?->name ?: 'Admin Section of Workshop',
            'workshopManagerName' => $this->resolveWorkshopManagerName(),
        ])->setPaper('a4', 'landscape');

        $filename = sprintf('rekap-material-bekas-%s.pdf', WorkshopEfficiencyAnalyticsService::filenameSuffix($year, $month));

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    public function pdfConsumable(Request $request): Response
    {
        [$year, $month] = $this->resolvePeriodAndTypeFilters($request);
        $recap = $this->analyticsService->buildMonthlyRecap($year, $month, 'all', 'all');

        $pdf = Pdf::loadView('admin.efficiency.pdf.consumable', [
            'recap' => $recap,
            'year' => $year,
            'month' => $month,
            'printedBy' => $request->user()?->name ?: 'Admin Section of Workshop',
            'workshopManagerName' => $this->resolveWorkshopManagerName(),
        ])->setPaper('a4', 'portrait');

        $filename = sprintf('rekap-consumable-bengkel-%s.pdf', WorkshopEfficiencyAnalyticsService::filenameSuffix($year, $month));

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    public function pdfCombined(Request $request): Response
    {
        [$year, $month, $tipe, $sumber] = $this->resolvePeriodAndTypeFilters($request);
        $recap = $this->analyticsService->buildMonthlyRecap($year, $month, $tipe, $sumber);

        $pdf = Pdf::loadView('admin.efficiency.pdf.combined', [
            'recap' => $recap,
            'year' => $year,
            'month' => $month,
            'tipeOrder' => $tipe,
            'sumberMaterial' => $sumber,
            'printedBy' => $request->user()?->name ?: 'Admin Section of Workshop',
            'workshopManagerName' => $this->resolveWorkshopManagerName(),
        ])->setPaper('a4', 'landscape');

        $filename = sprintf('laporan-gabungan-efisiensi-bengkel-%s.pdf', WorkshopEfficiencyAnalyticsService::filenameSuffix($year, $month));

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    public function exportExcel(Request $request): Response
    {
        [$year, $month, $tipe, $sumber] = $this->resolvePeriodAndTypeFilters($request);
        $recap = $this->analyticsService->buildMonthlyRecap($year, $month, $tipe, $sumber);
        $binary = $this->excelExporter->buildBinary($recap, $year, $month, $tipe, $sumber);

        $filename = sprintf(
            'laporan-efisiensi-bengkel-%s.xlsx',
            WorkshopEfficiencyAnalyticsService::filenameSuffix($year, $month),
        );

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAndBuildScrapPayload(Request $request, ?ScrapMaterialUsage $existing = null): array
    {
        $validProfileCodes = array_keys(ScrapWeightCalculator::flatStandardProfiles());

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'nomor_order' => ['nullable', 'string', 'max:100'],
            'tipe_order' => ['required', 'string', Rule::in([ScrapMaterialUsage::TIPE_BENGKEL, ScrapMaterialUsage::TIPE_JASA])],
            'sumber_material' => ['nullable', 'string', Rule::in([
                ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS,
                ScrapMaterialUsage::SUMBER_MATERIAL_BARU,
            ])],
            'nama_pekerjaan' => ['nullable', 'string', 'max:255'],
            'unit_kerja' => ['nullable', 'string', 'max:150'],
            'seksi' => ['nullable', 'string', 'max:150'],
            'contract_item_id' => ['nullable', 'integer', 'exists:fabrication_construction_contracts,id'],
            'material_contract_id' => ['nullable', 'integer', 'exists:fabrication_construction_contracts,id'],
            'service_contract_id' => ['nullable', 'integer', 'exists:fabrication_construction_contracts,id'],
            'reference_price_id' => ['nullable', 'integer', 'exists:workshop_reference_prices,id'],
            'nama_material_bekas' => ['required', 'string', 'max:255'],
            'bentuk_material' => ['required', 'string', Rule::in([
                ScrapMaterialUsage::BENTUK_MANUAL,
                ScrapMaterialUsage::BENTUK_PLAT,
                ScrapMaterialUsage::BENTUK_PROFIL_STANDAR,
                ScrapMaterialUsage::BENTUK_PIPA,
                ScrapMaterialUsage::BENTUK_ROUND_BAR,
            ])],
            'profile_group' => ['nullable', 'string', 'max:40'],
            'profile_code' => ['nullable', 'string', Rule::in($validProfileCodes)],
            'panjang_mm' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'lebar_mm' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'tebal_mm' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'diameter_luar_mm' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'diameter_mm' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'qty' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'density' => ['nullable', 'numeric', 'gt:0', 'max:30'],
            'berat_kg' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'refresh_price_snapshot' => ['nullable', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'tanggal.required' => 'Tanggal pemakaian material wajib diisi.',
            'tanggal.date' => 'Format tanggal pemakaian tidak valid.',
            'tipe_order.required' => 'Tipe order (Bengkel / Jasa) wajib dipilih.',
            'tipe_order.in' => 'Tipe order harus berupa Order Bengkel atau Order Jasa.',
            'sumber_material.in' => 'Sumber material yang dipilih tidak valid.',
            'contract_item_id.exists' => 'Uraian Item Kontrak yang dipilih tidak ditemukan di Master Data.',
            'material_contract_id.exists' => 'Item Material Kontrak yang dipilih tidak ditemukan di Master Data.',
            'service_contract_id.exists' => 'Item Jasa Kontrak yang dipilih tidak ditemukan di Master Data.',
            'reference_price_id.exists' => 'Kategori harga pembanding yang dipilih tidak ditemukan.',
            'nama_material_bekas.required' => 'Nama material / uraian item wajib diisi.',
            'bentuk_material.required' => 'Bentuk material / metode hitung berat wajib dipilih.',
            'bentuk_material.in' => 'Bentuk material yang dipilih tidak valid.',
            'profile_code.in' => 'Spesifikasi profil baja standar yang dipilih tidak valid.',
            'berat_kg.min' => 'Berat / volume material tidak boleh bernilai negatif.',
        ]);

        $order = ! empty($validated['order_id'])
            ? Order::query()->find((int) $validated['order_id'])
            : null;

        $nomorOrder = trim((string) ($validated['nomor_order'] ?? '')) ?: ($order?->nomor_order ?? null);
        $namaPekerjaan = trim((string) ($validated['nama_pekerjaan'] ?? '')) ?: ($order?->nama_pekerjaan ?? '');

        if ($namaPekerjaan === '') {
            throw ValidationException::withMessages([
                'nama_pekerjaan' => 'Nama pekerjaan wajib diisi (atau pilih Order WOMS yang valid).',
            ]);
        }

        $unitKerja = trim((string) ($validated['unit_kerja'] ?? '')) ?: ($order?->unit_kerja ?? null);
        $seksi = trim((string) ($validated['seksi'] ?? '')) ?: ($order?->seksi ?? null);
        $sumberMaterial = (string) ($validated['sumber_material'] ?? ($existing?->sumber_material ?: ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS));
        $tipeOrder = (string) $validated['tipe_order'];

        $shape = $validated['bentuk_material'];
        $dimensions = $shape === ScrapMaterialUsage::BENTUK_MANUAL
            ? null
            : array_filter([
                'profile_group' => $shape === ScrapMaterialUsage::BENTUK_PROFIL_STANDAR ? ($validated['profile_group'] ?? null) : null,
                'profile_code' => $shape === ScrapMaterialUsage::BENTUK_PROFIL_STANDAR ? ($validated['profile_code'] ?? null) : null,
                'panjang_mm' => isset($validated['panjang_mm']) ? (float) $validated['panjang_mm'] : null,
                'lebar_mm' => isset($validated['lebar_mm']) ? (float) $validated['lebar_mm'] : null,
                'tebal_mm' => isset($validated['tebal_mm']) ? (float) $validated['tebal_mm'] : null,
                'diameter_luar_mm' => isset($validated['diameter_luar_mm']) ? (float) $validated['diameter_luar_mm'] : null,
                'diameter_mm' => isset($validated['diameter_mm']) ? (float) $validated['diameter_mm'] : null,
                'qty' => isset($validated['qty']) ? (float) $validated['qty'] : 1.0,
                'density' => $shape === ScrapMaterialUsage::BENTUK_PROFIL_STANDAR
                    ? null
                    : (isset($validated['density']) ? (float) $validated['density'] : ScrapWeightCalculator::DEFAULT_STEEL_DENSITY),
            ], static fn (mixed $v): bool => $v !== null && $v !== '');

        $beratKg = $this->calculator->calculateWeightKg(
            shape: $shape,
            dimensions: $dimensions ?? [],
            manualWeightKg: isset($validated['berat_kg']) ? (float) $validated['berat_kg'] : null,
        );

        if ($beratKg <= 0) {
            throw ValidationException::withMessages([
                'berat_kg' => 'Berat / volume material (Kg) harus lebih besar dari 0. Lengkapi dimensi kalkulator atau isi berat Kg langsung.',
            ]);
        }

        $contractItemId = ! empty($validated['contract_item_id']) ? (int) $validated['contract_item_id'] : null;
        $materialContractId = ! empty($validated['material_contract_id']) ? (int) $validated['material_contract_id'] : null;
        $rawServiceContractId = ! empty($validated['service_contract_id']) ? (int) $validated['service_contract_id'] : null;
        // Untuk mode 2-dropdown pada Order Jasa, service_contract_id dipaksa null.
        $serviceContractId = $tipeOrder === ScrapMaterialUsage::TIPE_BENGKEL ? $rawServiceContractId : null;
        $refreshSnapshot = $request->boolean('refresh_price_snapshot');

        $isLegacyExisting = $existing !== null && ! $existing->usesOfficialContract();
        $preserveLegacySnapshot = $isLegacyExisting
            && $contractItemId === null
            && $materialContractId === null
            && $serviceContractId === null
            && ! $refreshSnapshot;

        $preserveDeletedOfficialSnapshot = $existing !== null
            && $existing->usesOfficialContract()
            && $existing->material_contract_id === null
            && $existing->service_contract_id === null
            && $contractItemId === null
            && $materialContractId === null
            && $serviceContractId === null
            && ! $refreshSnapshot;

        $useDirectContractItemTotal = false;

        if ($preserveLegacySnapshot || $preserveDeletedOfficialSnapshot) {
            $referencePriceId = $existing->reference_price_id;
            $finalMaterialContractId = $existing->material_contract_id;
            $finalServiceContractId = $tipeOrder === ScrapMaterialUsage::TIPE_BENGKEL ? $existing->service_contract_id : null;
            $kodeSnapshot = $existing->kode_harga_snapshot ?: 'MANUAL';
            $contractYearSnapshot = $existing->contract_year_snapshot;
            $materialNameSnapshot = $existing->material_contract_name_snapshot;
            $serviceNameSnapshot = $tipeOrder === ScrapMaterialUsage::TIPE_BENGKEL ? $existing->service_contract_name_snapshot : null;
            $hargaMaterial = (float) $existing->snapshot_harga_material;
            $hargaConsumable = $tipeOrder === ScrapMaterialUsage::TIPE_BENGKEL ? (float) $existing->snapshot_harga_consumable : 0.0;
            $hargaUpah = $tipeOrder === ScrapMaterialUsage::TIPE_BENGKEL ? (float) $existing->snapshot_harga_upah : 0.0;
        } elseif ($contractItemId !== null) {
            $selectedContract = FabricationConstructionContract::query()->findOrFail($contractItemId);
            $isMaterialItem = strtoupper(trim((string) $selectedContract->jenis_item)) === FabricationConstructionContract::JENIS_MATERIAL;

            $materialContract = $isMaterialItem ? $selectedContract : null;
            $serviceContract = $isMaterialItem ? null : $selectedContract;
            $useDirectContractItemTotal = true;

            $sameSingleContract = $existing !== null
                && $existing->usesOfficialContract()
                && (int) ($existing->material_contract_id ?? 0) === (int) ($materialContract?->id ?? 0)
                && (int) ($existing->service_contract_id ?? 0) === (int) ($serviceContract?->id ?? 0)
                && ! $refreshSnapshot;

            $referencePriceId = null;
            $finalMaterialContractId = $materialContract?->id;
            $finalServiceContractId = $serviceContract?->id;

            if ($sameSingleContract) {
                $kodeSnapshot = $existing->kode_harga_snapshot ?: $this->formatContractCodeSnapshot(
                    $existing->contract_year_snapshot,
                    $materialContract !== null,
                    $serviceContract !== null,
                );
                $contractYearSnapshot = $existing->contract_year_snapshot;
                $materialNameSnapshot = $existing->material_contract_name_snapshot;
                $serviceNameSnapshot = $existing->service_contract_name_snapshot;
                $hargaMaterial = (float) $existing->snapshot_harga_material;
                $hargaConsumable = 0.0;
                $hargaUpah = (float) $existing->snapshot_harga_upah;
            } else {
                $contractYearSnapshot = (string) $selectedContract->tahun;
                $materialNameSnapshot = $materialContract?->nama_item;
                $serviceNameSnapshot = $serviceContract?->nama_item;
                $kodeSnapshot = $this->formatContractCodeSnapshot(
                    $contractYearSnapshot,
                    $materialContract !== null,
                    $serviceContract !== null,
                );
                $hargaMaterial = $materialContract !== null ? round((float) $materialContract->harga_satuan, 2) : 0.0;
                $hargaConsumable = 0.0;
                $hargaUpah = $serviceContract !== null ? round((float) $serviceContract->harga_satuan, 2) : 0.0;
            }
        } else {
            $materialContract = $materialContractId !== null
                ? FabricationConstructionContract::query()->find($materialContractId)
                : null;
            $serviceContract = $serviceContractId !== null
                ? FabricationConstructionContract::query()->find($serviceContractId)
                : null;

            if ($tipeOrder === ScrapMaterialUsage::TIPE_JASA) {
                if ($materialContract === null) {
                    throw ValidationException::withMessages([
                        'material_contract_id' => 'Item Material Kontrak wajib dipilih untuk Order Jasa.',
                    ]);
                }

                if (strtoupper(trim((string) $materialContract->jenis_item)) !== FabricationConstructionContract::JENIS_MATERIAL) {
                    throw ValidationException::withMessages([
                        'material_contract_id' => 'Item Material Kontrak harus berasal dari jenis item MATERIAL.',
                    ]);
                }

                $serviceContract = null;
                $serviceContractId = null;
            } else {
                if ($materialContract === null && $serviceContract === null) {
                    throw ValidationException::withMessages([
                        'material_contract_id' => 'Pilih minimal satu Item Material Kontrak atau Item Jasa Fabrikasi/Konstruksi untuk Order Bengkel.',
                    ]);
                }

                if ($materialContract !== null && strtoupper(trim((string) $materialContract->jenis_item)) !== FabricationConstructionContract::JENIS_MATERIAL) {
                    throw ValidationException::withMessages([
                        'material_contract_id' => 'Item Material Kontrak harus berasal dari jenis item MATERIAL.',
                    ]);
                }

                if ($serviceContract !== null && ! in_array(strtoupper(trim((string) $serviceContract->jenis_item)), FabricationConstructionContract::SERVICE_JENIS_ITEMS, true)) {
                    throw ValidationException::withMessages([
                        'service_contract_id' => 'Item Jasa Kontrak harus berasal dari jenis item JASA FABRIKASI atau JASA PEKERJAAN KONSTRUKSI.',
                    ]);
                }
            }

            $sameOfficialContracts = $existing !== null
                && $existing->usesOfficialContract()
                && (int) ($existing->material_contract_id ?? 0) === (int) ($materialContract?->id ?? 0)
                && (int) ($existing->service_contract_id ?? 0) === (int) ($serviceContract?->id ?? 0)
                && ! $refreshSnapshot;

            $referencePriceId = null;
            $finalMaterialContractId = $materialContract?->id;
            $finalServiceContractId = $serviceContract?->id;

            if ($sameOfficialContracts) {
                $kodeSnapshot = $existing->kode_harga_snapshot ?: $this->formatContractCodeSnapshot(
                    $existing->contract_year_snapshot,
                    $materialContract !== null,
                    $serviceContract !== null,
                );
                $contractYearSnapshot = $existing->contract_year_snapshot;
                $materialNameSnapshot = $existing->material_contract_name_snapshot;
                $serviceNameSnapshot = $tipeOrder === ScrapMaterialUsage::TIPE_BENGKEL
                    ? $existing->service_contract_name_snapshot
                    : null;
                $hargaMaterial = (float) $existing->snapshot_harga_material;
                $hargaConsumable = 0.0;
                $hargaUpah = $tipeOrder === ScrapMaterialUsage::TIPE_BENGKEL
                    ? (float) $existing->snapshot_harga_upah
                    : 0.0;
            } else {
                $contractYear = $materialContract?->tahun ?? $serviceContract?->tahun;
                $contractYearSnapshot = $contractYear !== null ? (string) $contractYear : null;
                $materialNameSnapshot = $materialContract?->nama_item;
                $serviceNameSnapshot = $serviceContract?->nama_item;
                $kodeSnapshot = $this->formatContractCodeSnapshot(
                    $contractYearSnapshot,
                    $materialContract !== null,
                    $serviceContract !== null,
                );
                $hargaMaterial = $materialContract !== null ? round((float) $materialContract->harga_satuan, 2) : 0.0;
                $hargaConsumable = 0.0;
                $hargaUpah = ($tipeOrder === ScrapMaterialUsage::TIPE_BENGKEL && $serviceContract !== null)
                    ? round((float) $serviceContract->harga_satuan, 2)
                    : 0.0;
            }
        }

        if ($useDirectContractItemTotal) {
            $effectiveUnitPrice = round(max(0.0, $hargaMaterial + $hargaConsumable + $hargaUpah), 2);
            $savings = [
                'effective_unit_price' => $effectiveUnitPrice,
                'total_penghematan' => round($beratKg * $effectiveUnitPrice, 2),
            ];
        } else {
            $savings = $this->calculator->calculateSavings(
                tipeOrder: $tipeOrder,
                beratKg: $beratKg,
                hargaMaterial: $hargaMaterial,
                hargaConsumable: $hargaConsumable,
                hargaUpah: $hargaUpah,
            );
        }

        return [
            'tanggal' => $validated['tanggal'],
            'order_id' => $order?->id,
            'nomor_order' => $nomorOrder,
            'tipe_order' => $tipeOrder,
            'sumber_material' => $sumberMaterial,
            'nama_pekerjaan' => $namaPekerjaan,
            'unit_kerja' => $unitKerja,
            'seksi' => $seksi,
            'reference_price_id' => $referencePriceId,
            'material_contract_id' => $finalMaterialContractId,
            'service_contract_id' => $finalServiceContractId,
            'kode_harga_snapshot' => $kodeSnapshot,
            'contract_year_snapshot' => $contractYearSnapshot,
            'material_contract_name_snapshot' => $materialNameSnapshot,
            'service_contract_name_snapshot' => $serviceNameSnapshot,
            'nama_material_bekas' => trim($validated['nama_material_bekas']),
            'bentuk_material' => $shape,
            'dimensi_json' => $dimensions,
            'berat_kg' => $beratKg,
            'snapshot_harga_material' => round($hargaMaterial, 2),
            'snapshot_harga_consumable' => round($hargaConsumable, 2),
            'snapshot_harga_upah' => round($hargaUpah, 2),
            'snapshot_harga_satuan_efektif' => $savings['effective_unit_price'],
            'total_penghematan' => $savings['total_penghematan'],
            'catatan' => trim((string) ($validated['catatan'] ?? '')) ?: null,
        ];
    }

    private function formatContractCodeSnapshot(?string $year, bool $hasMaterial, bool $hasService): string
    {
        $prefix = 'KTR-'.($year ?: (string) now()->year);

        if ($hasMaterial && $hasService) {
            return $prefix.' (Mat + Jasa)';
        }

        if ($hasMaterial) {
            return $prefix.' (Mat)';
        }

        if ($hasService) {
            return $prefix.' (Jasa)';
        }

        return $prefix;
    }

    private function findPreviousOsLaborCost(int $year, int $month): ?WorkshopOsLaborCost
    {
        return WorkshopOsLaborCost::query()
            ->where(function ($query) use ($year, $month): void {
                $query->where('year', '<', $year)
                    ->orWhere(function ($sameYear) use ($year, $month): void {
                        $sameYear->where('year', $year)->where('month', '<', $month);
                    });
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();
    }

    /**
     * @return array{0: int, 1: int, 2: string, 3: string}
     */
    private function resolvePeriodAndTypeFilters(Request $request): array
    {
        $year = (int) $request->query('year', now()->year);
        if ($year < 2020 || $year > 2100) {
            $year = (int) now()->year;
        }

        $rawMonth = $request->query('month');
        if ($rawMonth === null || $rawMonth === '') {
            $month = (int) now()->month;
        } elseif (is_numeric($rawMonth)) {
            $parsedMonth = (int) $rawMonth;
            $month = ($parsedMonth >= 0 && $parsedMonth <= 12) ? $parsedMonth : (int) now()->month;
        } else {
            $month = (int) now()->month;
        }

        $tipe = (string) ($request->query('tipe') ?? $request->query('tipe_order', 'all'));
        if (! in_array($tipe, ['all', ScrapMaterialUsage::TIPE_BENGKEL, ScrapMaterialUsage::TIPE_JASA], true)) {
            $tipe = 'all';
        }

        $sumber = (string) ($request->query('sumber') ?? $request->query('sumber_material', 'all'));
        if (! in_array($sumber, ['all', ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS, ScrapMaterialUsage::SUMBER_MATERIAL_BARU], true)) {
            $sumber = 'all';
        }

        return [$year, $month, $tipe, $sumber];
    }

    /**
     * @return list<int>
     */
    private function buildYearOptions(int $selectedYear): array
    {
        $currentYear = (int) now()->year;
        $years = range(max($currentYear + 1, $selectedYear), min(2023, $selectedYear));

        return array_values(array_unique($years));
    }

    /**
     * @return array<string, mixed>
     */
    private function mapOrderLookupItem(Order $order): array
    {
        $statusValue = $order->catatan_status instanceof OrderUserNoteStatus
            ? $order->catatan_status->value
            : (string) $order->catatan_status;

        $isWorkshop = $order->orderWorkshop !== null
            || in_array($statusValue, [
                OrderUserNoteStatus::ApprovedWorkshop->value,
                OrderUserNoteStatus::ApprovedWorkshopJasa->value,
            ], true);

        return [
            'id' => $order->id,
            'nomor_order' => (string) $order->nomor_order,
            'nama_pekerjaan' => (string) $order->nama_pekerjaan,
            'unit_kerja' => (string) ($order->unit_kerja ?? ''),
            'seksi' => (string) ($order->seksi ?? ''),
            'tipe_order' => $isWorkshop ? ScrapMaterialUsage::TIPE_BENGKEL : ScrapMaterialUsage::TIPE_JASA,
        ];
    }

    private function resolveWorkshopManagerName(): string
    {
        $machineWorkshopSection = UnitWorkSection::query()
            ->with('manager:id,name')
            ->where('name', 'Machine Workshop')
            ->whereHas('unitWork', fn ($query) => $query->where('name', 'Workshop'))
            ->first();

        if (filled($machineWorkshopSection?->manager?->name)) {
            return (string) $machineWorkshopSection->manager->name;
        }

        $fallbackSection = UnitWorkSection::query()
            ->with('manager:id,name')
            ->where('name', 'like', '%Machine Workshop%')
            ->whereNotNull('manager_id')
            ->first();

        if (filled($fallbackSection?->manager?->name)) {
            return (string) $fallbackSection->manager->name;
        }

        return '( ........................................ )';
    }

    /**
     * Tarik URL thumbnail ringan (Google Drive proxy) khusus untuk item Top 5 Consumable
     * (gabungan Top 5 versi Rp dan Top 5 versi Qty) pada Tab Dashboard.
     *
     * @param  list<array<string, mixed>>  $topConsumables
     * @return list<array<string, mixed>>
     */
    private function attachTopConsumableThumbnails(array $topConsumables): array
    {
        if ($topConsumables === []) {
            return [];
        }

        if (! $this->googleOAuth->isConnected() || ! $this->googleOAuth->hasDriveReadScope()) {
            return $topConsumables;
        }

        $topRpKeys = collect($topConsumables)
            ->sortByDesc(fn (array $item): float => (float) ($item['total_rp'] ?? 0))
            ->take(5)
            ->keys()
            ->all();

        $topQtyKeys = collect($topConsumables)
            ->sortByDesc(fn (array $item): float => (float) ($item['total_qty'] ?? 0))
            ->take(5)
            ->keys()
            ->all();

        $candidateIndexes = array_flip(array_unique(array_merge($topRpKeys, $topQtyKeys)));
        if ($candidateIndexes === []) {
            return $topConsumables;
        }

        $imageMap = $this->resolveStockConsumableImageMap();
        if ($imageMap['by_uid'] === [] && $imageMap['by_desc'] === []) {
            return $topConsumables;
        }

        foreach ($topConsumables as $index => &$item) {
            if (! isset($candidateIndexes[$index])) {
                continue;
            }

            $uidKey = mb_strtoupper(trim((string) ($item['uid_appsheet'] ?? '')));
            $descKey = mb_strtoupper(trim((string) ($item['nama_barang'] ?? '')));
            $relativeImagePath = ($uidKey !== '' ? ($imageMap['by_uid'][$uidKey] ?? null) : null)
                ?? ($descKey !== '' ? ($imageMap['by_desc'][$descKey] ?? null) : null);

            if (! is_string($relativeImagePath) || trim($relativeImagePath) === '') {
                continue;
            }

            try {
                $item['image_url'] = $this->googleDriveMedia->mediaUrl(
                    GoogleDriveMediaService::STOCK_COLLECTION,
                    $relativeImagePath,
                    GoogleDriveMediaService::VARIANT_THUMB,
                );
            } catch (Throwable) {
                $item['image_url'] = null;
            }
        }
        unset($item);

        return $topConsumables;
    }

    /**
     * @return array{by_uid: array<string, string>, by_desc: array<string, string>}
     */
    private function resolveStockConsumableImageMap(): array
    {
        $cacheKey = 'appsheet:stock-consumable-img-map:v1:'.sha1(
            (string) config('services.google.spreadsheet_id', '').'|'.(string) config('services.google.stock_consumable_sheet', ''),
        );

        $cached = Cache::store()->get($cacheKey);
        if (is_array($cached) && isset($cached['by_uid'], $cached['by_desc'])) {
            return $cached;
        }

        try {
            $rows = $this->googleSheetsReader->stockConsumable();
        } catch (Throwable) {
            return ['by_uid' => [], 'by_desc' => []];
        }

        $byUid = [];
        $byDesc = [];

        foreach ($rows as $row) {
            $img = trim((string) ($row['IMG'] ?? ''));
            if ($img === '') {
                continue;
            }

            $isConsumableCategory = mb_strtoupper(trim((string) ($row['CATEGORY'] ?? ''))) === 'CONSUMABLE';
            $uid = mb_strtoupper(trim((string) ($row['UID'] ?? '')));
            $desc = mb_strtoupper(trim((string) ($row['DESC.'] ?? '')));

            if ($uid !== '' && ($isConsumableCategory || ! isset($byUid[$uid]))) {
                $byUid[$uid] = $img;
            }

            if ($desc !== '' && ($isConsumableCategory || ! isset($byDesc[$desc]))) {
                $byDesc[$desc] = $img;
            }
        }

        $map = ['by_uid' => $byUid, 'by_desc' => $byDesc];
        Cache::store()->put($cacheKey, $map, 300);

        return $map;
    }
}
