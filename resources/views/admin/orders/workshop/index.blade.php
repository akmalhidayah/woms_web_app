<x-layouts.admin title="Order Pekerjaan Bengkel">
    @php
        $today = now()->format('Y-m-d');
    @endphp

    @if (session('status') && ! (($canManageEfficiency ?? false) && (session()->has('efficiency_prompt_order') || session()->has('efficiency_saved_notice'))))
        <div id="flash-success" data-message="{{ session('status') }}" class="hidden"></div>
    @endif
    @if (session('work_package_order'))
        <div id="work-package-order" data-payload='@json(session('work_package_order'))' class="hidden"></div>
    @endif

    @if ($errors->any() && old('form_context') !== 'efficiency_scrap')
        <div id="flash-error" data-message="{{ implode(' | ', $errors->all()) }}" class="hidden"></div>
    @endif

    <style>
        /* The order list keeps each parent row as a card while preserving the
           existing row selectors used by auto-save and modal scripts. */
        .order-workshop-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .order-workshop-table thead {
            display: block;
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
            background: #f1f5f9;
        }

        .order-workshop-table thead tr {
            display: grid;
            grid-template-columns: minmax(150px, 0.9fr) minmax(220px, 1.25fr) minmax(360px, 2fr);
        }

        .order-workshop-table thead th {
            min-width: 0;
            padding: 0.65rem 0.9rem !important;
            text-align: left;
        }

        .order-workshop-table tbody {
            display: grid;
            gap: 0.75rem;
            padding: 0.75rem;
            background: #f8fafc;
        }

        .order-workshop-table tbody tr.order-workshop-card {
            display: grid;
            grid-template-columns: minmax(150px, 0.9fr) minmax(220px, 1.25fr) minmax(360px, 2fr);
            min-width: 0;
            overflow: hidden;
            border: 1px solid #dbe4f0;
            border-radius: 0.9rem;
            background: #fff;
            box-shadow: 0 1px 2px rgb(15 23 42 / 0.05);
            transition: border-color 150ms ease, box-shadow 150ms ease;
        }

        .order-workshop-table tbody tr.order-workshop-card:hover {
            border-color: #bfdbfe;
            box-shadow: 0 4px 12px rgb(30 64 175 / 0.08);
        }

        .order-workshop-table tbody tr.order-workshop-card > td {
            min-width: 0;
            border: 0 !important;
            padding: 0.75rem !important;
            vertical-align: top;
        }

        .order-workshop-table tbody tr.order-workshop-card > td + td {
            border-left: 1px solid #e2e8f0 !important;
        }

        .order-workshop-table tbody tr.order-workshop-empty {
            display: block;
            border: 0;
        }

        .order-workshop-table .order-workshop-status-cell {
            position: relative;
        }

        .order-workshop-table .order-workshop-status-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.5rem;
            padding-top: 0.6rem;
        }

        .order-workshop-table .order-workshop-status-block {
            min-width: 0;
        }

        .order-workshop-table .order-workshop-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.4rem;
            min-height: 2rem;
        }

        .order-workshop-table .order-workshop-actions .row-action-menu-panel {
            z-index: 40;
        }

        .admin-compact #createBiayaDisplay,
        .admin-compact #editBiayaDisplay {
            padding-left: 3rem !important;
        }

        .order-material-row {
            display: grid;
            gap: 0.75rem;
            align-items: start;
        }

        @media (min-width: 768px) {
            .order-material-row {
                grid-template-columns: minmax(0, 1fr) auto;
            }

            /* Sejajar dengan kolom Biaya: tinggi label "Biaya" + jaraknya. */
            .order-material-cell {
                padding-top: 1.75rem;
            }
        }

        .order-material-toggle {
            display: flex;
            box-sizing: border-box;
            align-items: center;
            gap: 0.45rem;
            height: 2.2rem;
            padding: 0 0.65rem;
            border: 1px solid #94a3b8;
            border-radius: 0.5rem;
            background: #fff;
            color: #334155;
            font-size: 0.76rem;
            font-weight: 500;
            white-space: nowrap;
            cursor: pointer;
        }

        .order-material-toggle input[type="checkbox"] {
            width: 0.9rem;
            height: 0.9rem;
            margin: 0;
            accent-color: #2563eb;
            cursor: pointer;
        }

        .order-material-toggle input[type="checkbox"]:disabled,
        .order-material-toggle:has(input:disabled) {
            cursor: not-allowed;
            opacity: 0.6;
        }

        .order-material-hint {
            width: 0;
            min-width: 100%;
            margin-top: 0.25rem;
            color: #e11d48;
            font-size: 0.7rem;
            font-weight: 500;
            line-height: 1.1rem;
        }

        .order-material-hint[hidden] {
            display: none;
        }

        @media (max-width: 1279px) {
            .order-workshop-table thead {
                display: none;
            }

            .order-workshop-table thead tr {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .order-workshop-table tbody tr.order-workshop-card {
                grid-template-columns: minmax(0, 1fr);
            }

            .order-workshop-table tbody tr.order-workshop-card > td + td {
                border-top: 1px solid #e2e8f0 !important;
                border-left: 0 !important;
            }
        }

        @media (max-width: 767px) {
            .order-workshop-table thead tr {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .order-workshop-table thead th {
                padding: 0.55rem 0.65rem !important;
                font-size: 9px !important;
            }

            .order-workshop-table tbody {
                padding: 0.5rem;
            }

            .order-workshop-table .order-workshop-status-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .order-workshop-table .order-workshop-actions {
                justify-content: flex-start;
            }
        }
    </style>

    @php
        $reguToggleOptions = [
            '' => 'Semua Regu',
            \App\Models\Order::WORKSHOP_REGU_FABRIKASI => 'Regu Fabrikasi',
            \App\Models\Order::WORKSHOP_REGU_REFURBISH => 'Refurbish',
            \App\Models\Order::WORKSHOP_REGU_ESTIMATOR => 'Estimator',
        ];
        $hasWorkshopOrderFilter = $search !== ''
            || $selectedRegu !== ''
            || ($activeTab === 'action' && $selectedProgress !== '');
    @endphp

    <div class="order-list-compact woms-exec-page space-y-3.5">
        <section class="woms-exec-hero" aria-label="Header & Filter Order Pekerjaan Bengkel">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="factory" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">Order Pekerjaan Bengkel</h1>

                        <form method="GET" action="{{ route('admin.orders.workshop.index') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="tab" value="{{ $activeTab }}">

                            <label for="search" class="woms-exec-search-pill">
                                <i data-lucide="search" class="h-3.5 w-3.5 shrink-0 text-slate-400"></i>
                                <input
                                    id="search"
                                    name="search"
                                    type="text"
                                    value="{{ $search }}"
                                    placeholder="Cari nomor, pekerjaan, unit..."
                                >
                            </label>

                            @if ($activeTab === 'action')
                                <label for="progress" class="woms-exec-pill">
                                    <span class="uppercase text-slate-500">Progress:</span>
                                    <select id="progress" name="progress" onchange="this.form.submit()">
                                        <option value="">Semua Progress</option>
                                        @foreach ($progressOptions as $value => $label)
                                            @if ($value !== \App\Models\OrderWorkshop::PROGRESS_DONE)
                                                <option value="{{ $value }}" @selected($selectedProgress === $value)>{{ $label }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </label>
                            @endif

                            <label for="reguToggleInput" class="woms-exec-pill">
                                <span class="uppercase text-slate-500">Regu:</span>
                                <select id="reguToggleInput" name="regu" onchange="this.form.submit()">
                                    @foreach ($reguToggleOptions as $value => $label)
                                        <option value="{{ $value }}" @selected($selectedRegu === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <button type="submit" class="woms-exec-pill-submit transition" title="Cari dan filter">
                                <i data-lucide="search" class="h-3 w-3"></i>
                                Cari
                            </button>

                            @if ($hasWorkshopOrderFilter)
                                <a href="{{ route('admin.orders.workshop.index', ['tab' => $activeTab]) }}" class="woms-exec-pill-reset transition" title="Reset">
                                    <i data-lucide="rotate-ccw" class="h-3 w-3"></i>
                                    Reset
                                </a>
                            @endif
                        </form>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-3 xl:border-t-0 xl:pt-0">
                    <button
                        type="button"
                        id="openCreateOrderModal"
                        class="woms-exec-btn-primary inline-flex w-fit items-center gap-1.5 shadow-xs transition"
                    >
                        <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                        Buat Order
                    </button>
                </div>
            </div>
        </section>

        <nav class="woms-exec-tab-track no-scrollbar" aria-label="Status order pekerjaan bengkel">
            @foreach ([
                'action' => 'Perlu Tindakan',
                'history' => 'Riwayat',
            ] as $tabKey => $tabLabel)
                @php
                    $isActiveWorkshopTab = $activeTab === $tabKey;
                @endphp
                <a
                    href="{{ route('admin.orders.workshop.index', array_filter(['tab' => $tabKey, 'search' => $search, 'regu' => $selectedRegu])) }}"
                    @if ($isActiveWorkshopTab) aria-current="page" @endif
                    class="woms-exec-tab-item transition {{ $isActiveWorkshopTab ? 'woms-exec-tab-item-active' : '' }}"
                >
                    <span>{{ $tabLabel }}</span>
                    <span class="woms-exec-tab-count">{{ $tabCounts[$tabKey] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        @include('admin.orders.partials.efficiency-saved-notice')

        <section class="order-list-panel overflow-visible rounded-[1.35rem] border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-[10px] text-slate-700 order-workshop-table">
                    <thead class="border-y border-slate-200 bg-slate-200 text-slate-600">
                        <tr>
                            <th class="px-3 py-3 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-600">Nomor Order</th>
                            <th class="px-3 py-3 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-600">Detail Pekerjaan</th>
                            <th class="px-3 py-3 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-600">Status &amp; Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($orders as $order)
                            @php
                                $abnormalDocument = $order->documents->firstWhere('jenis_dokumen.value', 'abnormalitas');
                                $gambarDocument = $order->documents->firstWhere('jenis_dokumen.value', 'gambar_teknik');
                                $workshop = $order->orderWorkshop;
                                $activeBengkelTask = $order->bengkelTasks->first(fn ($task) => $task->archived_at === null);
                                $workPackages = $order->workPackages;
                                $displayWorkPackages = $workPackages->map(fn ($package) => [
                                    'display_no' => $package->display_no ?: '-',
                                    'job_name' => $package->job_name ?: '-',
                                    'assignments' => $package->assignments->map(fn ($assignment) => [
                                        'name' => $assignment->pic_name_snapshot ?: '-',
                                        'descriptions' => collect($assignment->work_descriptions ?? [])
                                            ->filter(fn ($description) => filled($description))
                                            ->values()
                                            ->all(),
                                    ])->values()->all(),
                                ])->values()->all();
                                if ($displayWorkPackages === []) {
                                    $displayTask = $activeBengkelTask;
                                    $displayProfiles = collect($displayTask?->person_in_charge_profiles ?? []);
                                    if ($displayProfiles->isEmpty()) {
                                        $displayProfiles = collect($displayTask?->person_in_charge ?? [])
                                            ->filter(fn ($name) => filled($name))
                                            ->map(fn ($name) => ['name' => $name, 'work_descriptions' => []]);
                                    }

                                    $displayWorkPackages = $displayTask ? [[
                                        'display_no' => $displayTask->notification_number ?: '-',
                                        'job_name' => $displayTask->job_name ?: ($order->nama_pekerjaan ?: '-'),
                                        'assignments' => $displayProfiles
                                            ->filter(fn ($profile) => is_array($profile) && filled($profile['name'] ?? null))
                                            ->map(fn ($profile) => [
                                                'name' => $profile['name'],
                                                'descriptions' => collect($profile['work_descriptions'] ?? [])
                                                    ->filter(fn ($description) => filled($description))
                                                    ->values()
                                                    ->all(),
                                            ])
                                            ->values()
                                            ->all(),
                                    ]] : [];
                                }
                                $workshopTypeLabel = match ($order->catatan) {
                                    \App\Models\Order::WORKSHOP_REGU_FABRIKASI => 'Fabrikasi',
                                    \App\Models\Order::WORKSHOP_REGU_REFURBISH => 'Refurbish',
                                    \App\Models\Order::WORKSHOP_REGU_ESTIMATOR => 'Estimator',
                                    default => null,
                                };
                                $preparationStatus = $workshop?->preparation_status;
                                $preparationLabel = $workshop?->preparationLabel() ?? 'Belum Memilih Persiapan';
                                $effectiveProgressStatus = filled($workshop?->progress_status)
                                    ? $workshop->progress_status
                                    : $activeBengkelTask?->progress_status;
                                $waitingForStart = $workshop?->started_at === null
                                    && (blank($effectiveProgressStatus)
                                        || $effectiveProgressStatus === \App\Models\OrderWorkshop::PROGRESS_MENUNGGU_JADWAL);
                                $legacyStarted = $workshop?->started_at === null
                                    && filled($effectiveProgressStatus)
                                    && $effectiveProgressStatus !== \App\Models\OrderWorkshop::PROGRESS_MENUNGGU_JADWAL;
                                $progressHasBegun = $workshop?->started_at !== null || $legacyStarted;
                                $workshopSummary = match (true) {
                                    filled($workshop?->progress_status) => $progressOptions[$workshop?->progress_status] ?? 'Progress Bengkel',
                                    default => $preparationLabel,
                                };
                                $workshopSummaryClasses = match (true) {
                                    $workshop?->progress_status === \App\Models\OrderWorkshop::PROGRESS_DONE => 'border-emerald-200 bg-emerald-50 text-emerald-700',
                                    $workshop?->progress_status === \App\Models\OrderWorkshop::PROGRESS_QUALITY_CONTROL => 'border-violet-200 bg-violet-50 text-violet-700',
                                    $workshop?->progress_status === \App\Models\OrderWorkshop::PROGRESS_IN_PROGRESS => 'border-blue-200 bg-blue-50 text-blue-700',
                                    $workshop?->progress_status === \App\Models\OrderWorkshop::PROGRESS_PENDING => 'border-orange-200 bg-orange-50 text-orange-700',
                                    $workshop?->progress_status === \App\Models\OrderWorkshop::PROGRESS_MENUNGGU_JADWAL => 'border-amber-200 bg-amber-50 text-amber-700',
                                    $preparationStatus === \App\Models\OrderWorkshop::PREPARATION_COMPLETED => 'border-emerald-200 bg-emerald-50 text-emerald-700',
                                    filled($preparationStatus) => 'border-amber-200 bg-amber-50 text-amber-700',
                                    default => 'border-slate-200 bg-slate-50 text-slate-500',
                                };
                                $workshopNextStep = match (true) {
                                    blank($preparationStatus) => 'Pilih Persiapan Order.',
                                    ! $workshop?->preparationCompleted() => 'Selesaikan Persiapan Order.',
                                    $workshop?->progress_status === \App\Models\OrderWorkshop::PROGRESS_QUALITY_CONTROL => 'Pantau Quality Control.',
                                    $workshop?->progress_status === \App\Models\OrderWorkshop::PROGRESS_DONE => 'Pekerjaan selesai.',
                                    blank($workshop?->progress_status) => 'Pilih Progress Pekerjaan.',
                                    default => 'Pantau progress pekerjaan.',
                                };
                                $workshopFlowChecklist = [
                                    ['label' => 'Persiapan Order', 'value' => $preparationLabel, 'ready' => $workshop?->preparationCompleted() ?? false],
                                    ['label' => 'Progress', 'value' => $progressOptions[$workshop?->progress_status] ?? '-', 'ready' => filled($workshop?->progress_status)],
                                ];
                                $detailDocuments = collect([
                                    $abnormalDocument ? [
                                        'label' => 'Abnormalitas',
                                        'url' => route('admin.orders.documents.preview', [$order, $abnormalDocument]),
                                    ] : null,
                                    $gambarDocument ? [
                                        'label' => 'Gambar Teknik',
                                        'url' => route('admin.orders.documents.preview', [$order, $gambarDocument]),
                                    ] : null,
                                    $order->scopeOfWork ? [
                                        'label' => 'Scope of Work',
                                        'url' => route('admin.orders.scope-of-work.pdf', [$order, $order->scopeOfWork]),
                                    ] : null,
                                ])->filter()->values();
                                $qcReport = $order->latestQualityControlReport;
                                $preparationLocked = app(\App\Support\WorkshopReadiness::class)->preparationLocked(
                                    $workshop,
                                    $qcReport !== null,
                                    $order->workshopHandover !== null,
                                );
                                $showQcActions = $workshop?->progress_status === \App\Models\OrderWorkshop::PROGRESS_QUALITY_CONTROL;
                                $activeQcSignature = $qcReport?->signatures
                                    ?->firstWhere('status', \App\Models\QualityControlSignature::STATUS_PENDING);
                                $activeQcApprovalUrl = $activeQcSignature?->approvalUrl();
                                $activeQcApprovalWhatsappUrl = $activeQcApprovalUrl ? \App\Support\ApprovalWhatsappLink::forQualityControl($activeQcSignature) : null;
                                $activeQcApprovalExpired = $activeQcSignature?->tokenExpired() ?? false;
                                $activeQcRoleLabel = $activeQcSignature?->displayRoleLabel() ?: match ($activeQcSignature?->role_key) {
                                    \App\Models\QualityControlSignature::ROLE_WORKSHOP_MANAGER => 'Manager Bengkel',
                                    \App\Models\QualityControlSignature::ROLE_USER_MANAGER => 'Manager Unit',
                                    default => 'Approval QC',
                                };
                                $qcWorkshopSignature = $qcReport?->signatures
                                    ?->firstWhere('role_key', \App\Models\QualityControlSignature::ROLE_WORKSHOP_MANAGER);
                                $qcUserSignature = $qcReport?->signatures
                                    ?->firstWhere('role_key', \App\Models\QualityControlSignature::ROLE_USER_MANAGER);
                                $qcFlowSummary = match (true) {
                                    ! $qcReport => 'QC belum dibuat.',
                                    $qcWorkshopSignature?->isSigned() && $qcUserSignature?->isSigned() => 'Approval QC selesai.',
                                    $activeQcApprovalExpired => 'Token '.$activeQcRoleLabel.' kedaluwarsa dan harus dibuat ulang.',
                                    $activeQcSignature !== null => 'Menunggu TTD '.$activeQcRoleLabel.'.',
                                    $qcWorkshopSignature?->status === \App\Models\QualityControlSignature::STATUS_MISSING
                                        || $qcUserSignature?->status === \App\Models\QualityControlSignature::STATUS_MISSING => 'Signer QC belum lengkap.',
                                    default => 'Approval QC belum aktif.',
                                };
                            @endphp
                            <tr class="order-workshop-card align-top">
                                <td class="order-workshop-order-cell">
                                    <div class="mt-1 break-words text-[13px] font-bold text-slate-900">{{ $order->nomor_order }}</div>
                                    <div class="mt-1 text-[9px] text-slate-500">Notif: {{ $order->notifikasi ?: '-' }}</div>
                                    @php
                                        $workshopPackagesLocked = $qcReport !== null
                                            || $order->workshopHandover !== null
                                            || in_array($order->orderWorkshop?->progress_status, [\App\Models\OrderWorkshop::PROGRESS_QUALITY_CONTROL, \App\Models\OrderWorkshop::PROGRESS_DONE], true)
                                            || $order->bengkelTasks->contains(fn ($task) => $task->archived_at !== null);
                                    @endphp
                                    @if ($workPackages->isNotEmpty())
                                        <div class="mt-2 text-[9px] font-semibold text-blue-700">Pembagian: {{ $workPackages->count() }} paket</div>
                                        <div class="mt-0.5 text-[9px] text-slate-500">{{ $order->workPackageProgressLabel() }}</div>
                                        <a href="{{ route('admin.orders.workshop.work-packages.index', $order) }}" class="mt-2 inline-flex items-center rounded-lg border px-2.5 py-1 text-[9px] font-semibold {{ $workshopPackagesLocked ? 'border-slate-200 text-slate-500' : 'border-blue-200 text-blue-600 hover:bg-blue-50' }}">Kelola Pembagian</a>
                                    @elseif (! $workshopPackagesLocked)
                                        <a href="{{ route('admin.orders.workshop.work-packages.index', $order) }}" class="mt-2 inline-flex items-center rounded-lg border border-blue-200 px-2.5 py-1 text-[9px] font-semibold text-blue-600 hover:bg-blue-50">Buat Pembagian</a>
                                    @endif
                                    <div class="mt-2 text-[9px] text-slate-400">Tanggal order: {{ optional($order->tanggal_order)->format('d-m-Y') ?: '-' }}</div>
                                </td>
                                <td class="order-workshop-detail-cell">
                                    <div class="mt-1 break-words text-[13px] font-bold leading-5 text-slate-900">{{ \Illuminate\Support\Str::limit($order->nama_pekerjaan, 180) }}</div>
                                    @if ($workshopTypeLabel)
                                        <span class="mt-2 inline-flex w-fit items-center rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[9px] font-semibold text-blue-700">{{ $workshopTypeLabel }}</span>
                                    @endif
                                    <div class="mt-2 grid grid-cols-2 gap-3">
                                        <div class="min-w-0">
                                            <div class="text-[8px] font-semibold uppercase tracking-[0.1em] text-slate-400">Unit Kerja</div>
                                            <div class="mt-0.5 break-words text-[9px] font-medium text-slate-700">{{ $order->unit_kerja ?: '-' }}</div>
                                            @if (filled($workshop?->pic_user))
                                                <div class="mt-2 flex flex-wrap items-baseline gap-x-1 text-[11px] leading-4">
                                                    <span class="font-semibold text-slate-500">PIC User :</span>
                                                    <span class="break-words font-bold text-slate-900">{{ $workshop->pic_user }}</span>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-[8px] font-semibold uppercase tracking-[0.1em] text-slate-400">Seksi</div>
                                            <div class="mt-0.5 break-words text-[9px] text-slate-500">{{ $order->seksi ?: '-' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="order-workshop-status-cell">
                                    <input type="hidden" class="workshop-order-key" value="{{ $order->getRouteKey() }}">
                                    <div class="flex items-center justify-between gap-2">
                                        <button
                                            type="button"
                                            class="workshop-flow-trigger inline-flex min-w-0 items-center gap-1 rounded-full border px-2.5 py-1 text-[9px] font-semibold transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 {{ $workshopSummaryClasses }}"
                                            data-title="{{ $order->nomor_order }}"
                                            data-summary="{{ $workshopSummary }}"
                                            data-next="{{ $workshopNextStep }}"
                                            data-checklist='@json($workshopFlowChecklist)'
                                        >
                                            <span class="truncate">{{ $workshopSummary }}</span>
                                        </button>
                                        <div class="order-workshop-actions">
                                            @if (($canManageEfficiency ?? false) && $order->canShowEfficiencyAction('bengkel'))
                                                @php
                                                    $bengkelScrapCount = (int) ($order->scrap_material_usages_count ?? 0);
                                                    $bengkelScrapKg = round((float) ($order->scrap_material_usages_sum_berat_kg ?? 0), 2);
                                                    $bengkelScrapTooltip = $bengkelScrapCount > 0
                                                        ? sprintf('Sudah tercatat %d item · %s Kg — klik untuk tambah material', $bengkelScrapCount, number_format($bengkelScrapKg, 2, ',', '.'))
                                                        : 'Catat Efisiensi & Material Bekas';
                                                @endphp
                                                <button
                                                    type="button"
                                                    title="{{ $bengkelScrapTooltip }}"
                                                    aria-label="{{ $bengkelScrapTooltip }}"
                                                    class="order-efficiency-trigger relative inline-flex h-8 w-8 items-center justify-center rounded-lg border border-teal-200 bg-teal-50 text-teal-700 shadow-sm transition hover:bg-teal-100"
                                                    data-efficiency-order-id="{{ $order->id }}"
                                                    data-efficiency-payload='@json($order->buildEfficiencyModalPayload('bengkel', request()->getRequestUri()))'
                                                >
                                                    <i data-lucide="recycle" class="h-3.5 w-3.5"></i>
                                                    @if ($bengkelScrapCount > 0)
                                                        <span class="pointer-events-none absolute -top-1 -right-1 inline-flex h-3.5 w-3.5 items-center justify-center rounded-full bg-emerald-500 text-white ring-2 ring-white">
                                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" class="h-2 w-2" aria-hidden="true">
                                                                <path d="M20 6 9 17l-5-5" />
                                                            </svg>
                                                        </span>
                                                    @endif
                                                </button>
                                            @endif
                                            <button
                                                type="button"
                                                title="Detail &amp; Dokumen"
                                                aria-label="Detail order"
                                                class="workshop-detail-trigger inline-flex h-8 w-8 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-blue-700 shadow-sm transition hover:bg-blue-100"
                                                data-title="{{ $order->nomor_order }}"
                                                data-job="{{ $order->nama_pekerjaan }}"
                                                data-unit="{{ $order->unit_kerja }}"
                                                data-seksi="{{ $order->seksi }}"
                                                data-catatan="{{ $workshop?->catatan ?: ($order->catatan ?: '-') }}"
                                                data-documents-url="{{ route('admin.orders.documents.index', $order) }}"
                                                data-documents='@json($detailDocuments)'
                                                data-display-work-packages='@json($displayWorkPackages)'
                                            >
                                                <i data-lucide="info" class="h-3.5 w-3.5"></i>
                                            </button>
                                            <button
                                                type="button"
                                                title="Edit Order"
                                                aria-label="Edit order"
                                                class="edit-order-trigger inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 shadow-sm transition hover:bg-emerald-100"
                                                data-action="{{ route('admin.orders.update', $order) }}"
                                                data-order-id="{{ $order->id }}"
                                                data-order-key="{{ $order->getRouteKey() }}"
                                                data-nomor-order="{{ $order->nomor_order }}"
                                                data-notifikasi="{{ $order->notifikasi }}"
                                                data-nama-pekerjaan="{{ $order->nama_pekerjaan }}"
                                                data-unit-kerja="{{ $order->unit_kerja }}"
                                                data-prioritas="{{ $order->prioritas }}"
                                                data-target-selesai="{{ optional($order->target_selesai)->format('Y-m-d') }}"
                                                data-biaya="{{ $order->biaya === null ? '' : \Illuminate\Support\Str::before((string) $order->biaya, '.') }}"
                                                data-pic-user="{{ $workshop?->pic_user }}"
                                                data-seksi="{{ $order->seksi }}"
                                                data-catatan-status="{{ $order->catatan_status?->value ?? \App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value }}"
                                                data-catatan="{{ $order->catatan }}"
                                                data-tanggal-order="{{ optional($order->tanggal_order)->format('Y-m-d') }}"
                                                data-pelayanan-material="{{ $workshop?->legacyCompleted() ? '1' : '0' }}"
                                                data-pelayanan-material-locked="{{ $order->workshopHandover ? '1' : '0' }}"
                                                data-exclude-from-efficiency="{{ $order->exclude_from_efficiency ? '1' : '0' }}"
                                            >
                                                <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                            </button>
                                            <form method="POST" action="{{ route('admin.orders.destroy', $order) }}" class="delete-order-form">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" title="Hapus Order" aria-label="Hapus order" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 text-rose-600 shadow-sm transition hover:bg-rose-100">
                                                    <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>

                                    <div class="order-workshop-status-grid">
                                        <section class="order-workshop-status-block rounded-lg border border-slate-200 bg-slate-50 p-2.5">
                                            <div class="mb-1.5 text-[9px] font-semibold uppercase tracking-[0.1em] text-slate-500">Persiapan Order</div>
                                            <div class="relative min-w-0">
                                                <select name="preparation_status" class="auto-save-select block w-full rounded-md border border-blue-900/25 bg-white px-2.5 py-2 pr-8 text-[10px] font-semibold text-slate-900 shadow-sm focus:border-blue-600 focus:outline-none" data-field="preparation_status" @disabled($preparationLocked)>
                                                    <option value="">Pilih Persiapan Order</option>
                                                    @foreach ($preparationOptions as $value => $label)
                                                        <option value="{{ $value }}" @selected($preparationStatus === $value)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                                <div class="save-indicator absolute right-2 top-2 hidden text-[9px] text-slate-400">...</div>
                                            </div>
                                        </section>

                                        <section class="order-workshop-status-block overflow-hidden rounded-lg border border-slate-200 bg-slate-50 p-0">
                                            <div data-note-group class="relative h-full min-h-[92px]">
                                                <textarea name="preparation_note" class="note-textarea h-full min-h-[92px] w-full resize-none border-0 bg-transparent px-2.5 py-2 pb-8 text-[10px] leading-4 text-slate-900 placeholder:text-slate-500 focus:outline-none" placeholder="Catatan persiapan..." @disabled($preparationLocked)>{{ $workshop?->preparation_note }}</textarea>
                                                <button type="button" class="save-note-btn absolute bottom-1.5 right-1.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md border border-indigo-200 bg-indigo-50 text-indigo-700 shadow-sm transition hover:bg-indigo-100" data-field="preparation_note" title="Simpan catatan persiapan" aria-label="Simpan catatan persiapan" @disabled($preparationLocked)>
                                                    <i data-lucide="save" class="h-2.5 w-2.5"></i>
                                                </button>
                                            </div>
                                        </section>

                                        <section class="order-workshop-status-block rounded-lg border border-slate-200 bg-slate-50 p-2.5">
                                            <div class="mb-1.5 text-[9px] font-semibold uppercase tracking-[0.1em] text-slate-500">Progress Pekerjaan</div>
                                            <div class="space-y-2">
                                                    @if ($waitingForStart)
                                                        <button type="button" class="start-workshop-button inline-flex w-full items-center justify-center gap-1.5 rounded-md bg-blue-600 px-2.5 py-2 text-[10px] font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:cursor-wait disabled:opacity-60" data-start-url="{{ route('admin.orders.workshop.start', $order) }}">
                                                            <i data-lucide="play" class="h-3.5 w-3.5"></i>
                                                            Start Pekerjaan
                                                        </button>
                                                    @elseif ($workshop?->started_at !== null)
                                                        <div class="rounded-md border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-[9px] font-semibold text-emerald-700">
                                                            Mulai: {{ $workshop->started_at->format('d-m-Y H:i') }}
                                                        </div>
                                                    @elseif ($legacyStarted)
                                                        <div class="rounded-md border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[9px] font-semibold text-amber-700">
                                                            Waktu mulai belum tercatat
                                                        </div>
                                                    @endif
                                                    <div data-note-group>
                                                        <div class="flex items-center gap-1.5">
                                                            <div class="relative min-w-0 flex-1">
                                                                <select name="progress_status" class="auto-save-select block w-full rounded-md border border-blue-900/25 bg-white px-2.5 py-2 pr-8 text-[10px] font-semibold text-slate-900 shadow-sm focus:border-blue-600 focus:outline-none disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500" data-field="progress_status" @disabled($waitingForStart)>
                                                                    @if ($waitingForStart)
                                                                        <option value="{{ \App\Models\OrderWorkshop::PROGRESS_MENUNGGU_JADWAL }}" selected>Menunggu Jadwal</option>
                                                                    @else
                                                                        <option value="" disabled>Pilih progress</option>
                                                                        @foreach ($progressOptions as $value => $label)
                                                                            @continue($progressHasBegun && $value === \App\Models\OrderWorkshop::PROGRESS_MENUNGGU_JADWAL)
                                                                            @continue($value === \App\Models\OrderWorkshop::PROGRESS_QUALITY_CONTROL && $order->isEstimatorWorkshopRegu())
                                                                            <option value="{{ $value }}" @selected(($workshop?->progress_status ?? '') === $value)>{{ $label }}</option>
                                                                        @endforeach
                                                                    @endif
                                                                </select>
                                                                <div class="save-indicator absolute right-2 top-2 hidden text-[9px] text-slate-400">...</div>
                                                            </div>
                                                            <button type="button" data-note-toggle title="Catatan" aria-label="Buka catatan progress" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 shadow-sm transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700">
                                                                <i data-lucide="message-square" class="h-3.5 w-3.5"></i>
                                                            </button>
                                                        </div>
                                                        <div data-note-content class="hidden mt-2 flex items-start gap-2">
                                                            <textarea name="keterangan_progress" class="note-textarea h-10 flex-1 resize-none rounded-md border border-blue-900/25 bg-white px-2 py-1 text-[10px] text-slate-900 placeholder:text-slate-500 focus:border-blue-600 focus:outline-none" placeholder="Catatan progress...">{{ $workshop?->keterangan_progress }}</textarea>
                                                            <button type="button" class="save-note-btn inline-flex h-7 w-7 items-center justify-center rounded-md border border-emerald-200 bg-emerald-50 text-emerald-700 shadow-sm transition hover:bg-emerald-100" data-field="keterangan_progress">
                                                                <i data-lucide="save" class="h-3 w-3"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    @if ($showQcActions)
                                                        <div class="rounded-lg border border-violet-100 bg-violet-50 px-2.5 py-2 text-[10px] text-violet-700">
                                                            <span class="font-semibold">{{ $qcFlowSummary }}</span>
                                                            @if (\App\Support\AdminMenuRegistry::canAccess(auth()->user(), \App\Support\AdminMenuRegistry::MENU_QUALITY_CONTROL_BENGKEL))
                                                                <a href="{{ route('admin.workshop-quality-control.index', ['search' => $order->nomor_order]) }}" class="ml-1 font-bold underline">Buka Quality Control</a>
                                                            @else
                                                                <span class="ml-1">Dikelola admin Quality Control.</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                            </div>
                                        </section>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr class="order-workshop-empty">
                                <td colspan="3" class="px-3 py-8 text-center text-sm text-slate-500">{{ $activeTab === 'history' ? 'Belum ada riwayat pekerjaan bengkel yang selesai.' : 'Tidak ada order bengkel yang perlu tindakan.' }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($orders->hasPages())
                <div class="flex items-center justify-between border-t border-slate-200 px-4 py-4">
                    <div class="text-[11px] text-slate-500">Menampilkan <strong>{{ $orders->firstItem() ?: 0 }}</strong> - <strong>{{ $orders->lastItem() ?: 0 }}</strong> dari <strong>{{ $orders->total() }}</strong></div>
                    <div>{{ $orders->links() }}</div>
                </div>
            @endif
        </section>
    </div>

    <div id="orderModalOverlay" class="fixed inset-0 z-40 hidden bg-slate-950/55"></div>

    <div id="createOrderModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
        <div class="max-h-[92vh] overflow-y-auto rounded-3xl bg-white shadow-2xl" style="width:min(100%, 860px);">
            <form method="POST" id="createOrderForm" action="{{ route('admin.orders.workshop.store') }}" class="p-6">
                @csrf
                <input type="hidden" name="form_context" value="create">
                <input type="hidden" name="tanggal_order" id="createTanggalOrder" value="{{ old('form_context') === 'create' ? old('tanggal_order', $today) : $today }}">
                <input type="hidden" name="deskripsi" id="createDeskripsi" value="{{ old('form_context') === 'create' ? old('deskripsi', 'Order pekerjaan bengkel') : 'Order pekerjaan bengkel' }}">

                <div class="flex items-center justify-between gap-4">
                    <h2 class="text-2xl font-semibold text-slate-900">Order</h2>
                    <button type="button" data-close-order-modal class="text-2xl text-slate-500 transition hover:text-slate-700">&times;</button>
                </div>

                <div class="mt-6 grid gap-5 md:grid-cols-2">
                    <div>
                        <label class="mb-2 block text-sm text-slate-700">Nomor Order</label>
                        <input id="createNomorOrder" name="nomor_order" type="text" value="{{ old('form_context') === 'create' ? old('nomor_order') : '' }}" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                        @if (old('form_context') === 'create')
                            @error('nomor_order')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div>
                        <label class="mb-2 block text-sm text-slate-700">Notifikasi</label>
                        <input id="createNotifikasi" name="notifikasi" type="text" value="{{ old('form_context') === 'create' ? old('notifikasi') : '' }}" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none">
                        @if (old('form_context') === 'create')
                            @error('notifikasi')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div>
                        <label class="mb-2 block text-sm text-slate-700">Nama Pekerjaan</label>
                        <input id="createNamaPekerjaan" name="nama_pekerjaan" type="text" value="{{ old('form_context') === 'create' ? old('nama_pekerjaan') : '' }}" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                    </div>
                    <div>
                        <label class="mb-2 block text-sm text-slate-700">Prioritas</label>
                        <input
                            type="hidden"
                            id="createPrioritas"
                            name="prioritas"
                            value="{{ old('form_context') === 'create' ? old('prioritas', \App\Models\Order::PRIORITY_LOW) : \App\Models\Order::PRIORITY_LOW }}"
                        >
                        <div class="space-y-2">
                            <select id="createPrioritasPrimary" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                                @foreach (\App\Models\Order::priorityPrimaryOptions() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('form_context') === 'create' ? \App\Models\Order::priorityPrimaryFor(old('prioritas', \App\Models\Order::PRIORITY_LOW)) === $value : $value === 'medium')>{{ $label }}</option>
                                @endforeach
                            </select>
                            <select id="createPrioritasEmergency" class="hidden w-full rounded-lg border border-slate-300 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none">
                                @foreach (\App\Models\Order::priorityEmergencyOptions() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('form_context') === 'create' && \App\Models\Order::priorityEmergencyFor(old('prioritas', \App\Models\Order::PRIORITY_LOW)) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="order-structure-searchable">
                        <label for="createUnitKerja" class="mb-2 block text-sm text-slate-700">Unit Kerja</label>
                        <select id="createUnitKerja" name="unit_kerja" data-order-unit-select class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                            <option value="">Cari atau pilih Unit Kerja...</option>
                            @foreach ($structureUnitOptions as $unitWork)
                                <option
                                    value="{{ $unitWork->name }}"
                                    @selected(old('form_context') === 'create' && old('unit_kerja') === $unitWork->name)
                                    data-seksi='@json($unitWork->sections->pluck('name')->values())'
                                    data-official="{{ $unitWork->seniorManager?->name ?? '' }}"
                                    data-seksi-officials='@json($unitWork->sections->mapWithKeys(fn ($section) => [$section->name => (string) ($section->manager?->name ?? '')]))'
                                >
                                    {{ $unitWork->name }}
                                </option>
                            @endforeach
                        </select>
                        @if (old('form_context') === 'create')
                            @error('unit_kerja')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div class="order-structure-searchable">
                        <label for="createSeksi" class="mb-2 block text-sm text-slate-700">Seksi</label>
                        <select id="createSeksi" name="seksi" data-order-section-select class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                            <option value="">Pilih Unit Kerja terlebih dahulu</option>
                        </select>
                        @if (old('form_context') === 'create')
                            @error('seksi')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div class="grid gap-5 md:col-span-2 md:grid-cols-3">
                        <div>
                            <label class="mb-2 block text-sm text-slate-700">Status Catatan</label>
                            <select id="createCatatanStatus" name="catatan_status" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                                @foreach ($userNoteStatusOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('form_context') === 'create' ? old('catatan_status', \App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value) === $value : $value === \App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @if (old('form_context') === 'create')
                                @error('catatan_status')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            @endif
                        </div>
                        <div>
                            <label for="createCatatanSelect" class="mb-2 block text-sm text-slate-700">Detail Catatan</label>
                            <div class="space-y-2">
                                <select id="createCatatanSelect" required class="hidden w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none"></select>
                                <textarea id="createCatatanTextarea" rows="3" placeholder="Catatan (opsional)" class="hidden w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none"></textarea>
                                <input type="hidden" name="catatan" id="createCatatan" value="{{ old('form_context') === 'create' ? old('catatan') : '' }}">
                            </div>
                            <p class="mt-1 text-xs text-slate-500">Regu Bengkel wajib dipilih.</p>
                            @if (old('form_context') === 'create')
                                @error('catatan')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            @endif
                        </div>
                        <div>
                            <label class="mb-2 block text-sm text-slate-700">Rencana Pemakaian</label>
                            <input id="createTargetSelesai" name="target_selesai" type="date" value="{{ old('form_context') === 'create' ? old('target_selesai', $today) : $today }}" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                        </div>
                    </div>
                    <div class="order-material-row md:col-span-2">
                    <div class="min-w-0">
                        <label for="createBiayaDisplay" class="mb-2 block text-sm text-slate-700">Biaya <span class="text-slate-400">(Opsional)</span></label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-sm font-medium text-slate-500">Rp</span>
                            <input id="createBiayaDisplay" type="text" inputmode="numeric" autocomplete="off" placeholder="Masukkan nominal" class="order-workshop-currency-input w-full rounded-lg border border-slate-400 py-3 pr-4 text-sm focus:border-blue-500 focus:outline-none">
                            <input id="createBiaya" name="biaya" type="hidden" value="{{ old('form_context') === 'create' ? old('biaya') : '' }}">
                        </div>
                        @if (old('form_context') === 'create')
                            @error('biaya')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                        @include('admin.orders.partials.material-service-toggle', ['prefix' => 'create'])
                    </div>
                    <div class="md:col-span-2">
                        <label for="createPicUser" class="mb-2 block text-sm text-slate-700">PIC User <span class="text-slate-400">(Opsional)</span></label>
                        <input id="createPicUser" name="pic_user" type="text" maxlength="255" value="{{ old('form_context') === 'create' ? old('pic_user') : '' }}" placeholder="Nama PIC User" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none">
                        @if (old('form_context') === 'create')
                            @error('pic_user')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-indigo-700">Submit</button>
                    <button type="button" data-close-order-modal class="rounded-lg bg-slate-200 px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-300">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <div id="editOrderModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
        <div class="max-h-[92vh] overflow-y-auto rounded-3xl bg-white shadow-2xl" style="width:min(100%, 860px);">
            <form method="POST" id="editOrderForm" action="#" class="p-6">
                @csrf
                @method('PUT')
                <input type="hidden" name="form_context" value="edit">
                <input type="hidden" name="edit_original_order" id="editOriginalOrder" value="{{ old('edit_original_order') }}">
                <input type="hidden" name="tanggal_order" id="editTanggalOrder" value="{{ old('form_context') === 'edit' ? old('tanggal_order', $today) : $today }}">
                <input type="hidden" name="deskripsi" id="editDeskripsi" value="{{ old('form_context') === 'edit' ? old('deskripsi', 'Order pekerjaan bengkel') : 'Order pekerjaan bengkel' }}">

                <div class="flex items-center justify-between gap-4">
                    <h2 class="text-2xl font-semibold text-slate-900">Edit Order</h2>
                    <button type="button" data-close-order-modal class="text-2xl text-slate-500 transition hover:text-slate-700">&times;</button>
                </div>

                <div class="mt-6 grid gap-5 md:grid-cols-2">
                    <div>
                        <label class="mb-2 block text-sm text-slate-700">Nomor Order</label>
                        <input id="editNomorOrder" name="nomor_order" type="text" value="{{ old('form_context') === 'edit' ? old('nomor_order') : '' }}" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                        @if (old('form_context') === 'edit')
                            @error('nomor_order')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div>
                        <label class="mb-2 block text-sm text-slate-700">Notifikasi</label>
                        <input id="editNotifikasi" name="notifikasi" type="text" value="{{ old('form_context') === 'edit' ? old('notifikasi') : '' }}" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none">
                        @if (old('form_context') === 'edit')
                            @error('notifikasi')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div>
                        <label class="mb-2 block text-sm text-slate-700">Nama Pekerjaan</label>
                        <input id="editNamaPekerjaan" name="nama_pekerjaan" type="text" value="{{ old('form_context') === 'edit' ? old('nama_pekerjaan') : '' }}" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                    </div>
                    <div>
                        <label class="mb-2 block text-sm text-slate-700">Prioritas</label>
                        <input
                            type="hidden"
                            id="editPrioritas"
                            name="prioritas"
                            value="{{ old('form_context') === 'edit' ? old('prioritas', \App\Models\Order::PRIORITY_LOW) : \App\Models\Order::PRIORITY_LOW }}"
                        >
                        <div class="space-y-2">
                            <select id="editPrioritasPrimary" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                                @foreach (\App\Models\Order::priorityPrimaryOptions() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('form_context') === 'edit' && \App\Models\Order::priorityPrimaryFor(old('prioritas', \App\Models\Order::PRIORITY_LOW)) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <select id="editPrioritasEmergency" class="hidden w-full rounded-lg border border-slate-300 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none">
                                @foreach (\App\Models\Order::priorityEmergencyOptions() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('form_context') === 'edit' && \App\Models\Order::priorityEmergencyFor(old('prioritas', \App\Models\Order::PRIORITY_LOW)) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="order-structure-searchable">
                        <label for="editUnitKerja" class="mb-2 block text-sm text-slate-700">Unit Kerja</label>
                        <select id="editUnitKerja" name="unit_kerja" data-order-unit-select class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                            <option value="">Cari atau pilih Unit Kerja...</option>
                            @foreach ($structureUnitOptions as $unitWork)
                                <option
                                    value="{{ $unitWork->name }}"
                                    @selected(old('form_context') === 'edit' && old('unit_kerja') === $unitWork->name)
                                    data-seksi='@json($unitWork->sections->pluck('name')->values())'
                                    data-official="{{ $unitWork->seniorManager?->name ?? '' }}"
                                    data-seksi-officials='@json($unitWork->sections->mapWithKeys(fn ($section) => [$section->name => (string) ($section->manager?->name ?? '')]))'
                                >
                                    {{ $unitWork->name }}
                                </option>
                            @endforeach
                        </select>
                        @if (old('form_context') === 'edit')
                            @error('unit_kerja')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div class="order-structure-searchable">
                        <label for="editSeksi" class="mb-2 block text-sm text-slate-700">Seksi</label>
                        <select id="editSeksi" name="seksi" data-order-section-select class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                            <option value="">Pilih Unit Kerja terlebih dahulu</option>
                        </select>
                        @if (old('form_context') === 'edit')
                            @error('seksi')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div class="grid gap-5 md:col-span-2 md:grid-cols-3">
                        <div>
                            <label class="mb-2 block text-sm text-slate-700">Status Catatan</label>
                            <select id="editCatatanStatus" name="catatan_status" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                                @foreach ($userNoteStatusOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('form_context') === 'edit' ? old('catatan_status', \App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value) === $value : $value === \App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @if (old('form_context') === 'edit')
                                @error('catatan_status')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            @endif
                        </div>
                        <div>
                            <label for="editCatatanSelect" class="mb-2 block text-sm text-slate-700">Detail Catatan</label>
                            <div class="space-y-2">
                                <select id="editCatatanSelect" required class="hidden w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none"></select>
                                <textarea id="editCatatanTextarea" rows="3" placeholder="Catatan (opsional)" class="hidden w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none"></textarea>
                                <input type="hidden" name="catatan" id="editCatatan" value="{{ old('form_context') === 'edit' ? old('catatan') : '' }}">
                            </div>
                            <p class="mt-1 text-xs text-slate-500">Regu Bengkel wajib dipilih.</p>
                            @if (old('form_context') === 'edit')
                                @error('catatan')
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                            @endif
                        </div>
                        <div>
                            <label class="mb-2 block text-sm text-slate-700">Rencana Pemakaian</label>
                            <input id="editTargetSelesai" name="target_selesai" type="date" value="{{ old('form_context') === 'edit' ? old('target_selesai') : '' }}" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none" required>
                        </div>
                    </div>
                    <div class="order-material-row md:col-span-2">
                    <div class="min-w-0">
                        <label for="editBiayaDisplay" class="mb-2 block text-sm text-slate-700">Biaya <span class="text-slate-400">(Opsional)</span></label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-sm font-medium text-slate-500">Rp</span>
                            <input id="editBiayaDisplay" type="text" inputmode="numeric" autocomplete="off" placeholder="Masukkan nominal" class="order-workshop-currency-input w-full rounded-lg border border-slate-400 py-3 pr-4 text-sm focus:border-blue-500 focus:outline-none">
                            <input id="editBiaya" name="biaya" type="hidden" value="{{ old('form_context') === 'edit' ? old('biaya') : '' }}">
                        </div>
                        @if (old('form_context') === 'edit')
                            @error('biaya')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                        @include('admin.orders.partials.material-service-toggle', ['prefix' => 'edit'])
                    </div>
                    <div class="md:col-span-2">
                        <label for="editPicUser" class="mb-2 block text-sm text-slate-700">PIC User <span class="text-slate-400">(Opsional)</span></label>
                        <input id="editPicUser" name="pic_user" type="text" maxlength="255" value="{{ old('form_context') === 'edit' ? old('pic_user') : '' }}" placeholder="Nama PIC User" class="w-full rounded-lg border border-slate-400 px-4 py-3 text-sm focus:border-blue-500 focus:outline-none">
                        @if (old('form_context') === 'edit')
                            @error('pic_user')
                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                    <div class="md:col-span-2">
                        <label for="editExcludeFromEfficiency" class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs font-medium text-slate-700 transition hover:bg-slate-100/70">
                            <input type="hidden" name="exclude_from_efficiency" value="0">
                            <input
                                id="editExcludeFromEfficiency"
                                name="exclude_from_efficiency"
                                type="checkbox"
                                value="1"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                @checked(old('form_context') === 'edit' && (bool) old('exclude_from_efficiency'))
                            >
                            <span>Order ini pakai material baru (sembunyikan ikon efisiensi)</span>
                        </label>
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-indigo-700">Submit</button>
                    <button type="button" data-close-order-modal class="rounded-lg bg-slate-200 px-5 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-300">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <div id="workshopDetailOverlay" class="fixed inset-0 z-40 hidden bg-slate-950/55"></div>
    <div id="workshopDetailModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
        <div class="max-h-[88vh] w-full max-w-4xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <div class="text-[10px] font-semibold uppercase tracking-[0.18em] text-blue-500">Detail Order</div>
                    <h2 id="workshopDetailTitle" class="mt-1 text-lg font-bold text-slate-900">Order</h2>
                    <p id="workshopDetailJob" class="mt-1 text-[12px] font-semibold leading-5 text-slate-600">-</p>
                </div>
                <button type="button" data-close-workshop-detail class="text-2xl leading-none text-slate-400 transition hover:text-slate-700">&times;</button>
            </div>

            <div class="mt-4 grid gap-4 lg:grid-cols-[0.9fr_1.1fr]">
                <div class="space-y-3">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                            <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-400">Unit / Seksi</div>
                            <div id="workshopDetailUnit" class="mt-1 text-[12px] font-semibold text-slate-800">-</div>
                            <div id="workshopDetailSeksi" class="mt-0.5 text-[11px] text-slate-500">-</div>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                            <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-400">Catatan / Regu</div>
                            <div id="workshopDetailCatatan" class="mt-1 text-[12px] font-semibold text-slate-800">-</div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 p-3">
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <div class="text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Dokumen</div>
                            <a id="workshopDetailDocumentsManage" href="#" class="inline-flex items-center gap-1 rounded-md border border-sky-200 bg-sky-50 px-2 py-1 text-[9px] font-semibold text-sky-700 transition hover:bg-sky-100">
                                <i data-lucide="file-plus-2" class="h-3 w-3"></i>
                                Lengkapi Dokumen
                            </a>
                        </div>
                        <div id="workshopDetailDocuments" class="grid gap-2"></div>
                    </div>
                </div>

                <div class="rounded-xl border border-blue-100 bg-blue-50/40 p-3">
                    <div class="text-[10px] font-semibold uppercase tracking-[0.14em] text-blue-500">PIC Display &amp; Uraian Pekerjaan</div>
                    <div id="workshopDetailDisplayWorkPackages" class="mt-3 space-y-2"></div>
                </div>
            </div>
        </div>
    </div>

    <div id="workshopFlowOverlay" class="fixed inset-0 z-40 hidden bg-slate-950/55"></div>
    <div id="workshopFlowModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
        <div class="w-full max-w-md rounded-3xl bg-white p-5 shadow-2xl">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <div class="text-[10px] font-semibold uppercase tracking-[0.18em] text-blue-500">Alur Bengkel</div>
                    <h2 id="workshopFlowTitle" class="mt-1 text-lg font-bold text-slate-900">Order</h2>
                    <p id="workshopFlowSummary" class="mt-1 text-[11px] font-semibold text-slate-500">-</p>
                </div>
                <button type="button" data-close-workshop-flow class="text-2xl leading-none text-slate-400 transition hover:text-slate-700">&times;</button>
            </div>

            <div id="workshopFlowChecklist" class="mt-4 space-y-1.5 text-[11px]"></div>

            <div class="mt-4 rounded-2xl border border-blue-100 bg-blue-50 px-3 py-2.5">
                <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-blue-500">Next Step</div>
                <div id="workshopFlowNext" class="mt-1 text-[11px] font-semibold leading-5 text-slate-700">-</div>
            </div>
        </div>
    </div>

    @include('admin.orders.partials.approval-signature-modal')
    @include('admin.orders.partials.searchable-structure-support')

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const swal = window.Swal;
            const updateUrlTemplate = @json(route('admin.orders.workshop.update', '__ORDER__'));
            const workshopDetailOverlay = document.getElementById('workshopDetailOverlay');
            const workshopDetailModal = document.getElementById('workshopDetailModal');
            const workshopFlowOverlay = document.getElementById('workshopFlowOverlay');
            const workshopFlowModal = document.getElementById('workshopFlowModal');
            const orderModalOverlay = document.getElementById('orderModalOverlay');
            const createModal = document.getElementById('createOrderModal');
            const createForm = document.getElementById('createOrderForm');
            const editModal = document.getElementById('editOrderModal');
            const editForm = document.getElementById('editOrderForm');
            const createUnitKerja = document.getElementById('createUnitKerja');
            const createSeksi = document.getElementById('createSeksi');
            const createPrioritas = document.getElementById('createPrioritas');
            const createPrioritasPrimary = document.getElementById('createPrioritasPrimary');
            const createPrioritasEmergency = document.getElementById('createPrioritasEmergency');
            const createCatatanStatus = document.getElementById('createCatatanStatus');
            const createBiayaDisplay = document.getElementById('createBiayaDisplay');
            const createBiaya = document.getElementById('createBiaya');
            const editUnitKerja = document.getElementById('editUnitKerja');
            const editSeksi = document.getElementById('editSeksi');
            const editCatatanStatus = document.getElementById('editCatatanStatus');
            const editBiayaDisplay = document.getElementById('editBiayaDisplay');
            const editBiaya = document.getElementById('editBiaya');
            const oldFormContext = @json(old('form_context'));
            const oldEditOrderKey = @json(old('edit_original_order'));
            const userNoteDetailOptions = @json($userNoteDetailOptions);
            const priorityUrgent = @json(\App\Models\Order::PRIORITY_URGENT);
            const priorityHigh = @json(\App\Models\Order::PRIORITY_HIGH);
            const priorityMedium = @json(\App\Models\Order::PRIORITY_MEDIUM);
            const priorityLow = @json(\App\Models\Order::PRIORITY_LOW);
            const defaultWorkshopStatus = @json(\App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value);
            const reguToggleInput = document.getElementById('reguToggleInput');
            const createStructurePair = window.OrderStructureSelectPair?.create({
                unitSelect: createUnitKerja,
                sectionSelect: createSeksi,
                unitPlaceholder: 'Cari atau pilih Unit Kerja...',
                sectionPlaceholder: 'Cari atau pilih Seksi...',
            });
            const editStructurePair = window.OrderStructureSelectPair?.create({
                unitSelect: editUnitKerja,
                sectionSelect: editSeksi,
                unitPlaceholder: 'Cari atau pilih Unit Kerja...',
                sectionPlaceholder: 'Cari atau pilih Seksi...',
            });

            const escapeHtml = (value) => String(value ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');

            const normalizeBiayaDigits = (value) => {
                const amount = String(value ?? '').trim().replace(/^Rp\.?\s*/i, '');
                if (amount === '') {
                    return '';
                }

                // Accept Indonesian thousands separators and zero cents only.
                // Reject negatives, fractions and ambiguous formats instead of changing their value.
                if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,0{1,2})?$/.test(amount)) {
                    return null;
                }

                return amount.split(',')[0].replaceAll('.', '').replace(/^0+(?=\d)/, '');
            };

            const formatBiayaDigits = (value) => value.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

            const setBiayaFieldValue = (displayInput, hiddenInput, value = '') => {
                if (!displayInput || !hiddenInput) {
                    return;
                }

                const digits = normalizeBiayaDigits(value);
                if (digits === null) {
                    displayInput.value = String(value ?? '');
                    hiddenInput.value = displayInput.value;
                    displayInput.setCustomValidity('Masukkan biaya Rupiah tanpa pecahan dan tidak negatif. Contoh: 1.250.000 atau Rp 1.250.000,00.');
                    displayInput.setAttribute('aria-invalid', 'true');
                    return;
                }

                displayInput.setCustomValidity('');
                displayInput.removeAttribute('aria-invalid');
                hiddenInput.value = digits;
                displayInput.value = digits ? formatBiayaDigits(digits) : '';
            };

            const bindBiayaField = (displayInput, hiddenInput) => {
                displayInput?.addEventListener('input', (event) => {
                    let value = displayInput.value;
                    const editingDigits = (event.inputType === 'insertText' && /^\d+$/.test(event.data || ''))
                        || /^deleteContent/.test(event.inputType || '');

                    // Remove our own grouping during typing, but validate pasted formats in full.
                    if (editingDigits && /^\d+$/.test(hiddenInput.value) && /^[\d.]+$/.test(value)) {
                        value = value.replaceAll('.', '');
                    }
                    setBiayaFieldValue(displayInput, hiddenInput, value);
                    if (value.includes(',') && (event.inputType === 'insertText' || /^deleteContent/.test(event.inputType || ''))) {
                        displayInput.value = value;
                    }
                });
                displayInput?.addEventListener('blur', () => {
                    setBiayaFieldValue(displayInput, hiddenInput, displayInput.value);
                });
            };

            const bindOrderSubmission = (form) => {
                if (!form) {
                    return;
                }

                const buttons = [...form.querySelectorAll('button[type="submit"]')];
                const labels = buttons.map((button) => button.textContent);
                form.addEventListener('submit', (event) => {
                    if (event.defaultPrevented) {
                        return;
                    }
                    if (form.dataset.submitting === 'true') {
                        event.preventDefault();
                        return;
                    }
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        form.reportValidity();
                        return;
                    }

                    form.dataset.submitting = 'true';
                    buttons.forEach((button) => {
                        button.disabled = true;
                        button.textContent = 'Menyimpan...';
                    });
                });

                window.addEventListener('pageshow', () => {
                    delete form.dataset.submitting;
                    buttons.forEach((button, index) => {
                        button.disabled = false;
                        button.textContent = labels[index];
                    });
                });
            };

            const syncModalNoteField = (context, selectedStatus = defaultWorkshopStatus, currentNote = '') => {
                const detailSelect = document.getElementById(`${context}CatatanSelect`);
                const detailTextarea = document.getElementById(`${context}CatatanTextarea`);
                const hiddenInput = document.getElementById(`${context}Catatan`);

                if (!detailSelect || !detailTextarea || !hiddenInput) {
                    return;
                }

                const detailOptions = userNoteDetailOptions[selectedStatus] || [];
                const useSelect = detailOptions.length > 0;
                detailSelect.required = ['approved_workshop', 'approved_workshop_jasa'].includes(selectedStatus);

                detailSelect.innerHTML = '';

                if (useSelect) {
                    const placeholder = document.createElement('option');
                    placeholder.value = '';
                    placeholder.textContent = ['approved_workshop', 'approved_workshop_jasa'].includes(selectedStatus)
                        ? '- Pilih regu workshop -'
                        : selectedStatus === 'approved_jasa'
                            ? '- Pilih jenis jasa (opsional) -'
                            : '- Pilih (opsional) -';
                    detailSelect.appendChild(placeholder);

                    detailOptions.forEach((optionValue) => {
                        const option = document.createElement('option');
                        option.value = optionValue;
                        option.textContent = optionValue;
                        option.selected = currentNote === optionValue;
                        detailSelect.appendChild(option);
                    });

                    detailSelect.classList.remove('hidden');
                    detailSelect.disabled = false;
                    detailTextarea.classList.add('hidden');
                    detailTextarea.disabled = true;
                    detailTextarea.value = '';
                    detailSelect.value = currentNote;
                    hiddenInput.value = detailSelect.value || '';
                    return;
                }

                detailSelect.classList.add('hidden');
                detailSelect.disabled = true;
                detailTextarea.classList.remove('hidden');
                detailTextarea.disabled = false;
                detailTextarea.value = currentNote;
                hiddenInput.value = detailTextarea.value || '';
            };

            const bindModalNoteField = (context) => {
                const statusSelect = document.getElementById(`${context}CatatanStatus`);
                const detailSelect = document.getElementById(`${context}CatatanSelect`);
                const detailTextarea = document.getElementById(`${context}CatatanTextarea`);
                const hiddenInput = document.getElementById(`${context}Catatan`);

                statusSelect?.addEventListener('change', () => {
                    syncModalNoteField(context, statusSelect.value, '');
                });

                detailSelect?.addEventListener('change', () => {
                    if (hiddenInput) {
                        hiddenInput.value = detailSelect.value || '';
                    }
                });

                detailTextarea?.addEventListener('input', () => {
                    if (hiddenInput) {
                        hiddenInput.value = detailTextarea.value || '';
                    }
                });
            };

            const syncPriorityField = (context, currentPriority = priorityLow) => {
                const hiddenInput = document.getElementById(`${context}Prioritas`);
                const primarySelect = document.getElementById(`${context}PrioritasPrimary`);
                const emergencySelect = document.getElementById(`${context}PrioritasEmergency`);

                if (!hiddenInput || !primarySelect || !emergencySelect) {
                    return;
                }

                const primaryValue = currentPriority === priorityUrgent || currentPriority === priorityHigh
                    ? 'emergency'
                    : currentPriority === priorityMedium
                        ? 'high'
                        : 'medium';

                primarySelect.value = primaryValue;

                if (primaryValue === 'emergency') {
                    emergencySelect.classList.remove('hidden');
                    emergencySelect.disabled = false;
                    emergencySelect.value = currentPriority === priorityUrgent ? priorityUrgent : priorityHigh;
                    hiddenInput.value = emergencySelect.value;
                    return;
                }

                emergencySelect.classList.add('hidden');
                emergencySelect.disabled = true;
                emergencySelect.value = priorityHigh;
                hiddenInput.value = primaryValue === 'high' ? priorityMedium : priorityLow;
            };

            const bindPriorityField = (context) => {
                const hiddenInput = document.getElementById(`${context}Prioritas`);
                const primarySelect = document.getElementById(`${context}PrioritasPrimary`);
                const emergencySelect = document.getElementById(`${context}PrioritasEmergency`);

                if (!hiddenInput || !primarySelect || !emergencySelect) {
                    return;
                }

                primarySelect.addEventListener('change', () => {
                    if (primarySelect.value === 'emergency') {
                        emergencySelect.classList.remove('hidden');
                        emergencySelect.disabled = false;
                        if (!emergencySelect.value) {
                            emergencySelect.value = priorityHigh;
                        }
                        hiddenInput.value = emergencySelect.value || priorityHigh;
                        return;
                    }

                    emergencySelect.classList.add('hidden');
                    emergencySelect.disabled = true;
                    hiddenInput.value = primarySelect.value === 'high' ? priorityMedium : priorityLow;
                });

                emergencySelect.addEventListener('change', () => {
                    hiddenInput.value = emergencySelect.value || priorityHigh;
                });
            };

            const openWorkshopFlow = () => {
                workshopFlowOverlay?.classList.remove('hidden');
                workshopFlowModal?.classList.remove('hidden');
                workshopFlowModal?.classList.add('flex');
                document.body.classList.add('overflow-hidden');
            };

            const openWorkshopDetail = () => {
                workshopDetailOverlay?.classList.remove('hidden');
                workshopDetailModal?.classList.remove('hidden');
                workshopDetailModal?.classList.add('flex');
                document.body.classList.add('overflow-hidden');
            };

            const closeWorkshopFlow = () => {
                workshopFlowOverlay?.classList.add('hidden');
                workshopFlowModal?.classList.add('hidden');
                workshopFlowModal?.classList.remove('flex');
                document.body.classList.remove('overflow-hidden');
            };

            const closeWorkshopDetail = () => {
                workshopDetailOverlay?.classList.add('hidden');
                workshopDetailModal?.classList.add('hidden');
                workshopDetailModal?.classList.remove('flex');
                document.body.classList.remove('overflow-hidden');
            };

            const openCreateOrderModal = () => {
                orderModalOverlay?.classList.remove('hidden');
                editModal?.classList.add('hidden');
                editModal?.classList.remove('flex');
                createModal?.classList.remove('hidden');
                createModal?.classList.add('flex');
                document.body.classList.add('overflow-hidden');
            };

            const openEditOrderModal = () => {
                orderModalOverlay?.classList.remove('hidden');
                createModal?.classList.add('hidden');
                createModal?.classList.remove('flex');
                editModal?.classList.remove('hidden');
                editModal?.classList.add('flex');
                document.body.classList.add('overflow-hidden');
            };

            const closeOrderModals = () => {
                orderModalOverlay?.classList.add('hidden');
                createModal?.classList.add('hidden');
                createModal?.classList.remove('flex');
                editModal?.classList.add('hidden');
                editModal?.classList.remove('flex');
                document.body.classList.remove('overflow-hidden');
            };

            const closeRowActionMenus = () => {
                document.querySelectorAll('.row-action-menu-panel').forEach((panel) => {
                    panel.classList.add('hidden');
                });
            };

            const showToast = (message, icon = 'success') => {
                if (swal) {
                    swal.fire({
                        toast: true,
                        position: 'bottom-end',
                        showConfirmButton: false,
                        timer: 1500,
                        timerProgressBar: true,
                        icon,
                        title: message,
                    });
                    return;
                }

                alert(message);
            };

            const showAlert = (options) => {
                if (swal) {
                    swal.fire(options);
                    return;
                }

                alert(options.text || options.title || 'Terjadi kesalahan.');
            };

            const setIndicator = (element, visible) => {
                const indicator = element.closest('.relative')?.querySelector('.save-indicator');
                if (indicator) indicator.classList.toggle('hidden', !visible);
            };

            const setRowDisabled = (element, disabled) => {
                const row = element.closest('tr');
                row?.querySelectorAll('select, textarea, button, input[type="text"]').forEach((field) => {
                    field.disabled = disabled;
                });
            };

            const buildUrl = (orderKey) => updateUrlTemplate.replace('__ORDER__', encodeURIComponent(orderKey));

            const sendPatch = async (url, payload, indicatorElement = null) => {
                if (indicatorElement) {
                    setIndicator(indicatorElement, true);
                    setRowDisabled(indicatorElement, true);
                }

                try {
                    const response = await fetch(url, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify(payload),
                        credentials: 'same-origin',
                    });

                    const data = await response.json().catch(() => ({}));

                    if (!response.ok) {
                        throw new Error(data?.error || data?.message || 'Gagal menyimpan data order bengkel.');
                    }

                    showToast(data?.message || 'Status order bengkel berhasil diperbarui.');
                    return data;
                } catch (error) {
                    showToast(error.message || 'Terjadi kesalahan saat menyimpan.', 'error');
                    return null;
                } finally {
                    if (indicatorElement) {
                        setIndicator(indicatorElement, false);
                        setRowDisabled(indicatorElement, false);
                    }
                }
            };

            bindModalNoteField('create');
            bindModalNoteField('edit');
            bindPriorityField('create');
            bindPriorityField('edit');
            bindBiayaField(createBiayaDisplay, createBiaya);
            bindBiayaField(editBiayaDisplay, editBiaya);
            bindOrderSubmission(createForm);
            bindOrderSubmission(editForm);

            document.querySelectorAll('[data-regu-toggle]').forEach((button) => {
                button.addEventListener('click', () => {
                    if (!reguToggleInput) {
                        return;
                    }

                    reguToggleInput.value = button.dataset.reguToggle || '';
                    button.closest('form')?.requestSubmit();
                });
            });

            const syncMaterialHint = (checkbox) => {
                const hint = document.getElementById(checkbox.dataset.materialHint || '');

                if (hint) {
                    hint.hidden = !checkbox.checked;
                }
            };

            const setMaterialService = (prefix, checked, locked = false) => {
                const checkbox = document.getElementById(`${prefix}PelayananMaterial`);

                if (!checkbox) {
                    return;
                }

                checkbox.checked = Boolean(checked);
                checkbox.disabled = Boolean(locked);
                checkbox.closest('label')?.setAttribute(
                    'title',
                    locked ? 'Order ini sudah memiliki dokumen Serah Terima, tidak dapat diubah menjadi Pelayanan Material.' : ''
                );
                syncMaterialHint(checkbox);
            };

            document.querySelectorAll('input[data-material-hint]').forEach((checkbox) => {
                checkbox.addEventListener('change', () => syncMaterialHint(checkbox));
            });

            document.getElementById('openCreateOrderModal')?.addEventListener('click', () => {
                document.getElementById('createNomorOrder').value = '';
                document.getElementById('createNotifikasi').value = '';
                document.getElementById('createNamaPekerjaan').value = '';
                createStructurePair?.reset();
                syncPriorityField('create', priorityLow);
                createCatatanStatus.value = defaultWorkshopStatus;
                document.getElementById('createTargetSelesai').value = '{{ $today }}';
                document.getElementById('createTanggalOrder').value = '{{ $today }}';
                document.getElementById('createDeskripsi').value = 'Order pekerjaan bengkel';
                document.getElementById('createCatatan').value = '';
                document.getElementById('createPicUser').value = '';
                setBiayaFieldValue(createBiayaDisplay, createBiaya);
                setMaterialService('create', false);
                syncModalNoteField('create', defaultWorkshopStatus, '');
                openCreateOrderModal();
            });

            document.querySelectorAll('.row-action-menu-trigger').forEach((button) => {
                button.addEventListener('click', (event) => {
                    event.stopPropagation();

                    const panel = button.closest('.row-action-menu')?.querySelector('.row-action-menu-panel');
                    const shouldOpen = panel?.classList.contains('hidden');

                    closeRowActionMenus();

                    if (panel && shouldOpen) {
                        panel.classList.remove('hidden');
                    }
                });
            });

            document.querySelectorAll('.row-action-menu-panel').forEach((panel) => {
                panel.addEventListener('click', (event) => {
                    event.stopPropagation();
                });
            });

            document.querySelectorAll('.edit-order-trigger').forEach((button) => {
                button.addEventListener('click', () => {
                    if (!editForm) {
                        return;
                    }

                    editForm.action = button.dataset.action || '#';
                    document.getElementById('editOriginalOrder').value = button.dataset.orderKey || '';
                    document.getElementById('editNomorOrder').value = button.dataset.nomorOrder || '';
                    document.getElementById('editNotifikasi').value = button.dataset.notifikasi || '';
                    document.getElementById('editNamaPekerjaan').value = button.dataset.namaPekerjaan || '';
                    syncPriorityField('edit', button.dataset.prioritas || priorityLow);
                    editCatatanStatus.value = button.dataset.catatanStatus || defaultWorkshopStatus;
                    document.getElementById('editTargetSelesai').value = button.dataset.targetSelesai || '{{ $today }}';
                    document.getElementById('editTanggalOrder').value = button.dataset.tanggalOrder || button.dataset.targetSelesai || '{{ $today }}';
                    document.getElementById('editCatatan').value = button.dataset.catatan || '';
                    setBiayaFieldValue(editBiayaDisplay, editBiaya, button.dataset.biaya || '');
                    document.getElementById('editPicUser').value = button.dataset.picUser || '';
                    document.getElementById('editDeskripsi').value = 'Order pekerjaan bengkel';
                    editStructurePair?.setValues(
                        button.dataset.unitKerja || '',
                        button.dataset.seksi || 'Tidak ada seksi',
                        { allowLegacy: true }
                    );
                    syncModalNoteField('edit', button.dataset.catatanStatus || defaultWorkshopStatus, button.dataset.catatan || '');
                    setMaterialService('edit', button.dataset.pelayananMaterial === '1', button.dataset.pelayananMaterialLocked === '1');
                    const excludeCheckbox = document.getElementById('editExcludeFromEfficiency');
                    if (excludeCheckbox) {
                        excludeCheckbox.checked = button.dataset.excludeFromEfficiency === '1';
                    }

                    closeRowActionMenus();
                    openEditOrderModal();
                });
            });

            document.querySelectorAll('.order-efficiency-trigger').forEach((button) => {
                button.addEventListener('click', () => {
                    try {
                        const payload = JSON.parse(button.dataset.efficiencyPayload || '{}');
                        window.dispatchEvent(new CustomEvent('open-order-efficiency-modal', { detail: payload }));
                    } catch (_) {}
                });
            });

            if (oldFormContext === 'create') {
                createStructurePair?.setValues(
                    @json(old('unit_kerja')),
                    @json(old('seksi')),
                    { allowLegacy: false }
                );
                syncPriorityField('create', @json(old('prioritas', \App\Models\Order::PRIORITY_LOW)));
                setBiayaFieldValue(createBiayaDisplay, createBiaya, @json(old('biaya')));
                syncModalNoteField('create', @json(old('catatan_status', \App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value)), @json(old('catatan', '')));
                openCreateOrderModal();
            } else {
                syncModalNoteField('create', defaultWorkshopStatus, '');
            }

            if (oldFormContext === 'edit') {
                const editTrigger = oldEditOrderKey
                    ? document.querySelector(`.edit-order-trigger[data-order-key="${oldEditOrderKey}"]`)
                    : null;

                if (editTrigger && editForm) {
                    editForm.action = editTrigger.dataset.action || '#';
                    document.getElementById('editOriginalOrder').value = oldEditOrderKey || '';
                    document.getElementById('editTanggalOrder').value = @json(old('tanggal_order', $today));
                    document.getElementById('editCatatan').value = @json(old('catatan', ''));
                    document.getElementById('editDeskripsi').value = @json(old('deskripsi', 'Order pekerjaan bengkel'));
                    editCatatanStatus.value = @json(old('catatan_status', \App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value));
                    syncPriorityField('edit', @json(old('prioritas', \App\Models\Order::PRIORITY_LOW)));
                    setBiayaFieldValue(editBiayaDisplay, editBiaya, @json(old('biaya')));
                    editStructurePair?.setValues(
                        @json(old('unit_kerja')),
                        @json(old('seksi')),
                        { allowLegacy: true }
                    );
                    syncModalNoteField('edit', @json(old('catatan_status', \App\Domain\Orders\Enums\OrderUserNoteStatus::ApprovedWorkshop->value)), @json(old('catatan', '')));
                    setMaterialService('edit', @json((bool) old('pelayanan_material')), editTrigger.dataset.pelayananMaterialLocked === '1');
                    const excludeCheckbox = document.getElementById('editExcludeFromEfficiency');
                    if (excludeCheckbox) {
                        excludeCheckbox.checked = @json((bool) old('exclude_from_efficiency'));
                    }
                    openEditOrderModal();
                }
            }

            document.querySelectorAll('.auto-save-select').forEach((select) => {
                select.addEventListener('change', async () => {
                    const orderKey = select.closest('tr')?.querySelector('.workshop-order-key')?.value;
                    if (!orderKey) return;

                    const result = await sendPatch(buildUrl(orderKey), {
                        [select.dataset.field || select.name]: select.value,
                    }, select);

                    if (result && (select.name === 'preparation_status' || select.name === 'progress_status')) {
                        setTimeout(() => window.location.reload(), 500);
                    }
                });
            });

            document.querySelectorAll('.start-workshop-button').forEach((button) => {
                button.addEventListener('click', async () => {
                    const confirmation = swal
                        ? await swal.fire({
                            icon: 'question',
                            title: 'Start Pekerjaan?',
                            text: 'Waktu mulai aktual akan dicatat dan progress berubah menjadi Sementara Proses.',
                            showCancelButton: true,
                            confirmButtonText: 'Ya, mulai',
                            cancelButtonText: 'Batal',
                            confirmButtonColor: '#2563eb',
                        })
                        : { isConfirmed: confirm('Mulai pekerjaan sekarang?') };

                    if (!confirmation.isConfirmed) {
                        return;
                    }

                    button.disabled = true;
                    const result = await sendPatch(button.dataset.startUrl || '', {});
                    if (result) {
                        setTimeout(() => window.location.reload(), 500);
                    } else {
                        button.disabled = false;
                    }
                });
            });

            document.querySelectorAll('.save-note-btn').forEach((button) => {
                button.addEventListener('click', async () => {
                    const row = button.closest('tr');
                    const orderKey = row?.querySelector('.workshop-order-key')?.value;
                    const field = button.dataset.field;
                    if (!row || !orderKey || !field) return;

                    const source = row.querySelector(`[name="${field}"]`);
                    if (!source) return;

                    await sendPatch(buildUrl(orderKey), {
                        [field]: source.value,
                    }, button);
                });
            });

            document.querySelectorAll('[data-note-toggle], [data-note-summary]').forEach((button) => {
                button.addEventListener('click', () => {
                    const group = button.closest('[data-note-group]');
                    const content = group?.querySelector('[data-note-content]');

                    if (button.hasAttribute('data-note-summary')) {
                        content?.classList.remove('hidden');
                    } else {
                        content?.classList.toggle('hidden');
                    }
                    content?.querySelector('textarea')?.focus();
                });
            });

            document.querySelectorAll('.workshop-detail-trigger').forEach((button) => {
                button.addEventListener('click', () => {
                    const documents = JSON.parse(button.dataset.documents || '[]');
                    const displayWorkPackages = JSON.parse(button.dataset.displayWorkPackages || '[]');

                    document.getElementById('workshopDetailTitle').textContent = button.dataset.title || 'Order';
                    document.getElementById('workshopDetailJob').textContent = button.dataset.job || '-';
                    document.getElementById('workshopDetailUnit').textContent = button.dataset.unit || '-';
                    document.getElementById('workshopDetailSeksi').textContent = button.dataset.seksi || '-';
                    document.getElementById('workshopDetailCatatan').textContent = button.dataset.catatan || '-';
                    const manageDocumentsLink = document.getElementById('workshopDetailDocumentsManage');
                    if (manageDocumentsLink) {
                        manageDocumentsLink.href = button.dataset.documentsUrl || '#';
                    }
                    document.getElementById('workshopDetailDocuments').innerHTML = documents.length
                        ? documents.map((document) => `
                            <a href="${escapeHtml(document.url || '#')}" target="_blank" rel="noopener" class="inline-flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700">
                                <span>${escapeHtml(document.label || 'Dokumen')}</span>
                                <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
                            </a>
                        `).join('')
                        : '<div class="rounded-xl border border-dashed border-slate-200 bg-slate-50 px-3 py-4 text-center text-[11px] text-slate-500 sm:col-span-2">Belum ada dokumen.</div>';
                    document.getElementById('workshopDetailDisplayWorkPackages').innerHTML = displayWorkPackages.length
                        ? displayWorkPackages.map((workPackage) => {
                            const assignments = Array.isArray(workPackage.assignments) ? workPackage.assignments : [];
                            const assignmentHtml = assignments.length
                                ? assignments.map((assignment) => {
                                    const descriptions = Array.isArray(assignment.descriptions)
                                        ? assignment.descriptions.filter((description) => description)
                                        : [];

                                    return `
                                        <div class="rounded-lg border border-slate-200 bg-white px-3 py-2">
                                            <div class="text-[11px] font-bold text-slate-900">${escapeHtml(assignment.name || '-')}</div>
                                            ${descriptions.length
                                                ? `<ul class="mt-1 list-disc space-y-0.5 pl-4 text-[10px] leading-4 text-slate-600">${descriptions.map((description) => `<li>${escapeHtml(description)}</li>`).join('')}</ul>`
                                                : '<div class="mt-1 text-[10px] text-slate-400">Uraian pekerjaan belum diisi.</div>'}
                                        </div>
                                    `;
                                }).join('')
                                : '<div class="rounded-lg border border-dashed border-slate-200 bg-white px-3 py-2 text-[10px] text-slate-400">PIC belum ditentukan.</div>';

                            return `
                                <div class="rounded-lg border border-blue-100 bg-white/70 p-2">
                                    <div class="text-[10px] font-bold text-blue-700">${escapeHtml(workPackage.display_no || 'Paket')}</div>
                                    <div class="mt-0.5 text-[10px] font-semibold text-slate-600">${escapeHtml(workPackage.job_name || '-')}</div>
                                    <div class="mt-2 space-y-1.5">${assignmentHtml}</div>
                                </div>
                            `;
                        }).join('')
                        : '<div class="rounded-xl border border-dashed border-blue-100 bg-white px-3 py-4 text-center text-[11px] text-slate-500">Belum ada PIC atau uraian pekerjaan pada Display.</div>';

                    window.lucide?.createIcons();
                    openWorkshopDetail();
                });
            });

            document.querySelectorAll('.workshop-flow-trigger').forEach((button) => {
                button.addEventListener('click', () => {
                    const checklist = JSON.parse(button.dataset.checklist || '[]');
                    document.getElementById('workshopFlowTitle').textContent = button.dataset.title || 'Order';
                    document.getElementById('workshopFlowSummary').textContent = button.dataset.summary || '-';
                    document.getElementById('workshopFlowNext').textContent = button.dataset.next || '-';
                    document.getElementById('workshopFlowChecklist').innerHTML = checklist.map((item) => `
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2">
                            <div class="min-w-0">
                                <div class="font-medium text-slate-700">${escapeHtml(item.label || '-')}</div>
                                <div class="mt-0.5 truncate text-[10px] text-slate-400">${escapeHtml(item.value || '-')}</div>
                            </div>
                            <span class="inline-flex rounded-full px-2 py-0.5 text-[9px] font-semibold ${item.ready ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-500'}">${item.ready ? 'OK' : 'Belum'}</span>
                        </div>
                    `).join('');
                    openWorkshopFlow();
                });
            });

            workshopFlowOverlay?.addEventListener('click', closeWorkshopFlow);
            workshopDetailOverlay?.addEventListener('click', closeWorkshopDetail);
            orderModalOverlay?.addEventListener('click', closeOrderModals);
            document.addEventListener('click', (event) => {
                if (!event.target.closest('.row-action-menu')) {
                    closeRowActionMenus();
                }
            });
            document.querySelectorAll('[data-close-order-modal]').forEach((button) => {
                button.addEventListener('click', closeOrderModals);
            });
            document.querySelectorAll('[data-close-workshop-detail]').forEach((button) => {
                button.addEventListener('click', closeWorkshopDetail);
            });
            document.querySelectorAll('[data-close-workshop-flow]').forEach((button) => {
                button.addEventListener('click', closeWorkshopFlow);
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeOrderModals();
                    closeWorkshopDetail();
                    closeWorkshopFlow();
                    closeRowActionMenus();
                }
            });

            const successFlash = document.getElementById('flash-success');
            const errorFlash = document.getElementById('flash-error');

            if (successFlash?.dataset.message) {
                showAlert({
                    icon: 'success',
                    title: 'Berhasil',
                    text: successFlash.dataset.message,
                    timer: 1600,
                    showConfirmButton: false,
                });
            }

            const workPackageOrder = document.getElementById('work-package-order');
            const workPackagePayload = workPackageOrder?.dataset.payload ? JSON.parse(workPackageOrder.dataset.payload) : null;
            const hasEfficiencyPrompt = Boolean(@json(($canManageEfficiency ?? false) && session()->has('efficiency_prompt_order')));
            const showWorkPackagePrompt = () => {
                if (workPackagePayload?.url && swal) {
                    swal.fire({
                        icon: 'success',
                        title: 'Order berhasil dibuat',
                        text: `Order ${workPackagePayload.nomor_order} berhasil dibuat. Apakah pekerjaan ini perlu dibagi menjadi beberapa paket?`,
                        showCancelButton: true,
                        confirmButtonText: 'Atur Pembagian Pekerjaan',
                        cancelButtonText: 'Tidak, Selesai',
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = workPackagePayload.url;
                        }
                    });
                }
            };

            if (hasEfficiencyPrompt) {
                window.addEventListener('efficiency-prompt-dismissed', () => {
                    showWorkPackagePrompt();
                }, { once: true });
            } else {
                showWorkPackagePrompt();
            }

            if (errorFlash?.dataset.message) {
                showAlert({
                    icon: 'error',
                    title: 'Gagal',
                    text: errorFlash.dataset.message,
                });
            }

            document.querySelectorAll('.delete-order-form').forEach((form) => {
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    closeRowActionMenus();

                    if (!swal) {
                        if (confirm('Hapus order ini?')) {
                            form.submit();
                        }
                        return;
                    }

                    const result = await swal.fire({
                        icon: 'warning',
                        title: 'Hapus order?',
                        text: 'Order beserta seluruh paket, dokumen, approval, QC, Serah Terima, foto, dan lampiran terkait akan dihapus permanen.',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, hapus',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#e11d48',
                    });

                    if (result.isConfirmed) {
                        form.submit();
                    }
                });
            });
        });
    </script>
    @include('admin.orders.partials.unique-check')
    @include('admin.orders.partials.efficiency-prompt-modal')
    @if ($canManageEfficiency ?? false)
        @include('admin.efficiency.partials.scrap-calculator-modal')
    @endif
</x-layouts.admin>
