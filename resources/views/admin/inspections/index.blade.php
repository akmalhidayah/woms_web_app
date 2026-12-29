<x-layouts.admin title="Monitoring Inspeksi Peralatan">
    <div class="order-list-compact woms-exec-page space-y-3.5" x-data="{
        remarks: null, loading: false, error: '', requestId: 0,
        approvalModalOpen: false, approvalProgress: null, approvalLoading: false, approvalError: '', approvalRequestId: 0,
        async openApproval(url) {
            const id = ++this.approvalRequestId;
            this.approvalProgress = null; this.approvalError = ''; this.approvalLoading = true;
            this.approvalModalOpen = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error('Progres approval tidak dapat dimuat. Muat ulang halaman dan coba lagi.');
                const data = await response.json();
                if (id === this.approvalRequestId) this.approvalProgress = data;
            } catch (error) {
                if (id === this.approvalRequestId) {
                    this.approvalError = error.message;
                    this.approvalModalOpen = false;
                    window.inspectionSweetAlert.error(error.message, 'Progres approval gagal dimuat');
                }
            }
            finally { if (id === this.approvalRequestId) this.approvalLoading = false; }
        },
        async openRemarks(url) {
            const id = ++this.requestId; this.remarks = null; this.error = ''; this.loading = true;
            this.$refs.remarksDialog.showModal();
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error('Remarks tidak dapat dimuat. Periksa hak akses atau coba lagi.');
                const data = await response.json(); if (id === this.requestId) this.remarks = data;
            } catch (error) {
                if (id === this.requestId) {
                    this.error = error.message;
                    this.$refs.remarksDialog.close();
                    window.inspectionSweetAlert.error(error.message, 'Remarks gagal dimuat');
                }
            }
            finally { if (id === this.requestId) this.loading = false; }
        }
    }">
        <section class="woms-exec-hero" aria-label="Header & Filter Monitoring Inspeksi Peralatan">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="clipboard-check" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">Monitoring Inspeksi Peralatan</h1>

                        <form method="GET" action="{{ route('admin.inspections.index') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="tab" value="{{ $tab }}">
                            <label for="inspection-search" class="sr-only">Cari nomor dokumen, peralatan, atau inspektor</label>
                            <div class="woms-exec-search-pill">
                                <i data-lucide="search" class="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true"></i>
                                <input
                                    id="inspection-search"
                                    name="search"
                                    type="search"
                                    value="{{ $filters['search'] ?? '' }}"
                                    placeholder="Cari nomor dokumen / peralatan / inspektor..."
                                >
                            </div>

                            <button type="submit" class="woms-exec-pill-submit transition">
                                <i data-lucide="search" class="h-3 w-3"></i>
                                Cari
                            </button>

                            @if (filled($filters['search'] ?? null))
                                <a href="{{ route('admin.inspections.index', ['tab' => $tab]) }}" class="woms-exec-pill-reset transition">
                                    <i data-lucide="rotate-ccw" class="h-3 w-3"></i>
                                    Reset
                                </a>
                            @endif
                        </form>
                    </div>
                </div>

                @if ($tab === 'approval')
                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-3 xl:border-t-0 xl:pt-0">
                        <form method="POST" action="{{ route('admin.inspections.approvals.regenerate-expired-all') }}" class="js-regenerate-expired-approval-form" data-approval-document="Inspeksi Peralatan">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-amber-500 px-3 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-amber-600">
                                <i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i>
                                Regenerate Expired
                            </button>
                        </form>
                        <form method="POST" action="{{ route('admin.inspections.approvals.resend-all') }}" class="js-resend-all-approval-form" data-approval-document="Inspeksi Peralatan">
                            @csrf
                            <button type="submit" class="woms-exec-btn-primary inline-flex items-center gap-1.5 shadow-xs transition">
                                <i data-lucide="send" class="h-3.5 w-3.5"></i>
                                Resend Semua
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </section>

        <x-inspections.sweet-alerts :success="session('success')" :error-messages="$errors->all()" />

        <nav class="woms-exec-tab-track no-scrollbar" aria-label="Status inspeksi">
            @foreach (\App\Support\Inspector\EquipmentInspectionIndexTabs::options() as $key => $label)
                @php
                    $active = $tab === $key;
                @endphp
                <a
                    href="{{ route('admin.inspections.index', array_filter(['tab' => $key, 'search' => $filters['search'] ?? ''])) }}"
                    @if ($active) aria-current="page" @endif
                    class="woms-exec-tab-item transition {{ $active ? 'woms-exec-tab-item-active' : '' }}"
                >
                    <span>{{ $label }}</span>
                    <span class="woms-exec-tab-count">{{ $counts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        <section class="order-list-panel overflow-hidden rounded-[1.35rem] border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1100px] table-fixed bg-white text-left text-[11px] text-slate-700">
                    <colgroup>
                        <col class="w-[4%]">
                        <col class="w-[14%]">
                        <col class="w-[13%]">
                        <col class="w-[10%]">
                        <col class="w-[15%]">
                        <col class="w-[9%]">
                        <col class="w-[25%]">
                        <col class="w-[10%]">
                    </colgroup>
                    <thead class="bg-slate-100 uppercase tracking-wide text-slate-700"><tr><th class="px-4 py-2 font-semibold">No.</th><th class="px-4 py-2 font-semibold">Peralatan / Jenis Form</th><th class="px-4 py-2 font-semibold">Tanggal Pemeriksaan</th><th class="px-4 py-2 font-semibold">Inspektor</th><th class="px-4 py-2 font-semibold">Nomor Dokumen</th><th class="px-4 py-2 font-semibold">Kondisi</th><th class="px-4 py-2 font-semibold">Posisi Approval</th><th class="px-4 py-2 text-center font-semibold">Aksi</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($inspections as $inspection)
                            @php
                                $remarkCount = $inspection->answers->filter(fn ($a) => preg_match('/[^\s\p{Z}]/u', (string) $a->remark))->count();
                                $worst = $inspection->answers->pluck('rating')->filter()->sortDesc()->first();
                                $signedCount = $inspection->status === \App\Models\EquipmentInspection::STATUS_REVISION ? 0 : $inspection->signed_count;
                            @endphp
                            <tr class="transition duration-150 hover:bg-slate-50">
                                <td class="px-4 py-3 align-top">{{ $inspections->firstItem() + $loop->index }}</td>
                                <td class="px-4 py-3 align-top font-bold text-slate-900">{{ $inspection->form_name }}@if ($inspection->unitLink)<p class="mt-1 text-[10px] font-semibold text-blue-700">{{ $inspection->unitLink->unit_code_snapshot }} — {{ $inspection->unitLink->unit_name_snapshot }}</p>@endif</td>
                                <td class="whitespace-nowrap px-4 py-3 align-top">{{ $inspection->inspection_date->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 align-top">{{ $inspection->inspector_name }}</td>
                                <td class="break-words px-4 py-3 align-top">{{ $inspection->document_no ?? 'Belum diterbitkan' }}</td>
                                <td class="px-4 py-3 align-top">{{ ['A' => 'A · Normal', 'B' => 'B · Kurang Normal', 'C' => 'C · Rusak'][$worst] ?? 'Belum diperiksa' }}</td>
                                <td class="px-4 py-3 align-top">
                                    <div class="flex min-w-0 items-center gap-2 rounded-xl border border-blue-100 bg-blue-50 px-2 py-1.5 shadow-sm">
                                        <span class="shrink-0 rounded-full bg-white px-1.5 py-0.5 text-[8px] font-bold text-blue-700 ring-1 ring-blue-100">{{ $signedCount }}/{{ count(\App\Models\EquipmentInspectionSignature::STEPS) }} TTD</span>
                                        <span class="truncate text-[9px] font-semibold text-slate-800" title="{{ $inspection->statusLabel() }}">{{ $inspection->statusLabel() }}</span>
                                        <button type="button" @click="openApproval(@js(route('admin.inspections.approval-progress', $inspection)))" title="Detail progres approval" aria-label="Detail progres approval {{ $inspection->form_name }}" class="ml-auto inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 transition hover:border-blue-200 hover:bg-blue-100 hover:text-blue-700"><i data-lucide="info" class="h-3 w-3" aria-hidden="true"></i></button>
                                    </div>
                                    @if ($inspection->workflow_error || $inspection->archive_error)<p class="mt-1 font-semibold text-red-700">Perlu pemeriksaan Admin</p>@endif
                                </td>
                                <td class="px-4 py-3 align-top"><div class="flex flex-nowrap items-center justify-center gap-1.5">
                                    @if ($remarkCount > 0)
                                        <button type="button" @click="openRemarks(@js(route('admin.inspections.remarks', $inspection)))" title="Lihat {{ $remarkCount }} item dengan Remark" aria-label="Lihat {{ $remarkCount }} item dengan Remark" class="relative inline-flex h-7 w-7 items-center justify-center rounded-lg border border-amber-200 bg-amber-50 text-amber-700 transition hover:bg-amber-100">
                                            <i data-lucide="message-square-text" class="h-3 w-3" aria-hidden="true"></i>
                                            <span data-remark-count="{{ $remarkCount }}" class="absolute -right-1.5 -top-1.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[9px] font-bold leading-none text-white ring-2 ring-white" aria-hidden="true">{{ $remarkCount > 99 ? '99+' : $remarkCount }}</span>
                                        </button>
                                    @endif
                                    <a href="{{ route('admin.inspections.pdf', $inspection) }}" target="_blank" rel="noopener" title="Lihat PDF inspeksi" aria-label="Lihat PDF {{ $inspection->form_name }}" class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50"><i data-lucide="file-text" class="h-3 w-3" aria-hidden="true"></i></a>
                                    <x-inspections.delete-button :inspection="$inspection" route-name="admin.inspections.destroy" />
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-12 text-center text-sm text-slate-500">Tidak ada laporan yang sesuai.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-200 px-5 py-4">{{ $inspections->links() }}</div>
        </section>
        @include('admin.inspections._approval-modal')
        <x-approval.resend-all-confirmation />
        <dialog x-ref="remarksDialog" aria-labelledby="remarks-title" style="position: fixed; inset: 0; margin: auto;" class="w-[calc(100%-2rem)] max-w-3xl overflow-hidden rounded-2xl border border-slate-300 bg-white p-0 shadow-2xl backdrop:bg-black/60">
            <div class="flex max-h-[85vh] flex-col">
                <header class="flex items-start justify-between gap-3 border-b p-5"><div><h2 id="remarks-title" class="text-lg font-bold" x-text="'Remarks ' + (remarks?.number ?? '')"></h2><p class="mt-1 text-sm text-slate-600" x-text="remarks ? remarks.equipment + ' · ' + remarks.date : ''"></p></div><button type="button" @click="$refs.remarksDialog.close()" aria-label="Tutup Remarks" class="rounded-lg border px-3 py-1">✕</button></header>
                <div class="space-y-4 overflow-y-auto p-5">
                    <p x-show="loading" role="status">Memuat Remarks…</p><p x-show="error" x-text="error" role="alert" class="text-red-700"></p>
                    <template x-for="item in (remarks?.items ?? [])" :key="item.position">
                        <article class="rounded-xl border border-slate-300 p-4"><h3 class="font-bold" x-text="item.position + '. ' + item.label"></h3><span class="my-2 inline-block rounded-md px-2 py-1 text-xs font-semibold text-white" :class="item.rating_alert ? 'bg-red-600' : (item.rating === 'A' ? 'bg-emerald-600' : 'bg-slate-600')" x-text="item.rating_label"></span><p class="whitespace-pre-wrap break-words text-sm" x-text="item.remark"></p><div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3"><template x-for="photo in item.photos" :key="photo"><a :href="photo" target="_blank" rel="noopener"><img :src="photo" :alt="'Foto temuan item ' + item.position" loading="lazy" class="h-32 w-full rounded-lg border object-contain"></a></template></div></article>
                    </template>
                    <p x-show="remarks && !remarks.items.length" class="text-sm text-slate-500">Tidak ada Remark.</p>
                </div>
                <footer class="border-t p-4 text-right"><button type="button" @click="$refs.remarksDialog.close()" class="rounded-lg bg-slate-900 px-4 py-2 text-white">Tutup</button></footer>
            </div>
        </dialog>
    </div>
</x-layouts.admin>
