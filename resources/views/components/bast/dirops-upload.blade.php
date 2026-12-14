@props(['lhppId', 'uploadRoute', 'label' => 'Upload Final DIROPS', 'collapsed' => false])

@php
    $errorBag = \App\Http\Requests\UploadBastDiropsSignedDocumentRequest::errorBagFor($lhppId);
    $uploadError = $errors->getBag($errorBag)->first('signed_document');
    $fieldId = 'bast-dirops-file-'.$lhppId;
@endphp

@if ($collapsed)
    <details class="mt-2" @if ($uploadError) open @endif>
        <summary class="w-fit cursor-pointer rounded-lg border border-orange-200 bg-orange-50 px-2 py-1 text-[10px] font-semibold text-orange-800">
            {{ $label }}
        </summary>
@endif

<form
    action="{{ route($uploadRoute, ['lhppId' => $lhppId]) }}"
    method="POST"
    enctype="multipart/form-data"
    class="mt-2 w-full max-w-[220px] space-y-1 rounded-lg border border-orange-200 bg-orange-50 p-2"
    data-bast-dirops-upload
    data-max-bytes="{{ \App\Http\Requests\UploadBastDiropsSignedDocumentRequest::MAX_FILE_KILOBYTES * 1024 }}"
>
    @csrf
    <input
        id="{{ $fieldId }}"
        name="signed_document"
        type="file"
        accept=".pdf,application/pdf"
        aria-label="Pilih file PDF final DIROPS"
        aria-describedby="{{ $fieldId }}-help {{ $fieldId }}-error"
        class="block w-full text-[9px] text-orange-800"
        required
    >
    <div data-upload-picker hidden>
        <label for="{{ $fieldId }}" class="bast-dirops-file-button">
            <i data-lucide="paperclip" class="h-3.5 w-3.5" aria-hidden="true"></i>
            Pilih file PDF
        </label>
        <p class="break-words px-1 py-1 text-[10px] text-slate-700" data-upload-filename>Belum ada file dipilih</p>
    </div>
    <p id="{{ $fieldId }}-help" class="text-[9px] text-slate-600">PDF maksimal 10 MB.</p>
    <p id="{{ $fieldId }}-error" role="alert" class="rounded-md bg-rose-50 px-2 py-1 text-[10px] font-semibold text-rose-700" data-upload-error @if (! $uploadError) hidden @endif>{{ $uploadError }}</p>
    <p role="status" class="text-[9px] text-orange-900" data-upload-status hidden></p>
    <button type="submit" class="inline-flex w-full items-center justify-center gap-1 rounded-md bg-orange-600 px-2 py-1 text-[9px] font-semibold text-white transition hover:bg-orange-700 disabled:opacity-60">
        <i data-lucide="upload" class="h-3 w-3" aria-hidden="true"></i>
        {{ $label }}
    </button>
</form>

@if ($collapsed)
    </details>
@endif
