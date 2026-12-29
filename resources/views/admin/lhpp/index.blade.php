<x-layouts.admin title="BAST">
    @php
        $approvalReassignmentUserOptions = ($approvalReassignmentUsers ?? collect())
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'nomor_hp' => $user->nomor_hp,
            ])
            ->values();
    @endphp

    @if (session('status'))
        <div id="admin-bast-status-alert" data-message="{{ session('status') }}" class="hidden"></div>
    @endif

    <div class="order-list-compact woms-exec-page space-y-3.5">
        <section class="woms-exec-hero" aria-label="Header & Filter BAST">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="file-text" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">BAST</h1>

                        <form method="GET" action="{{ route('admin.lhpp.index') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                            <label class="woms-exec-search-pill">
                                <i data-lucide="search" class="h-3.5 w-3.5 shrink-0 text-slate-400"></i>
                                <input
                                    type="text"
                                    name="search"
                                    value="{{ $search }}"
                                    placeholder="Cari nomor order, pekerjaan, area..."
                                >
                            </label>

                            <button type="submit" class="woms-exec-pill-submit transition">
                                <i data-lucide="search" class="h-3 w-3"></i>
                                Cari
                            </button>

                            @if (trim((string) $search) !== '')
                                <a href="{{ route('admin.lhpp.index', ['tab' => $activeTab]) }}" class="woms-exec-pill-reset transition">
                                    <i data-lucide="rotate-ccw" class="h-3 w-3"></i>
                                    Reset
                                </a>
                            @endif
                        </form>
                    </div>
                </div>
            </div>
        </section>

        <nav class="woms-exec-tab-track no-scrollbar" aria-label="Status BAST">
            @foreach ($tabOptions as $tabKey => $tabLabel)
                @php
                    $isActive = $activeTab === $tabKey;
                    $query = ['tab' => $tabKey];

                    if (trim((string) $search) !== '') {
                        $query['search'] = $search;
                    }
                @endphp
                <a
                    href="{{ route('admin.lhpp.index', $query) }}"
                    @if ($isActive) aria-current="page" @endif
                    class="woms-exec-tab-item transition {{ $isActive ? 'woms-exec-tab-item-active' : '' }}"
                >
                    <span>{{ $tabLabel }}</span>
                    <span class="woms-exec-tab-count">{{ $tabCounts[$tabKey] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        <section class="order-list-panel overflow-hidden rounded-[1.35rem] border border-slate-200 bg-white shadow-sm">

            <div class="overflow-x-auto">
                <table class="min-w-full table-fixed bg-white text-[11px] text-slate-700">
                    <colgroup>
                        <col class="w-[17%]">
                        <col class="w-[23%]">
                        <col class="w-[9%]">
                        <col class="w-[13%]">
                        <col class="w-[28%]">
                        <col class="w-[10%]">
                    </colgroup>
                    <thead class="bg-slate-100 text-slate-700 uppercase tracking-wide">
                        <tr>
                            <th class="px-4 py-2 text-left font-semibold">Order</th>
                            <th class="px-4 py-2 text-left font-semibold">Detail Pekerjaan</th>
                            <th class="px-4 py-2 text-left font-semibold">Tanggal Dibuat</th>
                            <th class="px-4 py-2 text-left font-semibold">Biaya / Garansi</th>
                            <th class="px-4 py-2 text-left font-semibold">
                                <div class="flex items-center justify-between gap-2">
                                    <span>Quality Control / Approval</span>
                                    @if ($activeTab === \App\Support\BastIndexTabs::TAB_IN_PROGRESS)
                                        <div class="flex flex-wrap justify-end gap-1">
                                            <form method="POST" action="{{ route('admin.lhpp.approval-token.regenerate-expired-all') }}" class="js-regenerate-expired-approval-form" data-approval-document="BAST/LHPP">
                                                @csrf
                                                <button type="submit" class="inline-flex items-center gap-1 rounded-md bg-amber-500 px-2 py-1 text-[8px] font-bold normal-case tracking-normal text-white shadow-sm transition hover:bg-amber-600">
                                                    <i data-lucide="refresh-cw" class="h-2.5 w-2.5"></i>
                                                    Regenerate Expired
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.lhpp.approval.resend-all') }}" class="js-resend-all-approval-form" data-approval-document="BAST/LHPP">
                                                @csrf
                                                <button type="submit" class="inline-flex items-center gap-1 rounded-md bg-blue-600 px-2 py-1 text-[8px] font-bold normal-case tracking-normal text-white shadow-sm transition hover:bg-blue-700">
                                                    <i data-lucide="send" class="h-2.5 w-2.5"></i>
                                                    Resend Semua
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            </th>
                            <th class="px-4 py-2 text-center font-semibold">PDF BAST</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($lhpps as $lhpp)
                            @php
                                $nomorOrder = $lhpp->nomor_order ?: ($lhpp->order?->nomor_order ?? '-');
                                $nomorPo = $lhpp->purchase_order_number ?: ($lhpp->purchaseOrder?->purchase_order_number ?? '-');
                                $notifikasi = $lhpp->notifikasi ?: ($lhpp->order?->notifikasi ?? '-');
                                $namaPekerjaan = $lhpp->deskripsi_pekerjaan ?: ($lhpp->order?->nama_pekerjaan ?? '-');
                                $terminTwo = $lhpp->terminTwo;
                                $pdfRefreshToken = now()->timestamp;
                                $seksi = $lhpp->seksi ?: ($lhpp->order?->seksi ?? '-');
                                $unitKerja = $lhpp->unit_kerja ?: ($lhpp->order?->unit_kerja ?? '-');
                                $tanggalDibuat = $lhpp->created_at
                                    ? $lhpp->created_at->format('d-m-Y')
                                    : '-';
                                $totalBiaya = (float) ($lhpp->total_aktual_biaya ?? 0);
                                $rawNilaiHpp = $lhpp->nilai_hpp ?? $lhpp->hpp?->total_keseluruhan;
                                $hasHppComparison = $rawNilaiHpp !== null;
                                $nilaiHppBiaya = $hasHppComparison ? (float) $rawNilaiHpp : 0.0;
                                $actualDiffCents = $hasHppComparison
                                    ? ((int) round($totalBiaya * 100) - (int) round($nilaiHppBiaya * 100))
                                    : 0;
                                $actualDiffRounded = $hasHppComparison
                                    ? (int) round($totalBiaya - $nilaiHppBiaya)
                                    : 0;
                                $isManualItemSource = $lhpp->usesManualItems();
                                $isActualOverHpp = $isManualItemSource && $hasHppComparison && $actualDiffCents > 0;
                                $manualDiffShortLabel = ! $hasHppComparison
                                    ? ''
                                    : ($actualDiffCents > 0
                                        ? '+Rp'.number_format(abs($actualDiffRounded), 0, ',', '.')
                                        : ($actualDiffCents < 0
                                            ? '-Rp'.number_format(abs($actualDiffRounded), 0, ',', '.')
                                            : 'Sama dgn HPP'));
                                $manualBastTooltip = $hasHppComparison
                                    ? sprintf(
                                        'Input Aktual Manual — Aktual: Rp%s | HPP: Rp%s%s',
                                        number_format(round($totalBiaya), 0, ',', '.'),
                                        number_format(round($nilaiHppBiaya), 0, ',', '.'),
                                        $manualDiffShortLabel !== '' ? ' ('.$manualDiffShortLabel.')' : ''
                                    )
                                    : sprintf('Input Aktual Manual — Aktual: Rp%s', number_format(round($totalBiaya), 0, ',', '.'));
                                $garansiMonths = $lhpp->garansi?->garansi_months;
                                $isWithoutWarranty = (int) ($garansiMonths ?? -1) === 0;
                                $qualityControlStatus = $lhpp->quality_control_status ?: 'pending';
                                $qualityControlSelectClass = match ($qualityControlStatus) {
                                    'approved' => 'border-emerald-300 bg-emerald-50 text-emerald-700',
                                    'rejected' => 'border-rose-300 bg-rose-50 text-rose-700',
                                    default => 'border-slate-300 bg-white text-slate-700',
                                };
                                $qualityControlHelper = match ($qualityControlStatus) {
                                    'approved' => 'Dokumen lolos quality control.',
                                    'rejected' => 'Dokumen ditolak dan perlu revisi.',
                                    default => 'Pilih approve atau reject untuk quality control.',
                                };
                                $qualityControlHelperClass = match ($qualityControlStatus) {
                                    'approved' => 'text-emerald-600',
                                    'rejected' => 'text-rose-600',
                                    default => 'text-slate-500',
                                };
                                $qualityControlLabel = match ($qualityControlStatus) {
                                    'approved' => 'Disetujui',
                                    'rejected' => 'Ditolak',
                                    default => 'Pending',
                                };
                                $qualityControlLocked = $lhpp->hasApprovalStarted()
                                    || ($terminTwo?->hasApprovalStarted() ?? false);
                                $termin1Paid = ($lhpp->termin1_status ?? 'belum') === 'sudah';
                                $termin2Paid = ! $isWithoutWarranty && ($lhpp->termin2_status ?? 'belum') === 'sudah';
                                $termin1Amount = $termin1Paid
                                    ? (float) ($isWithoutWarranty ? $totalBiaya : ($lhpp->termin_1_nilai ?? round($totalBiaya * 0.95)))
                                    : null;
                                $termin2Amount = $termin2Paid
                                    ? (float) ($lhpp->termin_2_nilai ?? round($totalBiaya * 0.05))
                                    : null;
                                $hasTerminTwo = ! $isWithoutWarranty && filled($terminTwo?->id);
                                $activeSignature = $lhpp->activeSignature ?: $lhpp->signatures->first(fn (\App\Models\LhppBastSignature $signature): bool => $signature->isPending());
                                $activeApprovalLink = $activeSignature?->approvalUrl();
                                $activeApprovalWhatsappUrl = $activeApprovalLink ? \App\Support\ApprovalWhatsappLink::forBast($activeSignature) : null;
                                $isActiveApprovalExpired = $activeSignature?->tokenExpired() ?? false;
                                $isDiropsPending = $activeSignature?->role_key === 'dirops';
                                $terminTwoActiveSignature = $terminTwo?->activeSignature ?: ($terminTwo?->signatures?->first(fn (\App\Models\LhppBastSignature $signature): bool => $signature->isPending()));
                                $terminTwoActiveApprovalLink = $terminTwoActiveSignature?->approvalUrl();
                                $terminTwoActiveApprovalWhatsappUrl = $terminTwoActiveApprovalLink ? \App\Support\ApprovalWhatsappLink::forBast($terminTwoActiveSignature) : null;
                                $terminTwoIsActiveApprovalExpired = $terminTwoActiveSignature?->tokenExpired() ?? false;
                                $terminTwoIsDiropsPending = $terminTwoActiveSignature?->role_key === 'dirops';
                                $terminTwoDiropsSignedDocumentSignature = $terminTwo?->signatures?->first(
                                    fn (\App\Models\LhppBastSignature $signature): bool => $signature->role_key === 'dirops' && $signature->hasUploadedSignedDocument()
                                );
                                $terminTwoDiropsSignedDocumentUrl = $terminTwoDiropsSignedDocumentSignature
                                    ? route('admin.lhpp.dirops-document.show', ['lhppId' => $terminTwo->id])
                                    : null;
                                $diropsSignedDocumentSignature = $lhpp->signatures->first(
                                    fn (\App\Models\LhppBastSignature $signature): bool => $signature->role_key === 'dirops' && $signature->hasUploadedSignedDocument()
                                );
                                $diropsSignedDocumentUrl = $diropsSignedDocumentSignature
                                    ? route('admin.lhpp.dirops-document.show', ['lhppId' => $lhpp->id])
                                    : null;
                                $approvalStatus = $lhpp->approval_status ?? \App\Models\LhppBast::APPROVAL_IN_REVIEW;
                                $approvalLabel = match ($approvalStatus) {
                                    \App\Models\LhppBast::APPROVAL_APPROVED => 'Approval selesai',
                                    \App\Models\LhppBast::APPROVAL_REJECTED => 'Approval ditolak',
                                    default => $activeSignature
                                        ? 'Menunggu '.$activeSignature->displayRoleLabel()
                                        : ($qualityControlStatus === 'approved' ? 'Menunggu approval' : 'Menunggu QC Admin'),
                                };
                                $approvalClass = match ($approvalStatus) {
                                    \App\Models\LhppBast::APPROVAL_APPROVED => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                                    \App\Models\LhppBast::APPROVAL_REJECTED => 'bg-rose-50 text-rose-700 ring-rose-200',
                                    default => 'bg-blue-50 text-blue-700 ring-blue-200',
                                };
                                $approvalProgress = $lhpp->approvalProgressPercent();
                                $signedCount = $lhpp->approvalSignedCount();
                                $totalSteps = $lhpp->approvalStepCount();
                                $isApprovalComplete = $lhpp->approvalCompleted();
                                $approvalSummaryCaption = $isApprovalComplete ? 'Approval selesai' : 'Approval berjalan';
                                $approvalSummaryLabel = $isApprovalComplete
                                    ? 'Semua approver selesai'
                                    : ($activeSignature?->displayRoleLabel() ? 'Menunggu '.$activeSignature->displayRoleLabel() : ($qualityControlStatus === 'approved' ? 'Menunggu approval' : 'Menunggu QC Admin'));
                                $approvalChecklist = $lhpp->signatures->map(function (\App\Models\LhppBastSignature $signature) use ($lhpp): array {
                                    return [
                                        'label' => $signature->displayRoleLabel(),
                                        'original_label' => $signature->role_label,
                                        'name' => $signature->signer_name_snapshot ?: '-',
                                        'signer_user_id' => $signature->signer_user_id,
                                        'status' => $signature->status,
                                        'delegated_from_name' => $signature->delegated_from_name ?: '',
                                        'delegation_reason' => $signature->delegation_reason ?: '',
                                        'can_reassign' => ! in_array($signature->status, [\App\Models\LhppBastSignature::STATUS_SIGNED, \App\Models\LhppBastSignature::STATUS_SKIPPED], true),
                                        'reassign_url' => route('admin.approval-signatures.bast.reassign', $signature),
                                        'can_rollback' => $signature->status === \App\Models\LhppBastSignature::STATUS_SIGNED,
                                        'rollback_url' => $signature->status === \App\Models\LhppBastSignature::STATUS_SIGNED
                                            ? route('admin.lhpp.approval-signatures.rollback', [$lhpp, $signature])
                                            : '',
                                    ];
                                })->values();
                                $activeApprovalModalActions = [
                                    'link' => $activeApprovalLink && ! $isDiropsPending && ! $isActiveApprovalExpired ? $activeApprovalLink : '',
                                    'whatsapp_url' => $activeApprovalLink && ! $isDiropsPending && ! $isActiveApprovalExpired ? $activeApprovalWhatsappUrl : '',
                                    'resend_url' => $activeApprovalLink && ! $isDiropsPending && ! $isActiveApprovalExpired ? route('admin.lhpp.approval.resend', ['lhppId' => $lhpp->id]) : '',
                                ];
                            @endphp

                            <tr class="transition duration-150 hover:bg-slate-50">
                                <td class="px-4 py-3 align-top">
                                    <div class="space-y-1">
                                        <div class="break-words text-[12px] font-black leading-tight text-slate-900">{{ $nomorOrder }}</div>
                                        <div class="break-words text-[9px] font-medium leading-tight text-blue-600">
                                            <span class="font-semibold">Notif :</span> {{ $notifikasi }}
                                        </div>
                                        <div class="break-words text-[9px] font-medium leading-tight text-blue-600">
                                            <span class="font-semibold">PO :</span> {{ $nomorPo }}
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <div class="space-y-2 text-[10px] leading-snug text-slate-600">
                                        <div class="text-[11px] font-bold leading-snug text-slate-900">{{ $namaPekerjaan }}</div>
                                        <div>
                                            <span>Unit: {{ $unitKerja }}</span>
                                            <span class="mx-1 text-slate-300">|</span>
                                        </div>
                                        <div>
                                            <span class="text-blue-600">Seksi: {{ $seksi }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <div class="space-y-1.5">
                                        <div class="text-[11px] font-bold text-slate-900">{{ $tanggalDibuat }}</div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <div class="space-y-1.5">
                                        <div class="text-[12px] font-bold text-slate-900">Rp{{ number_format($totalBiaya, 0, ',', '.') }}</div>
                                        @if ($isManualItemSource)
                                            <div class="space-y-0.5" title="{{ $manualBastTooltip }}">
                                                <span class="inline-flex items-center rounded-full px-1.5 py-0.5 text-[8px] font-bold leading-none ring-1 {{ $isActualOverHpp ? 'bg-rose-50 text-rose-700 ring-rose-200' : 'bg-amber-50 text-amber-700 ring-amber-200' }}">
                                                    {{ $isActualOverHpp ? 'Input Manual · > HPP' : 'Input Manual' }}
                                                </span>
                                                @if ($hasHppComparison && $actualDiffRounded !== 0)
                                                    <div class="text-[8px] font-medium leading-tight {{ $isActualOverHpp ? 'text-rose-600' : 'text-slate-500' }}">
                                                        {{ $manualDiffShortLabel }} dr HPP
                                                    </div>
                                                @endif
                                            </div>
                                        @endif
                                        @if ($garansiMonths === null)
                                            <span class="inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200">
                                                Belum diatur
                                            </span>
                                        @elseif ($isWithoutWarranty)
                                            <span class="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700 ring-1 ring-slate-200">
                                                0 Bulan
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 ring-1 ring-indigo-200">
                                                {{ $garansiMonths }} Bulan
                                            </span>
                                        @endif
                                    </div>
                                </td>

                                <td class="px-4 py-3 align-top">
                                    <div class="flex items-start gap-2">
                                        @if ($qualityControlLocked)
                                            <div class="w-[104px] shrink-0 space-y-1">
                                                <div class="flex h-8 w-full items-center rounded-lg border px-2 text-[10px] font-semibold {{ $qualityControlSelectClass }}">
                                                    {{ $qualityControlLabel }}
                                                </div>
                                                <p class="text-[8px] leading-snug text-slate-500">Terkunci setelah approval dimulai.</p>
                                            </div>
                                        @else
                                            <form method="POST" action="{{ route('admin.lhpp.quality-control', ['lhppId' => $lhpp->id]) }}" class="w-[104px] shrink-0 space-y-1">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="tab" value="{{ $activeTab }}">
                                                <input type="hidden" name="search" value="{{ $search }}">
                                                <input type="hidden" name="page" value="{{ $lhpps->currentPage() }}">
                                                <select
                                                    name="quality_control_status"
                                                    data-initial-status="{{ $qualityControlStatus }}"
                                                    data-is-manual="{{ $isManualItemSource ? '1' : '0' }}"
                                                    data-over-hpp="{{ $isActualOverHpp ? '1' : '0' }}"
                                                    data-order-number="{{ $nomorOrder }}"
                                                    data-actual-label="Rp{{ number_format(round($totalBiaya), 0, ',', '.') }}"
                                                    data-hpp-label="{{ $hasHppComparison ? 'Rp'.number_format(round($nilaiHppBiaya), 0, ',', '.') : '' }}"
                                                    data-diff-label="{{ $manualDiffShortLabel }}"
                                                    class="js-admin-bast-qc-select h-8 w-full rounded-lg border px-2 text-[10px] font-semibold focus:outline-none {{ $qualityControlSelectClass }}"
                                                >
                                                    <option value="pending" @selected($qualityControlStatus === 'pending')>Pilih</option>
                                                    <option value="approved" @selected($qualityControlStatus === 'approved')>Setujui</option>
                                                    <option value="rejected" @selected($qualityControlStatus === 'rejected')>Tolak</option>
                                                </select>
                                                <p class="text-[8px] leading-snug {{ $qualityControlHelperClass }}">{{ $qualityControlHelper }}</p>
                                            </form>
                                        @endif

                                        <div class="min-w-0 flex-1 rounded-xl border border-blue-100 bg-blue-50 px-2 py-1.5 shadow-sm">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex min-w-0 items-center gap-1.5">
                                                    <span class="inline-flex shrink-0 rounded-full bg-white px-1.5 py-0.5 text-[8px] font-bold text-blue-700 ring-1 ring-blue-100">
                                                        {{ $signedCount }}/{{ $totalSteps }} TTD
                                                    </span>
                                                    <span class="truncate text-[9px] font-semibold text-slate-800" title="{{ $approvalSummaryLabel }}">
                                                        {{ $approvalSummaryLabel }}
                                                    </span>
                                                </div>
                                                <button
                                                    type="button"
                                                    class="bast-approval-flow-trigger inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:border-blue-200 hover:bg-blue-100 hover:text-blue-700"
                                                    data-title="{{ $nomorOrder }}"
                                                    data-progress="{{ $approvalProgress }}"
                                                    data-signed-count="{{ $signedCount }}"
                                                    data-total-steps="{{ $totalSteps }}"
                                                    data-caption="{{ $approvalSummaryCaption }}"
                                                    data-summary="{{ $approvalSummaryLabel }}"
                                                    data-checklist='@json($approvalChecklist)'
                                                    data-actions='@json($activeApprovalModalActions)'
                                                    title="Detail approval"
                                                >
                                                    <i data-lucide="info" class="h-3 w-3"></i>
                                                </button>
                                            </div>
                                            <div class="mt-1 flex min-w-0 items-center gap-1 text-[8px] text-slate-400">
                                                <i data-lucide="clock-3" class="h-2.5 w-2.5 shrink-0"></i>
                                                <span class="truncate">
                                                    {{ $approvalSummaryLabel }} · {{ $lhpp->updated_at?->locale('id')->diffForHumans() ?? '-' }}
                                                </span>
                                            </div>
                                            @if ($isActiveApprovalExpired)
                                                <div class="mt-1 text-[8px] font-semibold text-amber-700">Link expired</div>
                                            @endif
                                        </div>
                                    </div>

                                    @if ($isDiropsPending)
                                        <x-bast.dirops-upload :lhpp-id="$lhpp->id" upload-route="admin.lhpp.dirops-document.upload" :label="$isWithoutWarranty ? 'Upload Final DIROPS' : 'Upload Final DIROPS T1'" collapsed />
                                    @endif

                                    @if ($terminTwoIsDiropsPending)
                                        <x-bast.dirops-upload :lhpp-id="$terminTwo->id" upload-route="admin.lhpp.dirops-document.upload" label="Upload Final DIROPS T2" collapsed />
                                    @endif
                                </td>

                                <td class="px-4 py-3 align-top">
                                    <div class="flex flex-wrap justify-center gap-1.5">
                                        <a href="{{ route('admin.lhpp.pdf', ['nomorOrder' => $lhpp->nomor_order, 'termin' => 'termin-1']) }}?refresh={{ $pdfRefreshToken }}"
                                           target="_blank"
                                           rel="noopener"
                                           title="{{ $isWithoutWarranty ? 'Lihat BAST PDF' : 'Lihat BAST Termin 1 (PDF)' }}"
                                           aria-label="{{ $isWithoutWarranty ? 'Lihat BAST PDF' : 'Lihat BAST Termin 1 PDF' }}"
                                           class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 text-[9px] font-black text-rose-700 shadow-sm transition hover:bg-rose-100">
                                            {{ \App\Support\BastDisplayLabel::shortStageLabel('termin_1', $garansiMonths) === 'Pembayaran' ? 'BAST' : 'T1' }}
                                        </a>

                                        @if ($hasTerminTwo)
                                            <a href="{{ route('admin.lhpp.pdf', ['nomorOrder' => $terminTwo->nomor_order, 'termin' => 'termin-2']) }}?refresh={{ $pdfRefreshToken }}"
                                               target="_blank"
                                               rel="noopener"
                                               title="Lihat BAST Termin 2 (PDF)"
                                               aria-label="Lihat BAST Termin 2 PDF"
                                               class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-sky-200 bg-sky-50 text-[9px] font-black text-sky-700 shadow-sm transition hover:bg-sky-100">
                                                T2
                                            </a>
                                        @elseif (! $isWithoutWarranty)
                                            <span class="text-center text-[10px] font-medium text-slate-400">Termin 2 belum dibuat</span>
                                        @endif

                                        @if ($diropsSignedDocumentUrl)
                                            <a href="{{ $diropsSignedDocumentUrl }}" target="_blank" rel="noopener" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 shadow-sm transition hover:bg-emerald-100" title="{{ $isWithoutWarranty ? 'Final DIROPS' : 'Final DIROPS T1' }}">
                                                <i data-lucide="file-check-2" class="h-3 w-3"></i>
                                            </a>
                                        @endif

                                        @if ($terminTwoDiropsSignedDocumentUrl)
                                            <a href="{{ $terminTwoDiropsSignedDocumentUrl }}" target="_blank" rel="noopener" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 shadow-sm transition hover:bg-emerald-100" title="Final DIROPS T2">
                                                <i data-lucide="file-check-2" class="h-3 w-3"></i>
                                            </a>
                                        @endif

                                        <form
                                            method="POST"
                                            action="{{ route('admin.lhpp.destroy', $lhpp) }}"
                                            class="js-admin-delete-bast"
                                            data-order-number="{{ $nomorOrder }}"
                                            data-without-warranty="{{ $isWithoutWarranty ? '1' : '0' }}"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                                            <input type="hidden" name="search" value="{{ $search }}">
                                            <input type="hidden" name="page" value="{{ $lhpps->currentPage() }}">
                                            <button
                                                type="submit"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-300 bg-white text-rose-600 shadow-sm transition hover:bg-rose-50"
                                                title="Hapus seluruh data BAST dan buat ulang"
                                                aria-label="Hapus BAST order {{ $nomorOrder }}"
                                            >
                                                <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-[11px] text-slate-500">
                                    {{ match ($activeTab) {
                                        'in_progress' => 'Belum ada BAST dalam proses approval.',
                                        'approved' => 'Belum ada BAST approved yang menunggu proses berikutnya.',
                                        'history' => 'Belum ada riwayat BAST.',
                                        default => 'Belum ada BAST yang perlu tindakan.',
                                    } }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($lhpps->hasPages())
                <div class="mt-4 border-t border-slate-200 px-4 py-4">
                    {{ $lhpps->links() }}
                </div>
            @endif
        </section>
    </div>

    <div id="bastApprovalFlowModal" class="fixed inset-0 z-[120] hidden overflow-y-auto" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/45"></div>
        <div class="relative flex min-h-full items-start justify-center px-4 pb-6 pt-28 sm:pb-8 sm:pt-32">
            <div data-bast-approval-panel class="my-2 w-full max-w-md overflow-hidden rounded-[1.2rem] border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-[0.18em] text-blue-600">Detail Approval BAST</div>
                        <h2 id="bastApprovalFlowModalTitle" class="mt-1.5 text-[1.2rem] font-bold leading-none tracking-tight text-slate-900">-</h2>
                        <p class="mt-2 text-[11px] text-slate-500">Progress tanda tangan BAST yang sedang berjalan.</p>
                    </div>
                    <button
                        type="button"
                        id="bastApprovalFlowModalClose"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Tutup detail approval BAST"
                    >
                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    </button>
                </div>

                <div class="max-h-[58vh] space-y-3 overflow-y-auto px-4 py-3.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span id="bastApprovalFlowModalCount" class="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-[10px] font-bold text-blue-700 ring-1 ring-blue-100">0/0 TTD</span>
                        <span id="bastApprovalFlowModalPercent" class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold text-slate-600">0%</span>
                    </div>

                    <div id="bastApprovalFlowModalChecklist" class="space-y-2"></div>
                </div>
            </div>
        </div>
    </div>

    <div id="bastApprovalReassignmentModal" class="fixed inset-0 z-[130] hidden overflow-y-auto" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50"></div>
        <div class="relative flex min-h-full items-start justify-center px-4 pb-6 pt-28 sm:pb-8 sm:pt-32">
            <div data-bast-reassignment-panel class="my-2 w-full max-w-md overflow-hidden rounded-[1.2rem] border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-[0.18em] text-orange-600">Alihkan Approver</div>
                        <h2 id="bastApprovalReassignmentTitle" class="mt-1.5 text-[1.1rem] font-bold leading-tight text-slate-900">-</h2>
                        <p id="bastApprovalReassignmentCurrent" class="mt-2 text-[11px] text-slate-500">-</p>
                    </div>
                    <button type="button" id="bastApprovalReassignmentClose" class="inline-flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup alih approver BAST">
                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    </button>
                </div>

                <form id="bastApprovalReassignmentForm" method="POST" action="#" class="space-y-3 px-4 py-3.5">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="bastApprovalReassignmentSigner" class="mb-1.5 block text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Approver PLT</label>
                        <select id="bastApprovalReassignmentSigner" name="signer_user_id" required class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-[12px] font-semibold text-slate-800 focus:border-blue-500 focus:outline-none">
                            <option value="">Pilih user</option>
                        </select>
                    </div>

                    <div>
                        <label for="bastApprovalReassignmentReason" class="mb-1.5 block text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Alasan</label>
                        <textarea id="bastApprovalReassignmentReason" name="delegation_reason" required rows="3" class="block w-full resize-none rounded-lg border border-slate-300 bg-white px-3 py-2 text-[12px] text-slate-800 focus:border-blue-500 focus:outline-none" placeholder="Contoh: pejabat definitif sedang cuti/dinas, approval dialihkan ke PLT."></textarea>
                    </div>

                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-[11px] font-semibold text-slate-600">
                        <input type="checkbox" name="send_email" value="1" checked class="rounded border-slate-300 text-blue-600">
                        Kirim email approval setelah dialihkan
                    </label>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" id="bastApprovalReassignmentCancel" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50">Batal</button>
                        <button type="submit" class="inline-flex items-center rounded-lg bg-orange-600 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-orange-700">Simpan Alih</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="bastApprovalRollbackModal" class="fixed inset-0 z-[135] hidden overflow-y-auto" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50"></div>
        <div class="relative flex min-h-full items-start justify-center px-4 pb-6 pt-28 sm:pb-8 sm:pt-32">
            <div data-bast-rollback-panel class="my-2 w-full max-w-md overflow-hidden rounded-[1.2rem] border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-[0.18em] text-amber-600">Rollback Tanda Tangan</div>
                        <h2 id="bastApprovalRollbackTitle" class="mt-1.5 text-[1.1rem] font-bold leading-tight text-slate-900">-</h2>
                        <p id="bastApprovalRollbackCurrent" class="mt-2 text-[11px] text-slate-500">-</p>
                    </div>
                    <button type="button" id="bastApprovalRollbackClose" class="inline-flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup rollback TTD BAST">
                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    </button>
                </div>

                <form id="bastApprovalRollbackForm" method="POST" action="#" class="space-y-3 px-4 py-3.5">
                    @csrf

                    <p class="rounded-lg border border-amber-100 bg-amber-50 px-3 py-2 text-[11px] leading-5 text-amber-800">
                        Step ini akan dikembalikan menjadi aktif. Step setelahnya akan dikunci ulang. Tanda tangan pada step ini dan step setelahnya akan dibatalkan dari dokumen aktif.
                    </p>

                    <div>
                        <label for="bastApprovalRollbackReason" class="mb-1.5 block text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Alasan Rollback</label>
                        <textarea id="bastApprovalRollbackReason" name="rollback_reason" required minlength="5" maxlength="2000" rows="3" class="block w-full resize-none rounded-lg border border-slate-300 bg-white px-3 py-2 text-[12px] text-slate-800 focus:border-amber-500 focus:outline-none" placeholder="Tuliskan alasan rollback tanda tangan."></textarea>
                    </div>

                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-[11px] font-semibold text-slate-600">
                        <input id="bastApprovalRollbackSendEmail" type="checkbox" name="send_email" value="1" class="rounded border-slate-300 text-amber-600">
                        Kirim ulang link approval ke signer ini setelah rollback
                    </label>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" id="bastApprovalRollbackCancel" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50">Batal</button>
                        <button type="submit" id="bastApprovalRollbackSubmit" class="inline-flex items-center rounded-lg bg-amber-600 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-amber-700">Rollback</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="bastSignatureModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/55 px-4 py-6">
        <div class="w-full max-w-md overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-4 py-3">
                <div>
                    <div class="text-[10px] font-semibold uppercase tracking-[0.16em] text-blue-600">Detail Approval BAST</div>
                    <h2 id="bastSignatureModalTitle" class="mt-1 text-base font-bold text-slate-900">TTD</h2>
                </div>
                <button type="button" data-close-bast-signature-modal class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-50">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="space-y-3 px-4 py-3 text-[11px] text-slate-600">
                <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                    <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-400">Dokumen</div>
                    <div id="bastSignatureModalDocument" class="mt-1 font-bold text-slate-900">-</div>
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    <div class="rounded-lg border border-slate-200 bg-white px-3 py-2">
                        <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-400">Role TTD</div>
                        <div id="bastSignatureModalRole" class="mt-1 font-semibold text-slate-900">-</div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-white px-3 py-2">
                        <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-400">Signer</div>
                        <div id="bastSignatureModalSigner" class="mt-1 font-semibold text-slate-900">-</div>
                    </div>
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    <div class="rounded-lg border border-slate-200 bg-white px-3 py-2">
                        <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-400">Expired Token</div>
                        <div id="bastSignatureModalExpiry" class="mt-1 font-semibold text-slate-900">-</div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-white px-3 py-2">
                        <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-400">Status</div>
                        <div id="bastSignatureModalStatus" class="mt-1 inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold">-</div>
                    </div>
                </div>

                <div id="bastSignatureModalNote" class="rounded-lg border border-blue-100 bg-blue-50 px-3 py-2 text-blue-700">
                    Link approval masih aktif dan bisa dikirim ulang.
                </div>
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-end">
                <button type="button" data-close-bast-signature-modal class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                    Tutup
                </button>
                <a id="bastSignatureWhatsappButton" href="#" target="_blank" rel="noopener noreferrer" class="hidden items-center justify-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100">
                    <i data-lucide="message-circle" class="h-3.5 w-3.5"></i>
                    Kirim WhatsApp
                </a>
                <span id="bastSignatureNoWhatsappButton" class="hidden items-center justify-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-400" title="Nomor WhatsApp approver belum tersedia di user panel">
                    <i data-lucide="message-circle-off" class="h-3.5 w-3.5"></i>
                    No WA
                </span>
                <button id="bastSignatureCopyButton" type="button" class="hidden items-center justify-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 transition hover:bg-blue-100">
                    <i data-lucide="copy" class="h-3.5 w-3.5"></i>
                    Salin Link
                </button>
                <form id="bastSignatureResendForm" method="POST" action="#" class="hidden">
                    @csrf
                    <button type="submit" class="inline-flex items-center justify-center gap-1 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-700 transition hover:bg-sky-100">
                        <i data-lucide="send" class="h-3.5 w-3.5"></i>
                        Resend Email
                    </button>
                </form>
            </div>
        </div>
    </div>

    <x-approval.resend-all-confirmation />
    @include('partials.bast.dirops-upload-script')

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const statusAlert = document.getElementById('admin-bast-status-alert');

            if (statusAlert?.dataset.message && window.Swal) {
                window.Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: statusAlert.dataset.message,
                    timer: 1800,
                    showConfirmButton: false,
                });
            }

            document.querySelectorAll('.js-admin-delete-bast').forEach((form) => {
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const orderNumber = form.dataset.orderNumber || '-';
                    const withoutWarranty = form.dataset.withoutWarranty === '1';
                    const message = withoutWarranty
                        ? `BAST order ${orderNumber} akan dihapus seluruhnya, termasuk item, gambar, signature, token approval, file final, dan LPJ/PPL terkait. Data garansi order tetap dipertahankan. PKM harus membuat BAST ulang.`
                        : `BAST order ${orderNumber} akan dihapus seluruhnya, termasuk Termin 2, item, gambar, signature, token approval, file final, dan LPJ/PPL terkait. Data garansi order tetap dipertahankan. PKM harus membuat BAST ulang.`;

                    if (!window.Swal) {
                        if (window.confirm(`${message}\n\nLanjutkan?`)) form.submit();
                        return;
                    }

                    const result = await window.Swal.fire({
                        icon: 'warning',
                        title: 'Hapus BAST?',
                        text: message,
                        showCancelButton: true,
                        confirmButtonText: 'Ya, hapus seluruhnya',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#e11d48',
                        reverseButtons: true,
                    });

                    if (result.isConfirmed) form.submit();
                });
            });

            document.querySelectorAll('.js-admin-bast-qc-select').forEach((select) => {
                select.addEventListener('change', async () => {
                    const nextStatus = select.value;
                    const previousStatus = select.dataset.initialStatus || 'pending';
                    const isManual = select.dataset.isManual === '1';

                    if (nextStatus !== 'approved' || !isManual) {
                        select.form?.submit();
                        return;
                    }

                    const orderNumber = select.dataset.orderNumber || '-';
                    const actualLabel = select.dataset.actualLabel || 'Rp0';
                    const hppLabel = select.dataset.hppLabel || '';
                    const diffLabel = select.dataset.diffLabel || '';
                    const isOverHpp = select.dataset.overHpp === '1';
                    const comparisonNote = hppLabel
                        ? (isOverHpp
                            ? `Aktual ${actualLabel} melebihi HPP ${hppLabel} (${diffLabel}).`
                            : `Aktual ${actualLabel} vs HPP ${hppLabel}${diffLabel ? ` (${diffLabel})` : ''}.`)
                        : `Aktual ${actualLabel}.`;
                    const message = `BAST order ${orderNumber} dibuat menggunakan Input Aktual Secara Manual. ${comparisonNote} Pastikan rincian item dan volume sudah sesuai sebelum memulai approval.`;

                    if (!window.Swal) {
                        if (window.confirm(`${message}\n\nSetujui Quality Control?`)) {
                            select.form?.submit();
                        } else {
                            select.value = previousStatus;
                        }
                        return;
                    }

                    const result = await window.Swal.fire({
                        icon: isOverHpp ? 'warning' : 'question',
                        title: isOverHpp ? 'Input Manual Melebihi HPP' : 'Setujui QC Input Manual?',
                        text: message,
                        showCancelButton: true,
                        confirmButtonText: 'Ya, setujui QC',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: isOverHpp ? '#e11d48' : '#059669',
                        reverseButtons: true,
                    });

                    if (result.isConfirmed) {
                        select.form?.submit();
                    } else {
                        select.value = previousStatus;
                    }
                });
            });

            const signatureModal = document.getElementById('bastSignatureModal');
            const signatureTitle = document.getElementById('bastSignatureModalTitle');
            const signatureDocument = document.getElementById('bastSignatureModalDocument');
            const signatureRole = document.getElementById('bastSignatureModalRole');
            const signatureSigner = document.getElementById('bastSignatureModalSigner');
            const signatureExpiry = document.getElementById('bastSignatureModalExpiry');
            const signatureStatus = document.getElementById('bastSignatureModalStatus');
            const signatureNote = document.getElementById('bastSignatureModalNote');
            const signatureWhatsappButton = document.getElementById('bastSignatureWhatsappButton');
            const signatureNoWhatsappButton = document.getElementById('bastSignatureNoWhatsappButton');
            const signatureCopyButton = document.getElementById('bastSignatureCopyButton');
            const signatureResendForm = document.getElementById('bastSignatureResendForm');

            const copyToClipboard = async (text) => {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(text);
                    return;
                }

                const textarea = document.createElement('textarea');
                textarea.value = text;
                textarea.setAttribute('readonly', 'readonly');
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
            };

            const openSignatureModal = (button) => {
                if (!signatureModal) {
                    return;
                }

                const isExpired = button.dataset.expired === '1';
                const isDirops = button.dataset.dirops === '1';
                const link = button.dataset.link || '';
                const whatsappUrl = button.dataset.waUrl || '';
                const resendUrl = button.dataset.resendUrl || '';

                signatureTitle.textContent = button.dataset.title || 'Detail TTD';
                signatureDocument.textContent = button.dataset.document || '-';
                signatureRole.textContent = button.dataset.role || '-';
                signatureSigner.textContent = button.dataset.signer || '-';
                signatureExpiry.textContent = button.dataset.expiry || '-';

                signatureStatus.className = 'mt-1 inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold';

                if (isExpired) {
                    signatureStatus.classList.add('bg-amber-100', 'text-amber-800', 'ring-1', 'ring-amber-200');
                    signatureStatus.textContent = 'Token expired';
                    signatureNote.className = 'rounded-lg border border-amber-100 bg-amber-50 px-3 py-2 text-amber-800';
                    signatureNote.textContent = 'Token approval sudah expired. Buat/kirim ulang token dari alur approval bila diperlukan.';
                } else if (isDirops) {
                    signatureStatus.classList.add('bg-orange-100', 'text-orange-800', 'ring-1', 'ring-orange-200');
                    signatureStatus.textContent = 'Menunggu PKM';
                    signatureNote.className = 'rounded-lg border border-orange-100 bg-orange-50 px-3 py-2 text-orange-800';
                    signatureNote.textContent = 'Step DIROPS menunggu dokumen final dari PKM, sehingga tidak memakai link approval email biasa.';
                } else if (link) {
                    signatureStatus.classList.add('bg-emerald-100', 'text-emerald-800', 'ring-1', 'ring-emerald-200');
                    signatureStatus.textContent = 'Link aktif';
                    signatureNote.className = 'rounded-lg border border-blue-100 bg-blue-50 px-3 py-2 text-blue-700';
                    signatureNote.textContent = whatsappUrl
                        ? 'Link approval masih aktif. Anda bisa mengirim link via WhatsApp atau mengirim ulang email approval.'
                        : 'Link approval masih aktif, tetapi nomor WhatsApp approver belum tersedia di user panel. Email approval masih bisa dikirim ulang.';
                } else {
                    signatureStatus.classList.add('bg-slate-100', 'text-slate-700', 'ring-1', 'ring-slate-200');
                    signatureStatus.textContent = 'Tidak ada link aktif';
                    signatureNote.className = 'rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-slate-600';
                    signatureNote.textContent = 'Belum ada link approval aktif untuk step ini.';
                }

                signatureWhatsappButton?.classList.toggle('hidden', !whatsappUrl);
                signatureWhatsappButton?.classList.toggle('inline-flex', Boolean(whatsappUrl));
                if (signatureWhatsappButton && whatsappUrl) {
                    signatureWhatsappButton.href = whatsappUrl;
                }

                const showNoWhatsapp = Boolean(link && !whatsappUrl && !isExpired && !isDirops);
                signatureNoWhatsappButton?.classList.toggle('hidden', !showNoWhatsapp);
                signatureNoWhatsappButton?.classList.toggle('inline-flex', showNoWhatsapp);

                signatureCopyButton?.classList.toggle('hidden', !link);
                signatureCopyButton?.classList.toggle('inline-flex', Boolean(link));
                if (signatureCopyButton && link) {
                    signatureCopyButton.dataset.link = link;
                    signatureCopyButton.innerHTML = '<i data-lucide="copy" class="h-3.5 w-3.5"></i> Salin Link';
                }

                signatureResendForm?.classList.toggle('hidden', !resendUrl);
                signatureResendForm?.classList.toggle('block', Boolean(resendUrl));
                if (signatureResendForm && resendUrl) {
                    signatureResendForm.action = resendUrl;
                }

                signatureModal.classList.remove('hidden');
                signatureModal.classList.add('flex');

                if (window.lucide) {
                    window.lucide.createIcons();
                }
            };

            const closeSignatureModal = () => {
                signatureModal?.classList.add('hidden');
                signatureModal?.classList.remove('flex');
            };

            document.querySelectorAll('.bast-signature-detail-trigger').forEach((button) => {
                button.addEventListener('click', () => openSignatureModal(button));
            });

            document.querySelectorAll('[data-close-bast-signature-modal]').forEach((button) => {
                button.addEventListener('click', closeSignatureModal);
            });

            signatureModal?.addEventListener('click', (event) => {
                if (event.target === signatureModal) {
                    closeSignatureModal();
                }
            });

            signatureCopyButton?.addEventListener('click', async () => {
                const link = signatureCopyButton.dataset.link || '';

                if (!link) {
                    return;
                }

                try {
                    await copyToClipboard(link);
                    signatureCopyButton.innerHTML = '<i data-lucide="check" class="h-3.5 w-3.5"></i> Disalin';
                    window.lucide?.createIcons();
                    setTimeout(() => {
                        signatureCopyButton.innerHTML = '<i data-lucide="copy" class="h-3.5 w-3.5"></i> Salin Link';
                        window.lucide?.createIcons();
                    }, 1400);
                } catch (error) {
                    signatureCopyButton.innerHTML = '<i data-lucide="copy" class="h-3.5 w-3.5"></i> Salin Link';
                }
            });

            const approvalFlowModal = document.getElementById('bastApprovalFlowModal');
            const approvalFlowModalTitle = document.getElementById('bastApprovalFlowModalTitle');
            const approvalFlowModalCount = document.getElementById('bastApprovalFlowModalCount');
            const approvalFlowModalPercent = document.getElementById('bastApprovalFlowModalPercent');
            const approvalFlowModalChecklist = document.getElementById('bastApprovalFlowModalChecklist');
            const approvalFlowModalClose = document.getElementById('bastApprovalFlowModalClose');
            const approvalReassignmentModal = document.getElementById('bastApprovalReassignmentModal');
            const approvalReassignmentForm = document.getElementById('bastApprovalReassignmentForm');
            const approvalReassignmentTitle = document.getElementById('bastApprovalReassignmentTitle');
            const approvalReassignmentCurrent = document.getElementById('bastApprovalReassignmentCurrent');
            const approvalReassignmentSigner = document.getElementById('bastApprovalReassignmentSigner');
            const approvalReassignmentReason = document.getElementById('bastApprovalReassignmentReason');
            const approvalReassignmentClose = document.getElementById('bastApprovalReassignmentClose');
            const approvalReassignmentCancel = document.getElementById('bastApprovalReassignmentCancel');
            const approvalRollbackModal = document.getElementById('bastApprovalRollbackModal');
            const approvalRollbackForm = document.getElementById('bastApprovalRollbackForm');
            const approvalRollbackTitle = document.getElementById('bastApprovalRollbackTitle');
            const approvalRollbackCurrent = document.getElementById('bastApprovalRollbackCurrent');
            const approvalRollbackReason = document.getElementById('bastApprovalRollbackReason');
            const approvalRollbackSendEmail = document.getElementById('bastApprovalRollbackSendEmail');
            const approvalRollbackSubmit = document.getElementById('bastApprovalRollbackSubmit');
            const approvalRollbackClose = document.getElementById('bastApprovalRollbackClose');
            const approvalRollbackCancel = document.getElementById('bastApprovalRollbackCancel');
            const reassignmentUsers = @json($approvalReassignmentUserOptions);
            const escapeHtml = (value) => String(value ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
            const parseArrayData = (value) => {
                try {
                    const parsed = JSON.parse(value || '[]');
                    return Array.isArray(parsed) ? parsed : [];
                } catch (error) {
                    return [];
                }
            };
            const parseObjectData = (value) => {
                try {
                    const parsed = JSON.parse(value || '{}');
                    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
                } catch (error) {
                    return {};
                }
            };
            const approvalStatusConfig = {
                signed: { label: 'OK', badgeClass: 'border-emerald-200 bg-emerald-50 text-emerald-700', rowClass: 'border-emerald-200 bg-emerald-50' },
                pending: { label: 'Aktif', badgeClass: 'border-blue-200 bg-blue-50 text-blue-700', rowClass: 'border-blue-200 bg-blue-50' },
                locked: { label: 'Menunggu', badgeClass: 'border-slate-200 bg-slate-100 text-slate-500', rowClass: 'border-slate-200 bg-slate-50' },
                skipped: { label: 'Skip', badgeClass: 'border-amber-200 bg-amber-50 text-amber-700', rowClass: 'border-amber-200 bg-amber-50' },
            };

            const openApprovalFlowModal = (button) => {
                if (!approvalFlowModal) {
                    return;
                }

                const checklist = parseArrayData(button.dataset.checklist);
                const actions = parseObjectData(button.dataset.actions);
                const approvalLink = actions.link || '';
                const whatsappUrl = actions.whatsapp_url || '';
                const resendUrl = actions.resend_url || '';
                const signedCount = button.dataset.signedCount || '0';
                const totalSteps = button.dataset.totalSteps || '0';
                const progress = button.dataset.progress || '0';

                approvalFlowModalTitle.textContent = button.dataset.title || '-';
                approvalFlowModalCount.textContent = `${signedCount}/${totalSteps} TTD`;
                approvalFlowModalPercent.textContent = `${progress}%`;
                approvalFlowModalChecklist.innerHTML = checklist.map((item) => {
                    const config = approvalStatusConfig[item.status] || approvalStatusConfig.locked;
                    const isActive = item.status === 'pending' && approvalLink;
                    const canReassign = Boolean(item.can_reassign && item.reassign_url);
                    const canRollback = Boolean(item.can_rollback && item.rollback_url);
                    const actionButtons = isActive
                        ? `
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <button type="button" class="bast-modal-copy-link inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-blue-700 transition hover:bg-blue-100" data-link="${escapeHtml(approvalLink)}">
                                    <i data-lucide="copy" class="h-3 w-3"></i>
                                    Salin Link
                                </button>
                                ${whatsappUrl ? `
                                    <a href="${escapeHtml(whatsappUrl)}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-emerald-700 transition hover:bg-emerald-100">
                                        <i data-lucide="message-circle" class="h-3 w-3"></i>
                                        WhatsApp
                                    </a>
                                ` : `
                                    <span class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-slate-400" title="Nomor WhatsApp approver belum tersedia di user panel">
                                        <i data-lucide="message-circle-off" class="h-3 w-3"></i>
                                        No WA
                                    </span>
                                `}
                                ${resendUrl ? `
                                    <form method="POST" action="${escapeHtml(resendUrl)}" class="inline-block">
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        <button type="submit" class="inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-sky-700 transition hover:bg-sky-100">
                                            <i data-lucide="send" class="h-3 w-3"></i>
                                            Resend
                                        </button>
                                    </form>
                                ` : ''}
                            </div>
                        `
                        : '';
                    const reassignButton = canReassign
                        ? `
                            <button type="button" class="bast-modal-reassign inline-flex items-center gap-1 rounded-lg border border-orange-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-orange-700 transition hover:bg-orange-100" data-item='${escapeHtml(JSON.stringify(item))}'>
                                <i data-lucide="user-cog" class="h-3 w-3"></i>
                                Alihkan
                            </button>
                        `
                        : '';
                    const rollbackButton = canRollback
                        ? `
                            <button type="button" class="bast-modal-rollback inline-flex h-7 w-7 items-center justify-center rounded-lg border border-amber-200 bg-white text-amber-700 transition hover:bg-amber-100" title="Rollback tanda tangan dari step ini" data-item='${escapeHtml(JSON.stringify(item))}'>
                                <i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>
                            </button>
                        `
                        : '';

                    return `
                        <div class="rounded-xl border px-3 py-2.5 ${config.rowClass}">
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="truncate text-[13px] font-medium text-slate-800">${escapeHtml(item.label || '-')}</div>
                                    <div class="mt-1 truncate text-[11px] text-slate-500">${escapeHtml(item.name || '-')}</div>
                                    ${item.delegated_from_name ? `<div class="mt-0.5 text-[9px] text-slate-500">Dialihkan dari ${escapeHtml(item.delegated_from_name)}</div>` : ''}
                                    ${item.delegation_reason ? `<div class="mt-0.5 text-[9px] text-slate-500">Alasan: ${escapeHtml(item.delegation_reason)}</div>` : ''}
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <span class="inline-flex rounded-full border px-2.5 py-1 text-[10px] font-bold ${config.badgeClass}">
                                        ${config.label}
                                    </span>
                                    ${rollbackButton}
                                </div>
                            </div>
                            ${actionButtons}
                            ${reassignButton ? `<div class="mt-2 flex flex-wrap items-center gap-1.5">${reassignButton}</div>` : ''}
                        </div>
                    `;
                }).join('');

                approvalFlowModal.classList.remove('hidden');
                approvalFlowModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('overflow-hidden');
                window.lucide?.createIcons();
            };

            const closeApprovalFlowModal = () => {
                approvalFlowModal?.classList.add('hidden');
                approvalFlowModal?.setAttribute('aria-hidden', 'true');
                if (
                    (!approvalReassignmentModal || approvalReassignmentModal.classList.contains('hidden'))
                    && (!approvalRollbackModal || approvalRollbackModal.classList.contains('hidden'))
                ) {
                    document.body.classList.remove('overflow-hidden');
                }
            };

            const openApprovalReassignmentModal = (item) => {
                if (!approvalReassignmentModal || !approvalReassignmentForm || !approvalReassignmentSigner) {
                    return;
                }

                approvalReassignmentForm.action = item.reassign_url || '#';
                approvalReassignmentTitle.textContent = `PLT ${item.original_label || item.label || '-'}`;
                approvalReassignmentCurrent.textContent = `Saat ini: ${item.name || '-'}${item.delegated_from_name ? ` (dialihkan dari ${item.delegated_from_name})` : ''}`;
                approvalReassignmentReason.value = '';
                approvalReassignmentSigner.innerHTML = '<option value="">Pilih user</option>' + reassignmentUsers.map((user) => `
                    <option value="${escapeHtml(user.id)}" ${String(user.id) === String(item.signer_user_id || '') ? 'disabled' : ''}>
                        ${escapeHtml(user.name || '-')} - ${escapeHtml(user.email || '-')} (${escapeHtml(user.role || '-')})
                    </option>
                `).join('');
                approvalReassignmentModal.classList.remove('hidden');
                approvalReassignmentModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('overflow-hidden');
            };

            const closeApprovalReassignmentModal = () => {
                approvalReassignmentModal?.classList.add('hidden');
                approvalReassignmentModal?.setAttribute('aria-hidden', 'true');
                if (
                    (!approvalFlowModal || approvalFlowModal.classList.contains('hidden'))
                    && (!approvalRollbackModal || approvalRollbackModal.classList.contains('hidden'))
                ) {
                    document.body.classList.remove('overflow-hidden');
                }
            };

            const syncApprovalRollbackSubmit = () => {
                if (!approvalRollbackSubmit || !approvalRollbackSendEmail) {
                    return;
                }

                approvalRollbackSubmit.textContent = approvalRollbackSendEmail.checked
                    ? 'Rollback & Kirim Link'
                    : 'Rollback';
            };

            const openApprovalRollbackModal = (item) => {
                if (!approvalRollbackModal || !approvalRollbackForm || !approvalRollbackReason) {
                    return;
                }

                approvalRollbackForm.action = item.rollback_url || '#';
                approvalRollbackTitle.textContent = item.label || '-';
                approvalRollbackCurrent.textContent = `Signer: ${item.name || '-'}`;
                approvalRollbackReason.value = '';
                if (approvalRollbackSendEmail) {
                    approvalRollbackSendEmail.checked = false;
                }
                syncApprovalRollbackSubmit();
                approvalRollbackModal.classList.remove('hidden');
                approvalRollbackModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('overflow-hidden');
            };

            const closeApprovalRollbackModal = () => {
                approvalRollbackModal?.classList.add('hidden');
                approvalRollbackModal?.setAttribute('aria-hidden', 'true');
                if (
                    (!approvalFlowModal || approvalFlowModal.classList.contains('hidden'))
                    && (!approvalReassignmentModal || approvalReassignmentModal.classList.contains('hidden'))
                ) {
                    document.body.classList.remove('overflow-hidden');
                }
            };

            document.querySelectorAll('.bast-approval-flow-trigger').forEach((button) => {
                button.addEventListener('click', () => openApprovalFlowModal(button));
            });
            approvalFlowModalClose?.addEventListener('click', closeApprovalFlowModal);
            approvalReassignmentClose?.addEventListener('click', closeApprovalReassignmentModal);
            approvalReassignmentCancel?.addEventListener('click', closeApprovalReassignmentModal);
            approvalRollbackClose?.addEventListener('click', closeApprovalRollbackModal);
            approvalRollbackCancel?.addEventListener('click', closeApprovalRollbackModal);
            approvalRollbackSendEmail?.addEventListener('change', syncApprovalRollbackSubmit);
            approvalFlowModal?.addEventListener('click', (event) => {
                if (!event.target.closest('[data-bast-approval-panel]')) {
                    closeApprovalFlowModal();
                }
            });
            approvalReassignmentModal?.addEventListener('click', (event) => {
                if (!event.target.closest('[data-bast-reassignment-panel]')) {
                    closeApprovalReassignmentModal();
                }
            });
            approvalRollbackModal?.addEventListener('click', (event) => {
                if (!event.target.closest('[data-bast-rollback-panel]')) {
                    closeApprovalRollbackModal();
                }
            });
            approvalFlowModalChecklist?.addEventListener('click', async (event) => {
                const copyButton = event.target.closest('.bast-modal-copy-link');
                const reassignButton = event.target.closest('.bast-modal-reassign');
                const rollbackButton = event.target.closest('.bast-modal-rollback');

                if (rollbackButton) {
                    try {
                        openApprovalRollbackModal(JSON.parse(rollbackButton.dataset.item || '{}'));
                    } catch (error) {
                        openApprovalRollbackModal({});
                    }
                    return;
                }

                if (reassignButton) {
                    try {
                        openApprovalReassignmentModal(JSON.parse(reassignButton.dataset.item || '{}'));
                    } catch (error) {
                        openApprovalReassignmentModal({});
                    }
                    return;
                }

                if (!copyButton) {
                    return;
                }

                await copyToClipboard(copyButton.dataset.link || '');
                copyButton.innerHTML = '<i data-lucide="check" class="h-3 w-3"></i> Disalin';
                window.lucide?.createIcons();
            });
        });
    </script>
</x-layouts.admin>
