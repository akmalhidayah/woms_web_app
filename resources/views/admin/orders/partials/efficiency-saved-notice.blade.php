@php
    $efficiencySavedNotice = session('efficiency_saved_notice');
@endphp

@if (is_array($efficiencySavedNotice) && ! empty($efficiencySavedNotice['message']))
    <div
        x-data="{ open: true }"
        x-show="open"
        x-transition.opacity.duration.150ms
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-900 shadow-xs"
        role="status"
    >
        <div class="flex items-center gap-2.5">
            <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-600/15 text-emerald-700">
                <i data-lucide="check-circle-2" class="h-4 w-4"></i>
            </span>
            <span class="font-semibold">{{ $efficiencySavedNotice['message'] }}</span>
        </div>

        <div class="flex items-center gap-3">
            @if (! empty($efficiencySavedNotice['url']))
                <a
                    href="{{ $efficiencySavedNotice['url'] }}"
                    class="inline-flex items-center gap-1 rounded-lg border border-emerald-300 bg-white px-3 py-1.5 text-xs font-bold text-emerald-800 shadow-2xs transition hover:bg-emerald-100/70"
                >
                    <span>Lihat di Halaman Efisiensi &rarr;</span>
                </a>
            @endif
            <button
                type="button"
                @click="open = false"
                class="text-emerald-600 transition hover:text-emerald-900"
                aria-label="Tutup pemberitahuan"
            >
                &times;
            </button>
        </div>
    </div>
@endif
