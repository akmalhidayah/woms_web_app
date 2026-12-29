<x-layouts.admin title="Create HPP">
    @php
        $formatRupiah = fn ($value): string => number_format((float) $value, 0, ',', '.');
        $pendingHppOrders = collect($pendingHppOrders ?? []);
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
        <div id="hpp-status-alert" data-message="{{ session('status') }}" class="hidden"></div>
    @endif

    @if (session('warning'))
        <div role="alert" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-[11px] text-amber-800">{{ session('warning') }}</div>
    @endif

    <div class="order-list-compact woms-exec-page space-y-3.5">
        <section class="woms-exec-hero" aria-label="Header & Filter Create HPP">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="pencil" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">Create HPP</h1>

                        <form method="GET" action="{{ route('admin.hpp.index') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                            <label for="hpp-index-search-admin" class="woms-exec-search-pill">
                                <i data-lucide="search" class="h-3.5 w-3.5 shrink-0 text-slate-400"></i>
                                <input
                                    id="hpp-index-search-admin"
                                    name="search"
                                    type="search"
                                    value="{{ $search }}"
                                    placeholder="Cari nomor order, notifikasi, pekerjaan, area..."
                                >
                            </label>

                            <button type="submit" class="woms-exec-pill-submit transition">
                                <i data-lucide="search" class="h-3 w-3"></i>
                                Cari
                            </button>

                            @if ($search !== '')
                                <a href="{{ route('admin.hpp.index', ['tab' => $activeTab]) }}" class="woms-exec-pill-reset transition">
                                    <i data-lucide="rotate-ccw" class="h-3 w-3"></i>
                                    Reset
                                </a>
                            @endif
                        </form>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-3 xl:border-t-0 xl:pt-0">
                    <a href="{{ route('admin.hpp.create') }}" class="woms-exec-btn-primary inline-flex items-center gap-1.5 shadow-xs transition">
                        <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                        Buat HPP
                    </a>
                </div>
            </div>
        </section>

        <nav class="woms-exec-tab-track no-scrollbar" aria-label="Status HPP">
            @foreach ($tabOptions as $tabKey => $tabLabel)
                @php
                    $isActive = $activeTab === $tabKey;
                    $tabUrl = route('admin.hpp.index', array_filter([
                        'tab' => $tabKey,
                        'search' => $search,
                    ], fn ($value): bool => $value !== null && $value !== ''));
                @endphp
                <a
                    href="{{ $tabUrl }}"
                    @if ($isActive) aria-current="page" @endif
                    class="woms-exec-tab-item transition {{ $isActive ? 'woms-exec-tab-item-active' : '' }}"
                >
                    <span>{{ $tabLabel }}</span>
                    <span class="woms-exec-tab-count">{{ $tabCounts[$tabKey] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        <section class="order-list-panel overflow-hidden rounded-[1.5rem] border border-slate-200 bg-white shadow-sm">
            @if ($pendingHppOrders->isNotEmpty())
                <div class="border-b border-slate-200 px-5 py-3.5">
                    <div class="text-slate-700">
                        <div class="flex flex-wrap items-center gap-1.5 text-[10px]">
                            <i data-lucide="triangle-alert" class="h-3 w-3 text-blue-600"></i>
                            <span class="font-bold text-blue-900">Order belum dibuatkan HPP</span>
                            <span class="text-blue-600">({{ $pendingHppOrders->count() }})</span>
                        </div>

                        <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1">
                            @foreach ($pendingHppOrders as $pendingOrder)
                                <div class="flex min-w-0 items-center gap-1.5 text-[9px]">
                                    <span class="font-bold text-slate-800">{{ $pendingOrder['nomor_order'] }}</span>
                                    <span class="text-slate-400">-</span>
                                    <span class="max-w-[260px] truncate text-slate-600">{{ $pendingOrder['nama_pekerjaan'] !== '' ? $pendingOrder['nama_pekerjaan'] : '-' }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="min-w-full table-fixed divide-y divide-slate-200 text-[11px] text-slate-700">
                    <colgroup>
                        <col class="w-[17%]">
                        <col class="w-[29%]">
                        <col class="w-[15%]">
                        <col class="w-[30%]">
                        <col class="w-[9%]">
                    </colgroup>
                    <thead class="bg-slate-200/80 text-slate-700">
                        <tr>
                            <th class="px-5 py-3 text-left text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-600">Order</th>
                            <th class="px-5 py-3 text-left text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-600">Detail Pekerjaan</th>
                            <th class="px-5 py-3 text-left text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-600">Nilai HPP / Status</th>
                            <th class="px-5 py-3 text-left text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-600">
                                <div class="flex items-center justify-between gap-2">
                                    <span>Progress Approval</span>
                                    @if ($activeTab === \App\Support\HppIndexTabs::IN_APPROVAL)
                                        <div class="flex flex-wrap justify-end gap-1">
                                            <form method="POST" action="{{ route('admin.hpp.approval-token.regenerate-expired-all') }}" class="js-regenerate-expired-approval-form" data-approval-document="HPP">
                                                @csrf
                                                <button type="submit" class="inline-flex items-center gap-1 rounded-md bg-amber-500 px-2 py-1 text-[8px] font-bold normal-case tracking-normal text-white shadow-sm transition hover:bg-amber-600">
                                                    <i data-lucide="refresh-cw" class="h-2.5 w-2.5"></i>
                                                    Regenerate Expired
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.hpp.approval.resend-all') }}" class="js-resend-all-approval-form" data-approval-document="HPP">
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
                            <th class="px-5 py-3 text-left text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-600">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $approvalProgress = $row->approvalProgressPercent();
                                $signedCount = $row->approvalSignedCount();
                                $totalSteps = $row->approvalStepCount();
                                $activeSignature = $row->activeSignature ?: $row->signatures->first(fn (\App\Models\HppSignature $signature): bool => $signature->isPending());
                                $isActiveApprovalExpired = $activeSignature?->isPending() && $activeSignature->tokenExpired();
                                $isDiropsPending = $activeSignature?->role_key === 'dirops';
                                $activeApprovalLink = $isActiveApprovalExpired ? null : $row->latestActiveApprovalLink();
                                $isActiveApprovalMissingToken = $activeSignature?->isPending() && ! $isActiveApprovalExpired && ! $activeApprovalLink;
                                $canRegenerateActiveApproval = $activeSignature?->isPending()
                                    && ! $isDiropsPending
                                    && ($isActiveApprovalExpired || $isActiveApprovalMissingToken);
                                $activeApprovalWhatsappUrl = $activeApprovalLink ? \App\Support\ApprovalWhatsappLink::forHpp($activeSignature) : null;
                                $diropsSignedDocumentSignature = $row->signatures->first(
                                    fn (\App\Models\HppSignature $signature): bool => $signature->role_key === 'dirops' && $signature->hasUploadedSignedDocument()
                                );
                                $diropsSignedDocumentUrl = $diropsSignedDocumentSignature
                                    ? route('admin.hpp.dirops-document.show.by-id', $row)
                                    : null;
                                $canReplaceDiropsDocument = auth()->user()?->isSuperAdmin()
                                    && $row->status === \App\Models\Hpp::STATUS_APPROVED
                                    && $diropsSignedDocumentSignature?->isSigned()
                                    && $diropsSignedDocumentSignature->hasUploadedSignedDocument();
                                $currentSignerName = $row->currentApprovalSignerName();
                                $currentSignerLabel = $row->currentApprovalSignerLabel();
                                $isApprovalComplete = $row->approvalCompleted();
                                $approvalSummaryCaption = $isApprovalComplete ? 'Approval selesai' : 'Approval berjalan';
                                $approvalSummaryLabel = $isApprovalComplete
                                    ? 'Semua approver selesai'
                                    : ($currentSignerLabel ?: 'Menunggu approver aktif');
                                $rejectedSignature = $row->signatures->first(function (\App\Models\HppSignature $signature): bool {
                                    return $signature->status === \App\Models\HppSignature::STATUS_SKIPPED
                                        && filled(trim((string) $signature->approval_note));
                                });
                                $approvalChecklist = $row->signatures->map(function (\App\Models\HppSignature $signature) use ($row): array {
                                    return [
                                        'label' => $signature->displayRoleLabel(),
                                        'original_label' => $signature->role_label,
                                        'name' => $signature->displaySignerName(),
                                        'signer_user_id' => $signature->signer_user_id,
                                        'status' => $signature->status,
                                        'delegated_from_name' => $signature->delegated_from_name ?: '',
                                        'delegation_reason' => $signature->delegation_reason ?: '',
                                        'can_reassign' => ! in_array($signature->status, [\App\Models\HppSignature::STATUS_SIGNED, \App\Models\HppSignature::STATUS_SKIPPED], true),
                                        'reassign_url' => route('admin.hpp.approval-signatures.reassign', $signature),
                                        'can_rollback' => $signature->status === \App\Models\HppSignature::STATUS_SIGNED,
                                        'rollback_url' => $signature->status === \App\Models\HppSignature::STATUS_SIGNED
                                            ? route('admin.hpp.approval-signatures.rollback.by-id', [$row, $signature])
                                            : '',
                                    ];
                                })->values();
                                $activeApprovalModalActions = [
                                    'link' => $activeApprovalLink && ! $isDiropsPending ? $activeApprovalLink : '',
                                    'whatsapp_url' => $activeApprovalLink && ! $isDiropsPending ? $activeApprovalWhatsappUrl : '',
                                    'resend_url' => $activeApprovalLink && ! $isDiropsPending ? route('admin.hpp.approval.resend.by-id', $row) : '',
                                    'regenerate_url' => $canRegenerateActiveApproval ? route('admin.hpp.approval-token.regenerate.by-id', $row) : '',
                                    'role_label' => $activeSignature?->displayRoleLabel() ?: '',
                                    'signer_name' => $activeSignature?->displaySignerName() ?: '',
                                ];
                                $scopeOfWork = $row->order?->scopeOfWork;
                                $abnormalitasDocument = $row->order?->documents?->first(
                                    fn (\App\Models\OrderDocument $document): bool => $document->jenis_dokumen === \App\Domain\Orders\Enums\OrderDocumentType::Abnormalitas
                                );
                                $gambarTeknikDocument = $row->order?->documents?->first(
                                    fn (\App\Models\OrderDocument $document): bool => $document->jenis_dokumen === \App\Domain\Orders\Enums\OrderDocumentType::GambarTeknik
                                );
                                $documentIndicators = [
                                    [
                                        'label' => 'SOW',
                                        'title' => 'Scope of Work',
                                        'ready' => $scopeOfWork !== null,
                                        'url' => $scopeOfWork
                                            ? route('admin.hpp.scope-of-work.pdf.by-id', [$row, $scopeOfWork])
                                            : null,
                                    ],
                                    [
                                        'label' => 'Abnormalitas',
                                        'title' => 'Abnormalitas',
                                        'ready' => $abnormalitasDocument !== null,
                                        'url' => $abnormalitasDocument
                                            ? route('admin.hpp.supporting-documents.preview.by-id', [$row, $abnormalitasDocument])
                                            : null,
                                    ],
                                    [
                                        'label' => 'Gambar Teknik',
                                        'title' => 'Gambar Teknik',
                                        'ready' => $gambarTeknikDocument !== null,
                                        'url' => $gambarTeknikDocument
                                            ? route('admin.hpp.supporting-documents.preview.by-id', [$row, $gambarTeknikDocument])
                                            : null,
                                    ],
                                ];
                            @endphp
                            <tr class="align-top hover:bg-slate-50">
                                <td class="px-5 py-3 text-[10px] text-slate-800">
                                    <div class="font-bold text-slate-900">{{ $row->nomor_order }}</div>
                                    <div class="mt-0.5 text-[9px] font-medium text-blue-600">
                                        Notif: {{ $row->order?->notifikasi ?: '-' }}
                                    </div>
                                    @if ($row->creator?->role === \App\Models\User::ROLE_PKM)
                                        <span class="mt-1 inline-flex rounded-full bg-blue-50 px-1.5 py-0.5 text-[8px] font-semibold text-blue-700 ring-1 ring-blue-100">
                                            Dibuat oleh PKM
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="font-semibold leading-4 text-slate-800">{{ $row->nama_pekerjaan }}</div>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[9px]">
                                        <span class="text-slate-500">Unit: <strong class="font-semibold text-slate-700">{{ $row->unit_kerja }}</strong></span>
                                        <span class="text-slate-300">|</span>
                                        <span class="text-blue-500">Seksi: <strong class="font-semibold text-blue-700">{{ $row->order?->seksi ?: '-' }}</strong></span>
                                    </div>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1">
                                        @foreach ($documentIndicators as $documentIndicator)
                                            @if ($documentIndicator['ready'])
                                                <a
                                                    href="{{ $documentIndicator['url'] }}"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 text-[8px] font-semibold text-emerald-700"
                                                    title="{{ $documentIndicator['title'] }} tersedia"
                                                >
                                                    <i data-lucide="check" class="h-2.5 w-2.5"></i>
                                                    {{ $documentIndicator['label'] }}
                                                </a>
                                            @else
                                                <span
                                                    class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[8px] font-semibold text-slate-400"
                                                    title="{{ $documentIndicator['title'] }} belum tersedia"
                                                >
                                                    <i data-lucide="minus" class="h-2.5 w-2.5"></i>
                                                    {{ $documentIndicator['label'] }}
                                                </span>
                                            @endif
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="text-[10px] font-bold text-slate-800">Rp {{ $formatRupiah($row->total_keseluruhan) }}</div>
                                    <span class="mt-1 inline-flex rounded-full px-2 py-0.5 text-[8px] font-semibold {{ $row->statusBadgeClasses() }}">
                                        {{ \App\Models\Hpp::statusOptions()[$row->status] ?? ucfirst(str_replace('_', ' ', $row->status)) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-[11px] text-slate-700">
                                    @if ($row->status === \App\Models\Hpp::STATUS_DRAFT)
                                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-2">
                                            <div class="text-[9px] font-bold uppercase tracking-[0.16em] text-slate-400">Draft</div>
                                            <div class="mt-0.5 text-[9px] font-semibold text-slate-700">Belum submit approval</div>
                                        </div>
                                    @elseif ($row->status === \App\Models\Hpp::STATUS_REJECTED)
                                        <div class="rounded-xl border border-rose-200 bg-rose-50 px-2.5 py-2 shadow-sm">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="inline-flex rounded-full bg-white px-2 py-0.5 text-[8px] font-bold text-rose-700 ring-1 ring-rose-200">
                                                    Rejected
                                                </span>
                                                <button
                                                    type="button"
                                                    class="hpp-approval-flow-trigger inline-flex items-center gap-1 rounded-full border border-rose-200 bg-white px-1.5 py-0.5 text-[8px] font-semibold text-rose-500 transition hover:bg-rose-100 hover:text-rose-700"
                                                    data-title="{{ $row->nomor_order }}"
                                                    data-progress="{{ $approvalProgress }}"
                                                    data-signed-count="{{ $signedCount }}"
                                                    data-total-steps="{{ $totalSteps }}"
                                                    data-caption="Approval ditolak"
                                                    data-summary="{{ $rejectedSignature?->displayRoleLabel() ?: 'Approver menolak HPP' }}"
                                                    data-current-name="{{ $rejectedSignature?->displaySignerName() ?: '-' }}"
                                                    data-checklist='@json($approvalChecklist)'
                                                    data-actions='@json([])'
                                                    title="Detail approval"
                                                >
                                                    <i data-lucide="info" class="h-3 w-3"></i>
                                                </button>
                                            </div>
                                            <div class="mt-2 text-[8px] font-bold uppercase tracking-[0.14em] text-rose-500">
                                                Warning
                                            </div>
                                            <div class="mt-0.5 text-[9px] font-semibold text-rose-800">
                                                HPP ditolak dan harus dihapus lalu dibuat ulang.
                                            </div>
                                            @if ($rejectedSignature?->approval_note)
                                                <div class="mt-2 rounded-lg border border-rose-200 bg-white px-2 py-1.5 text-[9px] leading-4 text-slate-600">
                                                    {{ $rejectedSignature->approval_note }}
                                                </div>
                                            @endif
                                        </div>
                                    @elseif ($totalSteps === 0)
                                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-2.5 py-2">
                                            <div class="text-[9px] font-bold uppercase tracking-[0.16em] text-amber-500">Approval</div>
                                            <div class="mt-0.5 text-[9px] font-semibold text-amber-800">Signature belum dibuat</div>
                                        </div>
                                    @else
                                        <div class="rounded-xl border border-blue-100 bg-blue-50 px-2 py-1.5 shadow-sm">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="inline-flex rounded-full bg-white px-1.5 py-0.5 text-[8px] font-bold text-blue-700 ring-1 ring-blue-100">
                                                        {{ $signedCount }}/{{ $totalSteps }} TTD
                                                    </span>
                                                    <span class="max-w-[130px] truncate text-[9px] font-semibold text-slate-800" title="{{ $approvalSummaryLabel }}">
                                                        {{ $approvalSummaryLabel }}
                                                    </span>
                                                    @if ($isApprovalComplete)
                                                        <span class="inline-flex rounded-full bg-emerald-100 px-1.5 py-0.5 text-[8px] font-bold text-emerald-700">
                                                            Complete
                                                        </span>
                                                    @endif
                                                    @if ($isActiveApprovalExpired)
                                                        <span class="inline-flex rounded-full bg-amber-100 px-1.5 py-0.5 text-[8px] font-bold text-amber-700">
                                                            Link Expired
                                                        </span>
                                                    @endif
                                                </div>
                                                <button
                                                    type="button"
                                                    class="hpp-approval-flow-trigger inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-1.5 py-0.5 text-[8px] font-semibold text-slate-500 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                                                    data-title="{{ $row->nomor_order }}"
                                                    data-progress="{{ $approvalProgress }}"
                                                    data-signed-count="{{ $signedCount }}"
                                                    data-total-steps="{{ $totalSteps }}"
                                                    data-caption="{{ $approvalSummaryCaption }}"
                                                    data-summary="{{ $approvalSummaryLabel }}"
                                                    data-current-name="{{ $currentSignerName ?: '-' }}"
                                                    data-checklist='@json($approvalChecklist)'
                                                    data-actions='@json($activeApprovalModalActions)'
                                                    title="Detail approval"
                                                >
                                                    <i data-lucide="info" class="h-3 w-3"></i>
                                                </button>
                                            </div>

                                            @if ($canRegenerateActiveApproval || $isDiropsPending || $diropsSignedDocumentUrl)
                                                <div class="mt-2 border-t border-blue-100 pt-2">
                                                    <div class="mb-1 text-[8px] font-bold uppercase tracking-[0.14em] text-slate-400">Aksi Approval</div>
                                                    <div class="flex flex-wrap gap-1.5">
                                                        @if ($canRegenerateActiveApproval)
                                                            <form method="POST" action="{{ route('admin.hpp.approval-token.regenerate.by-id', $row) }}">
                                                                @csrf
                                                                <button
                                                                    type="submit"
                                                                    class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-white px-2 py-1 text-[8px] font-semibold text-amber-700 transition hover:bg-amber-100"
                                                                    title="{{ $isActiveApprovalExpired ? 'Perbarui token approval yang sudah expired' : 'Buat ulang token approval yang hilang' }}"
                                                                >
                                                                    <i data-lucide="refresh-cw" class="h-2.5 w-2.5"></i>
                                                                    Regenerate Token
                                                                </button>
                                                            </form>
                                                        @endif

                                                        @if ($isDiropsPending)
                                                            <a href="{{ route('admin.hpp.pdf.by-id', $row) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-white px-2 py-1 text-[8px] font-semibold text-amber-700 transition hover:bg-amber-100" title="Print HPP untuk tanda tangan DIROPS">
                                                                <i data-lucide="printer" class="h-2.5 w-2.5"></i>
                                                                Print
                                                            </a>

                                                            <button
                                                                type="button"
                                                                class="dirops-upload-trigger inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-white px-2 py-1 text-[8px] font-semibold text-emerald-700 transition hover:bg-emerald-100"
                                                                title="Upload dokumen tanda tangan DIROPS"
                                                                data-order="{{ $row->nomor_order }}"
                                                                data-upload-action="{{ route('admin.hpp.dirops-document.upload.by-id', $row) }}"
                                                            >
                                                                <i data-lucide="upload" class="h-2.5 w-2.5"></i>
                                                                Upload Final
                                                            </button>
                                                        @endif

                                                        @if ($diropsSignedDocumentUrl)
                                                            <a href="{{ $diropsSignedDocumentUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-white px-2 py-1 text-[8px] font-semibold text-emerald-700 transition hover:bg-emerald-100" title="Lihat dokumen final DIROPS">
                                                                <i data-lucide="file-check-2" class="h-2.5 w-2.5"></i>
                                                                Dokumen Final
                                                            </a>
                                                            @if ($canReplaceDiropsDocument)
                                                                <button
                                                                    type="button"
                                                                    class="dirops-replace-trigger inline-flex items-center rounded-full border border-slate-200 bg-white px-2 py-1 text-[8px] font-semibold text-slate-600 transition hover:bg-slate-100"
                                                                    title="Ganti dokumen final DIROPS"
                                                                    data-hpp-id="{{ $row->id }}"
                                                                    data-order="{{ $row->nomor_order }}"
                                                                    data-replace-action="{{ route('admin.hpp.dirops-document.replace.by-id', $row) }}"
                                                                >
                                                                    Ganti
                                                                </button>
                                                            @endif
                                                        @endif
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                    <div class="mt-1.5 flex min-w-0 items-center gap-1 text-[8px] text-slate-400">
                                        <i data-lucide="clock-3" class="h-2.5 w-2.5 shrink-0"></i>
                                        <span class="truncate">
                                            {{ $row->activityLabel() }} · {{ $row->updated_at?->locale('id')->diffForHumans() ?? '-' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex flex-nowrap items-center gap-1">
                                        <a href="{{ route('admin.hpp.pdf.by-id', $row) }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50" title="Lihat PDF HPP">
                                            <i data-lucide="file-text" class="h-3 w-3"></i>
                                        </a>

                                        @if ($row->isEditable())
                                            <a href="{{ route('admin.hpp.edit.by-id', $row) }}" class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-blue-700 transition hover:bg-blue-100" title="Edit HPP">
                                                <i data-lucide="pencil" class="h-3 w-3"></i>
                                            </a>
                                        @endif

                                        @if ($row->isDeletable())
                                            <form method="POST" action="{{ route('admin.hpp.destroy', $row) }}" class="delete-hpp-form" data-order="{{ $row->nomor_order }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 text-rose-700 transition hover:bg-rose-100" title="Hapus HPP">
                                                    <i data-lucide="trash-2" class="h-3 w-3"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-[12px] text-slate-500">{{ \App\Support\HppIndexTabs::emptyMessage($activeTab) }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($rows->hasPages())
                <div class="border-t border-slate-200 px-5 py-3">{{ $rows->links() }}</div>
            @endif
        </section>
    </div>

    <div id="hppApprovalFlowModal" class="fixed inset-0 z-[120] hidden overflow-y-auto" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/45"></div>
        <div class="relative flex min-h-full items-start justify-center px-4 pb-6 pt-28 sm:pb-8 sm:pt-32">
            <div data-hpp-approval-panel class="my-2 w-full max-w-md overflow-hidden rounded-[1.2rem] border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-[0.18em] text-blue-600">Status Alur</div>
                        <h2 id="hppApprovalFlowModalTitle" class="mt-1.5 text-[1.2rem] font-bold leading-none tracking-tight text-slate-900">-</h2>
                        <p class="mt-2 text-[11px] text-slate-500">Progress tanda tangan HPP yang sedang berjalan.</p>
                    </div>
                    <button
                        type="button"
                        id="hppApprovalFlowModalClose"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Tutup detail approval HPP"
                    >
                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    </button>
                </div>

                <div class="max-h-[58vh] space-y-3 overflow-y-auto px-4 py-3.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span id="hppApprovalFlowModalCount" class="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-[10px] font-bold text-blue-700 ring-1 ring-blue-100">0/0 TTD</span>
                        <span id="hppApprovalFlowModalPercent" class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold text-slate-600">0%</span>
                    </div>

                    <div id="hppApprovalFlowModalChecklist" class="space-y-2"></div>
                </div>
            </div>
        </div>
    </div>

    <div id="hppApprovalReassignmentModal" class="fixed inset-0 z-[130] hidden overflow-y-auto" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50"></div>
        <div class="relative flex min-h-full items-start justify-center px-4 pb-6 pt-28 sm:pb-8 sm:pt-32">
            <div data-hpp-reassignment-panel class="my-2 w-full max-w-md overflow-hidden rounded-[1.2rem] border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-[0.18em] text-orange-600">Alihkan Approver</div>
                        <h2 id="hppApprovalReassignmentTitle" class="mt-1.5 text-[1.1rem] font-bold leading-tight text-slate-900">-</h2>
                        <p id="hppApprovalReassignmentCurrent" class="mt-2 text-[11px] text-slate-500">-</p>
                    </div>
                    <button type="button" id="hppApprovalReassignmentClose" class="inline-flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup alih approver HPP">
                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    </button>
                </div>

                <form id="hppApprovalReassignmentForm" method="POST" action="#" class="space-y-3 px-4 py-3.5">
                    @csrf
                    @method('PATCH')

                    <div>
                        <label for="hppApprovalReassignmentSigner" class="mb-1.5 block text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Approver PLT</label>
                        <select id="hppApprovalReassignmentSigner" name="signer_user_id" required class="block h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-[12px] font-semibold text-slate-800 focus:border-blue-500 focus:outline-none">
                            <option value="">Pilih user</option>
                        </select>
                    </div>

                    <div>
                        <label for="hppApprovalReassignmentReason" class="mb-1.5 block text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Alasan</label>
                        <textarea id="hppApprovalReassignmentReason" name="delegation_reason" required rows="3" class="block w-full resize-none rounded-lg border border-slate-300 bg-white px-3 py-2 text-[12px] text-slate-800 focus:border-blue-500 focus:outline-none" placeholder="Contoh: pejabat definitif sedang cuti/dinas, approval dialihkan ke PLT."></textarea>
                    </div>

                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-[11px] font-semibold text-slate-600">
                        <input type="checkbox" name="send_email" value="1" checked class="rounded border-slate-300 text-blue-600">
                        Kirim email approval setelah dialihkan
                    </label>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" id="hppApprovalReassignmentCancel" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50">Batal</button>
                        <button type="submit" class="inline-flex items-center rounded-lg bg-orange-600 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-orange-700">Simpan Alih</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="hppApprovalRollbackModal" class="fixed inset-0 z-[135] hidden overflow-y-auto" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50"></div>
        <div class="relative flex min-h-full items-start justify-center px-4 pb-6 pt-28 sm:pb-8 sm:pt-32">
            <div data-hpp-rollback-panel class="my-2 w-full max-w-md overflow-hidden rounded-[1.2rem] border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3.5">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-[0.18em] text-amber-600">Rollback Tanda Tangan</div>
                        <h2 id="hppApprovalRollbackTitle" class="mt-1.5 text-[1.1rem] font-bold leading-tight text-slate-900">-</h2>
                        <p id="hppApprovalRollbackCurrent" class="mt-2 text-[11px] text-slate-500">-</p>
                    </div>
                    <button type="button" id="hppApprovalRollbackClose" class="inline-flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup rollback TTD HPP">
                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    </button>
                </div>

                <form id="hppApprovalRollbackForm" method="POST" action="#" class="space-y-3 px-4 py-3.5">
                    @csrf

                    <p class="rounded-lg border border-amber-100 bg-amber-50 px-3 py-2 text-[11px] leading-5 text-amber-800">
                        Step ini akan dikembalikan menjadi aktif. Step setelahnya akan dikunci ulang. Tanda tangan pada step ini dan step setelahnya akan dibatalkan dari dokumen aktif.
                    </p>

                    <div>
                        <label for="hppApprovalRollbackReason" class="mb-1.5 block text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Alasan Rollback</label>
                        <textarea id="hppApprovalRollbackReason" name="rollback_reason" required minlength="5" maxlength="2000" rows="3" class="block w-full resize-none rounded-lg border border-slate-300 bg-white px-3 py-2 text-[12px] text-slate-800 focus:border-amber-500 focus:outline-none" placeholder="Tuliskan alasan rollback tanda tangan."></textarea>
                    </div>

                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-[11px] font-semibold text-slate-600">
                        <input id="hppApprovalRollbackSendEmail" type="checkbox" name="send_email" value="1" class="rounded border-slate-300 text-amber-600">
                        Kirim ulang link approval ke signer ini setelah rollback
                    </label>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" id="hppApprovalRollbackCancel" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50">Batal</button>
                        <button type="submit" id="hppApprovalRollbackSubmit" class="inline-flex items-center rounded-lg bg-amber-600 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-amber-700">Rollback</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="diropsUploadModal" class="fixed inset-0 z-[125] hidden overflow-y-auto" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/45"></div>
        <div class="relative flex min-h-full items-start justify-center px-4 pb-6 pt-24 sm:pb-8 sm:pt-28">
            <div data-dirops-upload-panel class="my-2 w-full max-w-sm overflow-hidden rounded-[1.15rem] border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-[0.18em] text-emerald-600">Upload Final DIROPS</div>
                        <h2 id="diropsUploadModalTitle" class="mt-1 text-[1.05rem] font-bold leading-tight text-slate-900">-</h2>
                        <p class="mt-1.5 text-[11px] leading-5 text-slate-500">
                            Upload dokumen yang sudah ditandatangani DIROPS. Setelah tersimpan, approval HPP dianggap selesai.
                        </p>
                    </div>
                    <button
                        type="button"
                        id="diropsUploadModalClose"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Tutup upload dokumen DIROPS"
                    >
                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    </button>
                </div>

                <form id="diropsUploadForm" method="POST" enctype="multipart/form-data" class="space-y-3 px-4 py-3.5">
                    @csrf
                    <input type="hidden" name="hpp_order" id="diropsUploadOrder" value="{{ old('hpp_order') }}">

                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-[10px] leading-5 text-slate-600">
                        Gunakan file `PDF`, `PNG`, atau `JPG` maksimal `10 MB`.
                    </div>

                    <div>
                        <label for="signed_document" class="mb-1.5 block text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">Dokumen Final</label>
                        <input
                            id="signed_document"
                            name="signed_document"
                            type="file"
                            accept=".pdf,.png,.jpg,.jpeg"
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-emerald-50 file:px-2.5 file:py-1.5 file:text-[11px] file:font-semibold file:text-emerald-700 focus:border-emerald-500 focus:outline-none"
                        >
                        @error('signed_document')
                            <div class="mt-1.5 text-[10px] font-medium text-rose-600">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" id="diropsUploadCancel" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50">
                            Batal
                        </button>
                        <button type="submit" class="inline-flex items-center rounded-lg bg-emerald-600 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-emerald-700">
                            Upload Dokumen
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if (auth()->user()?->isSuperAdmin())
        <div id="diropsReplaceModal" class="fixed inset-0 z-[125] hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="diropsReplaceModalLabel" aria-hidden="true">
            <div class="absolute inset-0 bg-slate-900/45"></div>
            <div class="relative flex min-h-full items-start justify-center px-4 pb-6 pt-24 sm:pb-8 sm:pt-28">
                <div data-dirops-replace-panel class="my-2 w-full max-w-sm overflow-hidden rounded-[1.15rem] border border-slate-200 bg-white shadow-2xl">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3">
                        <div>
                            <div id="diropsReplaceModalLabel" class="text-[11px] font-semibold uppercase tracking-[0.18em] text-emerald-600">Ganti Dokumen Final DIROPS</div>
                            <h2 id="diropsReplaceModalTitle" class="mt-1 text-[1.05rem] font-bold leading-tight text-slate-900">-</h2>
                            <p class="mt-1.5 text-[11px] leading-5 text-slate-500">Upload PDF pengganti yang sudah ditandatangani DIROPS.</p>
                        </div>
                        <button type="button" id="diropsReplaceModalClose" class="inline-flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Tutup penggantian dokumen DIROPS">
                            <i data-lucide="x" class="h-3.5 w-3.5"></i>
                        </button>
                    </div>

                    <form id="diropsReplaceForm" method="POST" action="#" enctype="multipart/form-data" class="space-y-3 px-4 py-3.5">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="replace_hpp_id" id="diropsReplaceHppId" value="{{ old('replace_hpp_id') }}">
                        <input type="hidden" name="replace_hpp_order" id="diropsReplaceOrder" value="{{ old('replace_hpp_order') }}">

                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-[10px] leading-5 text-slate-600">
                            Gunakan file PDF maksimal 10 MB. File final lama akan diganti setelah upload berhasil.
                        </div>

                        <div>
                            <label for="diropsReplaceDocument" class="mb-1.5 block text-[10px] font-semibold uppercase tracking-[0.14em] text-slate-500">PDF Pengganti</label>
                            <input id="diropsReplaceDocument" name="signed_document" type="file" accept=".pdf,application/pdf" required class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-emerald-50 file:px-2.5 file:py-1.5 file:text-[11px] file:font-semibold file:text-emerald-700 focus:border-emerald-500 focus:outline-none">
                        </div>

                        @if ($errors->getBag('replaceDiropsDocument')->any())
                            <div id="diropsReplaceErrors" role="alert" class="space-y-1 text-[10px] font-medium text-rose-600">
                                @foreach ($errors->getBag('replaceDiropsDocument')->all() as $message)
                                    <div>{{ $message }}</div>
                                @endforeach
                            </div>
                        @endif

                        <div class="flex items-center justify-end gap-2 pt-1">
                            <button type="button" id="diropsReplaceCancel" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50">Batal</button>
                            <button type="submit" id="diropsReplaceSubmit" class="inline-flex items-center rounded-lg bg-emerald-600 px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-emerald-700">Ganti Dokumen</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <x-approval.resend-all-confirmation />

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const statusAlert = document.getElementById('hpp-status-alert');
            const approvalFlowModal = document.getElementById('hppApprovalFlowModal');
            const approvalFlowModalTitle = document.getElementById('hppApprovalFlowModalTitle');
            const approvalFlowModalCount = document.getElementById('hppApprovalFlowModalCount');
            const approvalFlowModalPercent = document.getElementById('hppApprovalFlowModalPercent');
            const approvalFlowModalChecklist = document.getElementById('hppApprovalFlowModalChecklist');
            const approvalFlowModalClose = document.getElementById('hppApprovalFlowModalClose');
            const approvalReassignmentModal = document.getElementById('hppApprovalReassignmentModal');
            const approvalReassignmentForm = document.getElementById('hppApprovalReassignmentForm');
            const approvalReassignmentTitle = document.getElementById('hppApprovalReassignmentTitle');
            const approvalReassignmentCurrent = document.getElementById('hppApprovalReassignmentCurrent');
            const approvalReassignmentSigner = document.getElementById('hppApprovalReassignmentSigner');
            const approvalReassignmentReason = document.getElementById('hppApprovalReassignmentReason');
            const approvalReassignmentClose = document.getElementById('hppApprovalReassignmentClose');
            const approvalReassignmentCancel = document.getElementById('hppApprovalReassignmentCancel');
            const approvalRollbackModal = document.getElementById('hppApprovalRollbackModal');
            const approvalRollbackForm = document.getElementById('hppApprovalRollbackForm');
            const approvalRollbackTitle = document.getElementById('hppApprovalRollbackTitle');
            const approvalRollbackCurrent = document.getElementById('hppApprovalRollbackCurrent');
            const approvalRollbackReason = document.getElementById('hppApprovalRollbackReason');
            const approvalRollbackSendEmail = document.getElementById('hppApprovalRollbackSendEmail');
            const approvalRollbackSubmit = document.getElementById('hppApprovalRollbackSubmit');
            const approvalRollbackClose = document.getElementById('hppApprovalRollbackClose');
            const approvalRollbackCancel = document.getElementById('hppApprovalRollbackCancel');
            const diropsUploadModal = document.getElementById('diropsUploadModal');
            const diropsUploadModalTitle = document.getElementById('diropsUploadModalTitle');
            const diropsUploadModalClose = document.getElementById('diropsUploadModalClose');
            const diropsUploadCancel = document.getElementById('diropsUploadCancel');
            const diropsUploadForm = document.getElementById('diropsUploadForm');
            const diropsUploadOrder = document.getElementById('diropsUploadOrder');
            const diropsUploadRouteTemplate = @json(route('admin.hpp.dirops-document.upload', ['hpp' => '__ORDER__']));
            const diropsReplaceModal = document.getElementById('diropsReplaceModal');
            const diropsReplaceModalTitle = document.getElementById('diropsReplaceModalTitle');
            const diropsReplaceModalClose = document.getElementById('diropsReplaceModalClose');
            const diropsReplaceCancel = document.getElementById('diropsReplaceCancel');
            const diropsReplaceForm = document.getElementById('diropsReplaceForm');
            const diropsReplaceHppId = document.getElementById('diropsReplaceHppId');
            const diropsReplaceOrder = document.getElementById('diropsReplaceOrder');
            const diropsReplaceDocument = document.getElementById('diropsReplaceDocument');
            const diropsReplaceSubmit = document.getElementById('diropsReplaceSubmit');
            const diropsReplaceErrors = document.getElementById('diropsReplaceErrors');
            const diropsReplaceRouteTemplate = @json(route('admin.hpp.dirops-document.replace.by-id', ['hpp' => '__HPP__']));
            const hasDiropsReplaceErrors = @json($errors->getBag('replaceDiropsDocument')->any());
            const reassignmentUsers = @json($approvalReassignmentUserOptions);

            if (statusAlert?.dataset.message && window.Swal) {
                window.Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: statusAlert.dataset.message,
                    timer: 1800,
                    showConfirmButton: false,
                });
            }

            const escapeHtml = (value) => String(value ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');

            const parseArrayData = (rawValue) => {
                if (!rawValue) {
                    return [];
                }

                try {
                    const parsed = JSON.parse(rawValue);
                    return Array.isArray(parsed) ? parsed : [];
                } catch (error) {
                    return [];
                }
            };

            const parseObjectData = (rawValue) => {
                if (!rawValue) {
                    return {};
                }

                try {
                    const parsed = JSON.parse(rawValue);
                    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
                } catch (error) {
                    return {};
                }
            };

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

            const syncBodyScrollLock = () => {
                const shouldLock = [approvalFlowModal, approvalReassignmentModal, approvalRollbackModal, diropsUploadModal, diropsReplaceModal].some((modal) => modal && !modal.classList.contains('hidden'));
                document.body.classList.toggle('overflow-hidden', shouldLock);
            };

            const approvalStatusConfig = {
                signed: {
                    label: 'OK',
                    badgeClass: 'border-emerald-200 bg-emerald-50 text-emerald-700',
                    rowClass: 'border-emerald-200 bg-emerald-50',
                },
                pending: {
                    label: 'Aktif',
                    badgeClass: 'border-blue-200 bg-blue-50 text-blue-700',
                    rowClass: 'border-blue-200 bg-blue-50',
                },
                locked: {
                    label: 'Menunggu',
                    badgeClass: 'border-slate-200 bg-slate-100 text-slate-500',
                    rowClass: 'border-slate-200 bg-slate-50',
                },
                skipped: {
                    label: 'Skip',
                    badgeClass: 'border-amber-200 bg-amber-50 text-amber-700',
                    rowClass: 'border-amber-200 bg-amber-50',
                },
            };

            const openApprovalFlowModal = (button) => {
                if (!approvalFlowModal) {
                    return;
                }

                const checklist = parseArrayData(button.dataset.checklist);
                const progress = button.dataset.progress || '0';
                const signedCount = button.dataset.signedCount || '0';
                const totalSteps = button.dataset.totalSteps || '0';
                const actions = parseObjectData(button.dataset.actions);
                const approvalLink = actions.link || '';
                const whatsappUrl = actions.whatsapp_url || '';
                const resendUrl = actions.resend_url || '';
                const regenerateUrl = actions.regenerate_url || '';

                approvalFlowModalTitle.textContent = button.dataset.title || '-';
                approvalFlowModalCount.textContent = `${signedCount}/${totalSteps} TTD`;
                approvalFlowModalPercent.textContent = `${progress}%`;

                approvalFlowModalChecklist.innerHTML = checklist.map((item) => {
                    const config = approvalStatusConfig[item.status] || approvalStatusConfig.locked;
                    const isPending = item.status === 'pending';
                    const hasApprovalActions = isPending && (approvalLink || regenerateUrl);
                    const canReassign = Boolean(item.can_reassign && item.reassign_url);
                    const canRollback = Boolean(item.can_rollback && item.rollback_url);
                    const actionButtons = hasApprovalActions
                        ? `
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                ${approvalLink ? `
                                    <button
                                        type="button"
                                        class="hpp-modal-copy-link inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-blue-700 transition hover:bg-blue-100"
                                        data-link="${escapeHtml(approvalLink)}"
                                    >
                                        <i data-lucide="copy" class="h-3 w-3"></i>
                                        Salin Link
                                    </button>
                                    ${whatsappUrl ? `
                                        <a
                                            href="${escapeHtml(whatsappUrl)}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-emerald-700 transition hover:bg-emerald-100"
                                        >
                                            <i data-lucide="message-circle" class="h-3 w-3"></i>
                                            WhatsApp
                                        </a>
                                    ` : `
                                        <span
                                            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-slate-400"
                                            title="Nomor WhatsApp approver belum tersedia di user panel"
                                        >
                                            <i data-lucide="message-circle-off" class="h-3 w-3"></i>
                                            No WA
                                        </span>
                                    `}
                                    ${resendUrl ? `
                                        <form method="POST" action="${escapeHtml(resendUrl)}" class="inline-block">
                                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                            <button
                                                type="submit"
                                                class="inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-sky-700 transition hover:bg-sky-100"
                                            >
                                                <i data-lucide="send" class="h-3 w-3"></i>
                                                Resend
                                            </button>
                                        </form>
                                    ` : ''}
                                ` : `
                                    <form method="POST" action="${escapeHtml(regenerateUrl)}" class="inline-block">
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        <button
                                            type="submit"
                                            class="inline-flex items-center gap-1 rounded-lg border border-amber-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-amber-700 transition hover:bg-amber-100"
                                        >
                                            <i data-lucide="refresh-cw" class="h-3 w-3"></i>
                                            Regenerate Token
                                        </button>
                                    </form>
                                `}
                            </div>
                        `
                        : '';
                    const reassignButton = canReassign
                        ? `
                            <button
                                type="button"
                                class="hpp-modal-reassign inline-flex items-center gap-1 rounded-lg border border-orange-200 bg-white px-2.5 py-1.5 text-[10px] font-semibold text-orange-700 transition hover:bg-orange-100"
                                data-item='${escapeHtml(JSON.stringify(item))}'
                            >
                                <i data-lucide="user-cog" class="h-3 w-3"></i>
                                Alihkan
                            </button>
                        `
                        : '';
                    const rollbackButton = canRollback
                        ? `
                            <button
                                type="button"
                                class="hpp-modal-rollback inline-flex h-7 w-7 items-center justify-center rounded-lg border border-amber-200 bg-white text-amber-700 transition hover:bg-amber-100"
                                title="Rollback tanda tangan dari step ini"
                                data-item='${escapeHtml(JSON.stringify(item))}'
                            >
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
                syncBodyScrollLock();

                if (window.lucide) {
                    window.lucide.createIcons();
                }
            };

            const closeApprovalFlowModal = () => {
                if (!approvalFlowModal) {
                    return;
                }

                approvalFlowModal.classList.add('hidden');
                approvalFlowModal.setAttribute('aria-hidden', 'true');
                syncBodyScrollLock();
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
                syncBodyScrollLock();
            };

            const closeApprovalReassignmentModal = () => {
                approvalReassignmentModal?.classList.add('hidden');
                approvalReassignmentModal?.setAttribute('aria-hidden', 'true');
                syncBodyScrollLock();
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
                syncBodyScrollLock();
            };

            const closeApprovalRollbackModal = () => {
                approvalRollbackModal?.classList.add('hidden');
                approvalRollbackModal?.setAttribute('aria-hidden', 'true');
                syncBodyScrollLock();
            };

            approvalFlowModalChecklist?.addEventListener('click', async (event) => {
                const copyButton = event.target.closest('.hpp-modal-copy-link');
                const reassignButton = event.target.closest('.hpp-modal-reassign');
                const rollbackButton = event.target.closest('.hpp-modal-rollback');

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

                const link = copyButton.dataset.link || '';

                if (!link) {
                    return;
                }

                try {
                    await copyToClipboard(link);
                    copyButton.innerHTML = '<i data-lucide="check" class="h-3 w-3"></i> Disalin';
                    window.lucide?.createIcons();
                    setTimeout(() => {
                        copyButton.innerHTML = '<i data-lucide="copy" class="h-3 w-3"></i> Salin Link';
                        window.lucide?.createIcons();
                    }, 1400);
                } catch (error) {
                    if (window.Swal) {
                        window.Swal.fire({
                            icon: 'error',
                            title: 'Gagal menyalin',
                            text: 'Browser memblokir akses clipboard.',
                        });
                    }
                }
            });

            const openDiropsUploadModal = (order, action) => {
                if (!diropsUploadModal || !diropsUploadForm) {
                    return;
                }

                diropsUploadModalTitle.textContent = order || '-';
                diropsUploadForm.action = action || diropsUploadRouteTemplate.replace('__ORDER__', encodeURIComponent(order || ''));
                diropsUploadOrder.value = order || '';
                diropsUploadModal.classList.remove('hidden');
                diropsUploadModal.setAttribute('aria-hidden', 'false');
                syncBodyScrollLock();
            };

            const closeDiropsUploadModal = () => {
                if (!diropsUploadModal) {
                    return;
                }

                diropsUploadModal.classList.add('hidden');
                diropsUploadModal.setAttribute('aria-hidden', 'true');
                syncBodyScrollLock();
            };

            const openDiropsReplaceModal = (hppId, order, action = '', preserveErrors = false) => {
                if (!diropsReplaceModal || !diropsReplaceForm || !/^\d+$/.test(String(hppId))) {
                    return;
                }

                diropsReplaceForm.reset();
                diropsReplaceForm.action = action || diropsReplaceRouteTemplate.replace('__HPP__', hppId);
                diropsReplaceForm.dataset.uploading = '';
                diropsReplaceHppId.value = hppId;
                diropsReplaceOrder.value = order || '';
                diropsReplaceModalTitle.textContent = order || `HPP #${hppId}`;
                diropsReplaceSubmit.disabled = false;
                diropsReplaceSubmit.textContent = 'Ganti Dokumen';
                if (diropsReplaceErrors) {
                    diropsReplaceErrors.hidden = !preserveErrors;
                }
                diropsReplaceModal.classList.remove('hidden');
                diropsReplaceModal.setAttribute('aria-hidden', 'false');
                syncBodyScrollLock();
                diropsReplaceDocument.focus();
            };

            const closeDiropsReplaceModal = () => {
                if (!diropsReplaceModal || diropsReplaceForm?.dataset.uploading === 'true') {
                    return;
                }

                diropsReplaceModal.classList.add('hidden');
                diropsReplaceModal.setAttribute('aria-hidden', 'true');
                syncBodyScrollLock();
            };

            document.querySelectorAll('.hpp-approval-flow-trigger').forEach((button) => {
                button.addEventListener('click', () => openApprovalFlowModal(button));
            });

            approvalFlowModalClose?.addEventListener('click', closeApprovalFlowModal);
            approvalReassignmentClose?.addEventListener('click', closeApprovalReassignmentModal);
            approvalReassignmentCancel?.addEventListener('click', closeApprovalReassignmentModal);
            approvalRollbackClose?.addEventListener('click', closeApprovalRollbackModal);
            approvalRollbackCancel?.addEventListener('click', closeApprovalRollbackModal);
            approvalRollbackSendEmail?.addEventListener('change', syncApprovalRollbackSubmit);
            approvalFlowModal?.addEventListener('click', (event) => {
                if (!event.target.closest('[data-hpp-approval-panel]')) {
                    closeApprovalFlowModal();
                }
            });
            approvalReassignmentModal?.addEventListener('click', (event) => {
                if (!event.target.closest('[data-hpp-reassignment-panel]')) {
                    closeApprovalReassignmentModal();
                }
            });
            approvalRollbackModal?.addEventListener('click', (event) => {
                if (!event.target.closest('[data-hpp-rollback-panel]')) {
                    closeApprovalRollbackModal();
                }
            });

            document.querySelectorAll('.dirops-upload-trigger').forEach((button) => {
                button.addEventListener('click', () => {
                    openDiropsUploadModal(button.dataset.order || '', button.dataset.uploadAction || '');
                });
            });

            diropsUploadModalClose?.addEventListener('click', closeDiropsUploadModal);
            diropsUploadCancel?.addEventListener('click', closeDiropsUploadModal);
            diropsUploadModal?.addEventListener('click', (event) => {
                if (!event.target.closest('[data-dirops-upload-panel]')) {
                    closeDiropsUploadModal();
                }
            });

            document.querySelectorAll('.dirops-replace-trigger').forEach((button) => {
                button.addEventListener('click', () => {
                    openDiropsReplaceModal(button.dataset.hppId || '', button.dataset.order || '', button.dataset.replaceAction || '');
                });
            });

            diropsReplaceModalClose?.addEventListener('click', closeDiropsReplaceModal);
            diropsReplaceCancel?.addEventListener('click', closeDiropsReplaceModal);
            diropsReplaceModal?.addEventListener('click', (event) => {
                if (!event.target.closest('[data-dirops-replace-panel]')) {
                    closeDiropsReplaceModal();
                }
            });
            diropsReplaceForm?.addEventListener('submit', (event) => {
                if (diropsReplaceForm.dataset.uploading === 'true') {
                    event.preventDefault();
                    return;
                }

                diropsReplaceForm.dataset.uploading = 'true';
                diropsReplaceSubmit.disabled = true;
                diropsReplaceSubmit.textContent = 'Mengupload...';
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && approvalFlowModal && !approvalFlowModal.classList.contains('hidden')) {
                    closeApprovalFlowModal();
                }

                if (event.key === 'Escape' && approvalRollbackModal && !approvalRollbackModal.classList.contains('hidden')) {
                    closeApprovalRollbackModal();
                }

                if (event.key === 'Escape' && diropsUploadModal && !diropsUploadModal.classList.contains('hidden')) {
                    closeDiropsUploadModal();
                }

                if (event.key === 'Escape' && diropsReplaceModal && !diropsReplaceModal.classList.contains('hidden')) {
                    closeDiropsReplaceModal();
                }
            });

            document.querySelectorAll('.delete-hpp-form').forEach((form) => {
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();

                    if (!window.Swal) {
                        form.submit();
                        return;
                    }

                    const orderNumber = form.dataset.order || 'HPP ini';
                    const result = await window.Swal.fire({
                        icon: 'warning',
                        title: 'Hapus HPP?',
                        html: `Yakin ingin menghapus HPP untuk order <b>${orderNumber}</b>?`,
                        showCancelButton: true,
                        confirmButtonText: 'Ya, hapus',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#dc2626',
                    });

                    if (result.isConfirmed) {
                        form.submit();
                    }
                });
            });

            if (diropsUploadModal && diropsUploadForm && diropsUploadOrder?.value) {
                openDiropsUploadModal(
                    diropsUploadOrder.value,
                    diropsUploadRouteTemplate.replace('__ORDER__', encodeURIComponent(diropsUploadOrder.value))
                );
            }

            if (hasDiropsReplaceErrors && diropsReplaceHppId?.value) {
                openDiropsReplaceModal(diropsReplaceHppId.value, diropsReplaceOrder?.value || '', '', true);
            }
        });
    </script>
</x-layouts.admin>
