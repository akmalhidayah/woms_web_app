<x-layouts.admin title="Kuota Anggaran & OA">
    @php
        $currency = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    @endphp

    @if (session('success'))
        <div id="outline-agreement-success" data-message="{{ session('success') }}" class="hidden"></div>
    @endif

    <div class="other-menu-compact woms-exec-page space-y-3.5" x-data="{ createOpen: {{ ($errors->any() && old('_method') !== 'PUT' && ! old('_monthly_oa_id')) ? 'true' : 'false' }} }">
        <section class="woms-exec-hero" aria-label="Header & Filter Kuota Anggaran & OA">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="file-text" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">Kuota Anggaran &amp; OA</h1>

                        <form method="GET" action="{{ route('admin.outline-agreements.index') }}" class="flex flex-wrap items-center gap-2">
                            <label class="woms-exec-search-pill">
                                <i data-lucide="search" class="h-3.5 w-3.5 shrink-0 text-slate-400"></i>
                                <input
                                    type="text"
                                    name="search"
                                    value="{{ $search }}"
                                    placeholder="Cari nomor OA, unit kerja, atau nama kontrak..."
                                >
                            </label>

                            <label class="woms-exec-pill">
                                <span class="uppercase text-slate-500">Status:</span>
                                <select name="status" onchange="this.form.submit()">
                                    <option value="">Semua status</option>
                                    @foreach ($statusOptions as $statusKey => $statusLabel)
                                        <option value="{{ $statusKey }}" @selected($status === $statusKey)>{{ $statusLabel }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <button type="submit" class="woms-exec-pill-submit transition">
                                <i data-lucide="filter" class="h-3 w-3"></i>
                                Filter
                            </button>

                            @if ($search !== '' || $status !== '')
                                <a href="{{ route('admin.outline-agreements.index') }}" class="woms-exec-pill-reset transition">
                                    <i data-lucide="rotate-ccw" class="h-3 w-3"></i>
                                    Reset
                                </a>
                            @endif
                        </form>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-3 xl:border-t-0 xl:pt-0">
                    <button type="button" @click="createOpen = true" class="woms-exec-btn-primary inline-flex items-center gap-1.5 shadow-xs transition">
                        <i data-lucide="plus-circle" class="h-3.5 w-3.5"></i>
                        Buat OA Baru
                    </button>
                </div>
            </div>
        </section>

        <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-[1.5rem] border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-slate-400">OA Aktif</p>
                <div class="mt-2 text-2xl font-bold text-slate-900">{{ $summary['active_count'] }}</div>
                <p class="mt-2 text-sm text-slate-500">Master OA yang sedang berjalan saat ini.</p>
            </article>

            <article class="rounded-[1.5rem] border border-amber-200 bg-amber-50/70 p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-amber-500">Mendekati Habis</p>
                <div class="mt-2 text-2xl font-bold text-amber-700">{{ $summary['expiring_count'] }}</div>
                <p class="mt-2 text-sm text-amber-700/80">OA aktif dengan masa berlaku kurang dari 60 hari.</p>
            </article>

            <article class="rounded-[1.5rem] border border-rose-200 bg-rose-50/70 p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-rose-500">Expired</p>
                <div class="mt-2 text-2xl font-bold text-rose-700">{{ $summary['expired_count'] }}</div>
                <p class="mt-2 text-sm text-rose-700/80">Tetap tersimpan aman untuk histori kontrak lama.</p>
            </article>

            <article class="rounded-[1.5rem] border border-sky-200 bg-sky-50/70 p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-sky-500">Nilai Aktif</p>
                <div class="mt-2 text-xl font-bold text-sky-800">{{ $currency($summary['active_total']) }}</div>
                <p class="mt-2 text-sm text-sky-700/80">Akumulasi nilai aktif seluruh OA master saat ini.</p>
            </article>
        </section>

        <section class="space-y-5">
            @forelse ($agreements as $agreement)
                <details class="group rounded-[1.5rem] border border-slate-200 bg-white shadow-sm" @if($loop->first) open @endif>
                    <summary class="cursor-pointer list-none px-5 py-5">
                        <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                            <div class="space-y-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-flex rounded-full bg-emerald-100 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-emerald-700">
                                        {{ $agreement->nomor_oa }}
                                    </span>
                                    <span class="inline-flex rounded-full px-3 py-1 text-[11px] font-semibold ring-1 {{ $agreement->statusBadgeClasses() }}">
                                        {{ \App\Models\OutlineAgreement::statusOptions()[$agreement->status] ?? ucfirst($agreement->status) }}
                                    </span>
                                    @if ($agreement->isExpiringSoon())
                                        <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-[11px] font-semibold text-amber-700 ring-1 ring-amber-200">
                                            Segera berakhir
                                        </span>
                                    @endif
                                </div>

                                <div>
                                    <h2 class="text-2xl font-bold tracking-tight text-slate-900">{{ $agreement->nama_kontrak }}</h2>
                                    <p class="mt-1 text-sm text-slate-500">
                                        {{ $agreement->jenis_kontrak }} · {{ $agreement->unitWork->name ?? '-' }}
                                        @if ($agreement->unitWork?->department)
                                            · {{ $agreement->unitWork->department->name }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2 xl:min-w-[25rem] xl:max-w-[27rem]">
                                <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3">
                                    <div class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">Nilai Aktif</div>
                                    <div class="mt-2 text-lg font-bold text-slate-900">{{ $currency($agreement->current_total_nilai) }}</div>
                                </div>
                                <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3">
                                    <div class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">Periode Aktif</div>
                                    <div class="mt-2 text-sm font-semibold text-slate-900">{{ $agreement->periodeAktifLabel() }}</div>
                                </div>
                            </div>
                        </div>
                    </summary>

                    <div class="border-t border-slate-200 px-5 py-5">
                        <div class="grid gap-5 xl:grid-cols-[1.05fr_0.95fr]">
                            <div class="space-y-5">
                                <div class="rounded-[1.25rem] border border-slate-200 bg-slate-50/70 p-4">
                                    <div class="flex items-center justify-between gap-3">
                                        <div>
                                            <h3 class="text-sm font-semibold text-slate-800">Ringkasan Master OA</h3>
                                            <p class="mt-1 text-xs text-slate-500">Snapshot aktif dipakai untuk dashboard dan proses kontrak berjalan.</p>
                                        </div>

                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700"
                                                data-edit-trigger
                                                data-id="{{ $agreement->id }}"
                                                data-nomor="{{ $agreement->nomor_oa }}"
                                                data-unit-work-id="{{ $agreement->unit_work_id }}"
                                                data-jenis="{{ $agreement->jenis_kontrak }}"
                                                data-nama="{{ $agreement->nama_kontrak }}"
                                                data-total="{{ (float) $agreement->current_total_nilai }}"
                                                data-period-start="{{ optional($agreement->current_period_start)->format('Y-m-d') }}"
                                                data-period-end="{{ optional($agreement->current_period_end)->format('Y-m-d') }}"
                                                data-initial-value="{{ (float) $agreement->nilai_kontrak_awal }}"
                                                data-targets='@json($agreement->yearlyTargets->map(fn ($target) => ["year" => $target->tahun, "value" => (float) $target->nilai_target])->values())'
                                            >
                                                <i data-lucide="pencil" class="h-4 w-4"></i>
                                                Edit OA
                                            </button>

                                            @php
                                                $monthlyRealizationsJson = $agreement->monthlyRealizations
                                                    ->map(fn ($realization) => [
                                                        'id' => $realization->id,
                                                        'year' => $realization->year,
                                                        'month' => $realization->month,
                                                        'kategori_biaya' => $realization->kategori_biaya,
                                                        'category_label' => $realization->categoryLabel(),
                                                        'amount' => $realization->amount,
                                                        'estimator_completed_orders' => $realization->estimator_completed_orders,
                                                        'unit_kerja' => $realization->unit_kerja,
                                                        'seksi' => $realization->seksi,
                                                        'destroy_url' => route('admin.outline-agreements.monthly-realizations.destroy', [$agreement, $realization]),
                                                    ])
                                                    ->values()
                                                    ->toJson();
                                            @endphp

                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-2 rounded-xl bg-sky-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-sky-700"
                                                data-monthly-realization-trigger
                                                data-id="{{ $agreement->id }}"
                                                data-number="{{ $agreement->nomor_oa }}"
                                                data-name="{{ $agreement->nama_kontrak }}"
                                                data-period-start="{{ optional($agreement->current_period_start)->format('Y-m-d') }}"
                                                data-period-end="{{ optional($agreement->current_period_end)->format('Y-m-d') }}"
                                                data-store-url="{{ route('admin.outline-agreements.monthly-realizations.store', $agreement) }}"
                                                data-realizations="{{ $monthlyRealizationsJson }}"
                                            >
                                                <i data-lucide="calendar-range" class="h-4 w-4"></i>
                                                Realisasi Bulanan
                                            </button>

                                            <form
                                                method="POST"
                                                action="{{ route('admin.outline-agreements.status.toggle', $agreement) }}"
                                                data-toggle-oa-status-form
                                                data-oa-number="{{ $agreement->nomor_oa }}"
                                                data-next-action="{{ $agreement->status === \App\Models\OutlineAgreement::STATUS_CLOSED ? 'activate' : 'deactivate' }}"
                                            >
                                                @csrf
                                                @method('PATCH')
                                                @if ($agreement->status === \App\Models\OutlineAgreement::STATUS_CLOSED)
                                                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-700">
                                                        <i data-lucide="power" class="h-4 w-4"></i>
                                                        Aktifkan
                                                    </button>
                                                @else
                                                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-3 py-2 text-xs font-semibold text-white transition hover:bg-amber-600">
                                                        <i data-lucide="power-off" class="h-4 w-4"></i>
                                                        Nonaktifkan
                                                    </button>
                                                @endif
                                            </form>

                                            <form method="POST" action="{{ route('admin.outline-agreements.destroy', $agreement) }}" data-delete-oa-form data-oa-number="{{ $agreement->nomor_oa }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-rose-700">
                                                    <i data-lucide="trash-2" class="h-4 w-4"></i>
                                                    Hapus OA
                                                </button>
                                            </form>
                                        </div>
                                    </div>

                                    <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                                        <div class="rounded-xl border border-white bg-white px-4 py-3">
                                            <dt class="text-xs font-semibold uppercase tracking-[0.15em] text-slate-400">Nilai Awal</dt>
                                            <dd class="mt-2 text-base font-bold text-slate-900">{{ $currency($agreement->nilai_kontrak_awal) }}</dd>
                                        </div>
                                        <div class="rounded-xl border border-white bg-white px-4 py-3">
                                            <dt class="text-xs font-semibold uppercase tracking-[0.15em] text-slate-400">Tambahan Nilai</dt>
                                            <dd class="mt-2 text-base font-bold text-slate-900">{{ $currency($agreement->totalTambahanValue()) }}</dd>
                                        </div>
                                        <div class="rounded-xl border border-white bg-white px-4 py-3">
                                            <dt class="text-xs font-semibold uppercase tracking-[0.15em] text-slate-400">Periode Awal</dt>
                                            <dd class="mt-2 text-sm font-semibold text-slate-900">
                                                {{ optional($agreement->periode_awal_start)->format('d M Y') }} - {{ optional($agreement->periode_awal_end)->format('d M Y') }}
                                            </dd>
                                        </div>
                                        <div class="rounded-xl border border-white bg-white px-4 py-3">
                                            <dt class="text-xs font-semibold uppercase tracking-[0.15em] text-slate-400">Jumlah Histori</dt>
                                            <dd class="mt-2 text-base font-bold text-slate-900">{{ $agreement->histories->count() }}</dd>
                                        </div>
                                    </dl>
                                </div>

                                <div class="rounded-[1.25rem] border border-slate-200 bg-white p-4">
                                    <div class="flex items-center justify-between gap-3">
                                        <div>
                                            <h3 class="text-sm font-semibold text-slate-800">Target Biaya Pemeliharaan</h3>
                                            <p class="mt-1 text-xs text-slate-500">Target tahunan terpisah dari kuota kontrak aktif.</p>
                                        </div>
                                        <span class="text-xs font-semibold text-slate-400">{{ $agreement->yearlyTargets->count() }} target</span>
                                    </div>

                                    <div class="mt-4 space-y-2">
                                        @forelse ($agreement->yearlyTargets as $target)
                                            <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                                                <span class="text-sm font-medium text-slate-700">{{ $target->tahun }}</span>
                                                <span class="text-sm font-semibold text-slate-900">{{ $currency($target->nilai_target) }}</span>
                                            </div>
                                        @empty
                                            <div class="rounded-xl border border-dashed border-slate-300 px-4 py-4 text-sm text-slate-500">
                                                Belum ada target biaya tahunan untuk OA ini.
                                            </div>
                                        @endforelse
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-[1.25rem] border border-slate-200 bg-white p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <h3 class="text-sm font-semibold text-slate-800">Histori OA / Adendum</h3>
                                        <p class="mt-1 text-xs text-slate-500">Semua perubahan tersimpan append-only agar histori kontrak tetap aman.</p>
                                    </div>
                                    <span class="text-xs font-semibold text-slate-400">Rev. {{ $agreement->histories->max('revision_no') }}</span>
                                </div>

                                <div class="mt-4 space-y-3">
                                    @foreach ($agreement->histories as $history)
                                        <article class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                                            <div class="flex items-start justify-between gap-4">
                                                <div>
                                                    <div class="flex items-center gap-2">
                                                        <span class="inline-flex rounded-full bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600 ring-1 ring-slate-200">
                                                            {{ $history->typeLabel() }}
                                                        </span>
                                                        <span class="text-[11px] font-semibold text-slate-400">REV {{ $history->revision_no }}</span>
                                                    </div>
                                                    <p class="mt-2 text-sm font-semibold text-slate-900">{{ $currency($history->snapshot_total_nilai) }}</p>
                                                    <p class="mt-1 text-xs text-slate-500">
                                                        {{ optional($history->snapshot_period_start)->format('d M Y') }} - {{ optional($history->snapshot_period_end)->format('d M Y') }}
                                                    </p>
                                                </div>
                                                <div class="text-right text-xs text-slate-400">
                                                    <div>{{ optional($history->created_at)->format('d M Y') }}</div>
                                                    <div class="mt-1">{{ $history->creator->name ?? '-' }}</div>
                                                </div>
                                            </div>

                                            @if ($history->nilai_tambahan > 0)
                                                <div class="mt-3 inline-flex rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-700">
                                                    Tambahan: {{ $currency($history->nilai_tambahan) }}
                                                </div>
                                            @endif

                                            @if ($history->keterangan)
                                                <p class="mt-3 text-sm leading-6 text-slate-600">{{ $history->keterangan }}</p>
                                            @endif
                                        </article>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </details>
            @empty
                <div class="rounded-[1.5rem] border border-dashed border-slate-300 bg-white px-6 py-14 text-center shadow-sm">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-500">
                        <i data-lucide="file-stack" class="h-6 w-6"></i>
                    </div>
                    <h3 class="mt-5 text-xl font-semibold text-slate-900">Belum ada Outline Agreement</h3>
                    <p class="mx-auto mt-2 max-w-xl text-sm text-slate-500">
                        Mulai dengan membuat OA baru, lalu semua extend, tambahan nilai, dan revisi akan tersimpan sebagai histori adendum.
                    </p>
                    <button type="button" @click="createOpen = true" class="mt-6 inline-flex items-center gap-2 rounded-2xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700">
                        <i data-lucide="plus-circle" class="h-4 w-4"></i>
                        Buat OA Baru
                    </button>
                </div>
            @endforelse

            @if ($agreements->hasPages())
                <div class="pt-2">
                    {{ $agreements->links() }}
                </div>
            @endif
        </section>

        @include('admin.outline-agreements.partials.create-modal')
        @include('admin.outline-agreements.partials.edit-modal')
        @include('admin.outline-agreements.partials.monthly-realization-modal')
    </div>

    @include('admin.outline-agreements.partials.scripts')
</x-layouts.admin>
