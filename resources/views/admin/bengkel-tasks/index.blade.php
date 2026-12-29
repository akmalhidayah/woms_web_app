<x-layouts.admin title="Display Pekerjaan Bengkel">
    @php
        $indexQuery = request()->only(['q', 'regu', 'per_page', 'page']);
        $picInitials = function (?string $name): string {
            $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
            $parts = array_values(array_filter($parts));
            $parts = array_slice($parts, 0, 2);
            $initials = '';

            foreach ($parts as $part) {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1));
            }

            return $initials !== '' ? $initials : '?';
        };

        $reguBadge = function (?string $catatan): array {
            $value = trim((string) ($catatan ?? ''));

            if ($value === '' || $value === 'Regu Fabrikasi') {
                return ['label' => 'Regu Fabrikasi', 'class' => 'bg-blue-50 text-blue-700 ring-1 ring-blue-200'];
            }

            if ($value === 'Regu Bengkel (Refurbish)') {
                return ['label' => 'Regu Bengkel (Refurbish)', 'class' => 'bg-amber-50 text-amber-700 ring-1 ring-amber-200'];
            }

            return ['label' => $value, 'class' => 'bg-slate-50 text-slate-700 ring-1 ring-slate-200'];
        };

        $avatarObjectPosition = function ($profile): string {
            $x = max(0, min(100, (int) (is_array($profile) ? ($profile['avatar_position_x'] ?? 50) : 50)));
            $y = max(0, min(100, (int) (is_array($profile) ? ($profile['avatar_position_y'] ?? 50) : 50)));

            return "{$x}% {$y}%";
        };
    @endphp

    @if (session('status'))
        <div id="bengkel-task-status-alert" data-message="{{ session('status') }}" class="hidden"></div>
    @endif

    @if ($errors->any())
        <div id="bengkel-task-error-alert" data-message="{{ implode(' | ', $errors->all()) }}" class="hidden"></div>
    @endif

    <div x-data="{ runningTextModal: {{ ($errors->has('ticker_text') || $errors->has('ticker_speed_seconds')) ? 'true' : 'false' }} }" class="order-list-compact bengkel-compact woms-exec-page space-y-3.5">
        <section class="woms-exec-hero" aria-label="Header & Filter Display Pekerjaan Bengkel">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="monitor" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">Display Pekerjaan Bengkel</h1>

                        <form method="GET" action="{{ route('admin.bengkel-tasks.index') }}" class="flex flex-wrap items-center gap-2">
                            <label class="woms-exec-search-pill">
                                <i data-lucide="search" class="h-3.5 w-3.5 shrink-0 text-slate-400"></i>
                                <input
                                    type="text"
                                    name="q"
                                    value="{{ $q }}"
                                    placeholder="Nama pekerjaan, nomor order, unit, seksi..."
                                >
                            </label>

                            <label class="woms-exec-pill">
                                <span class="uppercase text-slate-500">Regu:</span>
                                <select name="regu" onchange="this.form.submit()">
                                    <option value="" @selected($regu === '')>Semua Regu</option>
                                    <option value="fabrikasi" @selected($regu === 'fabrikasi')>Regu Fabrikasi</option>
                                    <option value="refurbish" @selected($regu === 'refurbish')>Regu Bengkel (Refurbish)</option>
                                </select>
                            </label>

                            <label class="woms-exec-pill">
                                <span class="uppercase text-slate-500">Baris:</span>
                                <select name="per_page" onchange="this.form.submit()">
                                    @foreach ([10, 25, 50] as $option)
                                        <option value="{{ $option }}" @selected((int) $perPage === $option)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <button type="submit" class="woms-exec-pill-submit transition">
                                <i data-lucide="filter" class="h-3 w-3"></i>
                                Terapkan
                            </button>

                            @if ($q !== '' || $regu !== '' || (int) $perPage !== 10)
                                <a href="{{ route('admin.bengkel-tasks.index') }}" class="woms-exec-pill-reset transition">
                                    <i data-lucide="rotate-ccw" class="h-3 w-3"></i>
                                    Reset
                                </a>
                            @endif
                        </form>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-3 xl:border-t-0 xl:pt-0">
                    <a href="{{ route('display.bengkel') }}" target="_blank" rel="noopener" class="woms-exec-btn-light inline-flex items-center justify-center gap-1.5 shadow-xs transition">
                        <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
                        Buka Display
                    </a>
                    <button type="button" @click="runningTextModal = true" class="woms-exec-btn-light inline-flex items-center justify-center gap-1.5 shadow-xs transition">
                        <i data-lucide="settings-2" class="h-3.5 w-3.5"></i>
                        Running Text
                    </button>
                    <a href="{{ route('admin.bengkel-pics.index') }}" class="woms-exec-btn-light inline-flex items-center justify-center gap-1.5 shadow-xs transition">
                        <i data-lucide="user-round-cog" class="h-3.5 w-3.5"></i>
                        Master PIC
                    </a>
                    <a href="{{ route('admin.bengkel-tasks.create') }}" class="woms-exec-btn-primary inline-flex items-center justify-center gap-1.5 shadow-xs transition">
                        <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                        Tambah Pekerjaan
                    </a>
                </div>
            </div>
        </section>

        @include('admin.bengkel-tasks.partials.tasks-table', [
            'tasks' => $tasks,
            'indexQuery' => $indexQuery,
            'picInitials' => $picInitials,
            'reguBadge' => $reguBadge,
            'avatarObjectPosition' => $avatarObjectPosition,
        ])

        <div x-cloak x-show="runningTextModal" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 px-4 py-6" @keydown.escape.window="runningTextModal = false">
            <div x-show="runningTextModal" x-transition @click.outside="runningTextModal = false" class="w-full max-w-xl overflow-hidden rounded-xl bg-white shadow-xl">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Pengaturan Running Text</h2>
                        <p class="mt-1 text-xs leading-5 text-slate-500">Ubah teks dan kecepatan gerak untuk layar display bengkel.</p>
                    </div>
                    <button type="button" @click="runningTextModal = false" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-50">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.bengkel-tasks.display-settings.update', $indexQuery) }}" class="space-y-4 px-5 py-4">
                    @csrf
                    @method('PATCH')

                    <div class="rounded-lg bg-slate-50 px-3 py-2 text-[11px] leading-5 text-slate-500">
                        Semakin kecil nilai detik, running text akan bergerak lebih cepat.
                    </div>

                    <div>
                        <label for="ticker_text" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Isi Running Text</label>
                        <textarea id="ticker_text" name="ticker_text" rows="4" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none" placeholder="Contoh: Bengkel siap support pekerjaan prioritas minggu ini.">{{ old('ticker_text', $displaySetting->ticker_text ?? '') }}</textarea>
                        <div class="mt-1 text-[11px] leading-5 text-slate-500">Kosongkan jika ingin kembali memakai teks default otomatis.</div>
                        @error('ticker_text')
                            <div class="mt-1 text-[11px] font-medium text-rose-600">{{ $message }}</div>
                        @enderror
                    </div>

                    <div>
                        <label for="ticker_speed_seconds" class="mb-1.5 block text-[11px] font-semibold text-slate-700">Kecepatan</label>
                        <div class="relative max-w-[180px]">
                            <input id="ticker_speed_seconds" type="number" name="ticker_speed_seconds" min="5" max="60" value="{{ old('ticker_speed_seconds', $displaySetting->ticker_speed_seconds ?? 18) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 pr-14 text-sm text-slate-700 focus:border-blue-500 focus:outline-none" required>
                            <span class="pointer-events-none absolute inset-y-0 right-3 inline-flex items-center text-xs font-semibold text-slate-400">detik</span>
                        </div>
                        @error('ticker_speed_seconds')
                            <div class="mt-1 text-[11px] font-medium text-rose-600">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                        <button type="button" @click="runningTextModal = false" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                            Batal
                        </button>
                        <button type="submit" class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-blue-900 px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800">
                            <i data-lucide="save" class="h-3.5 w-3.5"></i>
                            Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const statusAlert = document.getElementById('bengkel-task-status-alert');
            const errorAlert = document.getElementById('bengkel-task-error-alert');

            if (errorAlert?.dataset.message && window.Swal) {
                window.Swal.fire({
                    icon: 'error',
                    title: 'Perubahan belum dapat disimpan',
                    text: errorAlert.dataset.message,
                    confirmButtonText: 'Mengerti',
                    confirmButtonColor: '#1e3a8a',
                });
            }

            if (statusAlert?.dataset.message && window.Swal) {
                window.Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: statusAlert.dataset.message,
                    timer: 1800,
                    showConfirmButton: false,
                });
            }

            document.querySelectorAll('.archive-bengkel-task-form').forEach((form) => {
                form.addEventListener('submit', (event) => {
                    event.preventDefault();

                    window.Swal?.fire({
                        icon: 'question',
                        title: 'Arsipkan pekerjaan?',
                        text: 'Data tetap tersimpan dan tidak tampil lagi di display monitor.',
                        showCancelButton: true,
                        confirmButtonText: 'Arsipkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#1d4ed8',
                    }).then((result) => {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                });
            });

            document.querySelectorAll('.complete-bengkel-task-form').forEach((form) => {
                form.addEventListener('submit', (event) => {
                    event.preventDefault();

                    window.Swal?.fire({
                        icon: 'question',
                        title: 'Tandai selesai?',
                        text: 'Card pekerjaan ini akan tampil hijau di display.',
                        showCancelButton: true,
                        confirmButtonText: 'Selesai',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#059669',
                    }).then((result) => {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                });
            });

            document.querySelectorAll('.start-bengkel-task-form').forEach((form) => {
                form.addEventListener('submit', (event) => {
                    if (! window.Swal) {
                        return;
                    }

                    event.preventDefault();

                    window.Swal.fire({
                        icon: 'question',
                        title: 'Start pekerjaan?',
                        text: 'Waktu mulai akan dicatat dan progress berubah menjadi Sementara Proses.',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, mulai',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#2563eb',
                    }).then((result) => {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                });
            });

            document.querySelectorAll('.quick-progress-form').forEach((form) => {
                form.addEventListener('submit', (event) => {
                    if (! window.Swal) {
                        return;
                    }

                    event.preventDefault();
                    const label = form.dataset.progressLabel || 'Ubah Progress';

                    window.Swal.fire({
                        icon: 'question',
                        title: `${label}?`,
                        text: 'Progress akan diperbarui setelah lolos validasi sistem.',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, lanjutkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#1e3a8a',
                    }).then((result) => {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                });
            });

            const selectAll = document.getElementById('select-all-bengkel-tasks');
            const allCheckboxes = () => Array.from(document.querySelectorAll('.bengkel-task-checkbox'));
            const visibleCheckboxes = () => allCheckboxes().filter((checkbox) => checkbox.offsetParent !== null);
            const bulkArchiveForm = document.getElementById('bulk-archive-bengkel-tasks-form');
            const syncSelectAllState = () => {
                if (! selectAll) {
                    return;
                }

                const checkboxes = visibleCheckboxes();
                selectAll.checked = checkboxes.length > 0 && checkboxes.every((item) => item.checked);
                selectAll.indeterminate = checkboxes.some((item) => item.checked) && ! selectAll.checked;
            };

            selectAll?.addEventListener('change', () => {
                visibleCheckboxes().forEach((checkbox) => {
                    checkbox.checked = selectAll.checked;
                });
            });

            allCheckboxes().forEach((checkbox) => {
                checkbox.addEventListener('change', syncSelectAllState);
            });

            bulkArchiveForm?.addEventListener('submit', (event) => {
                const checkedCount = visibleCheckboxes().filter((checkbox) => checkbox.checked).length;

                if (checkedCount === 0) {
                    event.preventDefault();
                    window.Swal?.fire({
                        icon: 'info',
                        title: 'Belum ada data dipilih',
                        text: 'Centang pekerjaan yang ingin diarsipkan terlebih dahulu.',
                        confirmButtonText: 'OK',
                    });
                    return;
                }

                event.preventDefault();

                window.Swal?.fire({
                    icon: 'question',
                    title: 'Arsipkan pekerjaan terpilih?',
                    text: `${checkedCount} pekerjaan bengkel tidak akan tampil lagi di display monitor.`,
                    showCancelButton: true,
                    confirmButtonText: 'Arsipkan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#1d4ed8',
                }).then((result) => {
                    if (result.isConfirmed) {
                        bulkArchiveForm.submit();
                    }
                });
            });
        });
    </script>
</x-layouts.admin>
