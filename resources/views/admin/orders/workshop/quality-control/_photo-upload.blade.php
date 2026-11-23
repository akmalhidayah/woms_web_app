@php
    $existingFiles = collect($files ?? []);
    $isLocked = $isLocked ?? false;
    $allowPdf = $allowPdf ?? false;
@endphp

<div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
    <label class="block text-[12px] font-semibold text-slate-700">{{ $label }}</label>
    @if (! $isLocked)
        <input type="file" name="{{ $name }}[]" multiple accept="image/jpeg,image/png,image/webp{{ $allowPdf ? ',application/pdf' : '' }}" data-qc-photo-input data-preview-target="preview-{{ $name }}" class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-blue-700">
        <div class="mt-1 text-[11px] text-slate-500">
            Format jpg, jpeg, png, webp{{ $allowPdf ? ', atau pdf' : '' }}. Maksimal 5MB per file.
        </div>
    @else
        <div class="mt-2 text-[11px] font-medium text-slate-500">Lampiran terkunci setelah submit.</div>
    @endif
    @error($name.'.*')
        <div class="mt-1 text-[11px] font-medium text-rose-600">{{ $message }}</div>
    @enderror

    <div id="preview-{{ $name }}" class="mt-3 hidden grid gap-3 sm:grid-cols-2 lg:grid-cols-3"></div>

    @if ($existingFiles->isNotEmpty())
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($existingFiles as $file)
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    @if ($file->isPdf())
                        <a href="{{ route('admin.quality-control.files.preview', [$report, $file]) }}" target="_blank" rel="noopener" class="flex h-32 w-full flex-col items-center justify-center gap-2 bg-rose-50 text-rose-700 transition hover:bg-rose-100">
                            <i data-lucide="file-text" class="h-8 w-8"></i>
                            <span class="text-[11px] font-bold">Buka PDF</span>
                        </a>
                    @else
                        <a href="{{ route('admin.quality-control.files.preview', [$report, $file]) }}" target="_blank" rel="noopener">
                            <img src="{{ route('admin.quality-control.files.preview', [$report, $file]) }}" alt="" class="h-32 w-full object-cover">
                        </a>
                    @endif
                    <div class="flex items-center justify-between gap-2 px-3 py-2">
                        <div class="min-w-0 truncate text-[11px] font-medium text-slate-600">{{ $file->original_name ?: basename($file->file_path) }}</div>
                        @if (! $isLocked)
                            <button type="submit" form="delete-qc-file-{{ $file->id }}" class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-rose-50 text-rose-600 transition hover:bg-rose-100" title="Hapus lampiran">
                                <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                            </button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
