<style>
    .bast-dirops-file-button {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.375rem;
        min-height: 2.25rem;
        padding: 0.375rem 0.5rem;
        border: 2px solid #c2410c;
        border-radius: 0.5rem;
        background: #fff;
        color: #9a3412;
        font-size: 0.75rem;
        font-weight: 700;
        cursor: pointer;
    }

    .bast-dirops-file-button:hover {
        background: #ffedd5;
    }

    [data-bast-dirops-upload] input:focus-visible + [data-upload-picker] .bast-dirops-file-button {
        outline: 2px solid #9a3412;
        outline-offset: 2px;
    }

    [data-bast-dirops-upload] input:disabled + [data-upload-picker] .bast-dirops-file-button {
        opacity: 0.6;
        cursor: default;
    }
</style>
<script>
    (() => {
        const missingFileMessage = @js(\App\Http\Requests\UploadBastDiropsSignedDocumentRequest::MISSING_FILE_MESSAGE);

        document.querySelectorAll('[data-bast-dirops-upload]').forEach((form) => {
            const input = form.elements.signed_document;
            const picker = form.querySelector('[data-upload-picker]');
            const filename = form.querySelector('[data-upload-filename]');
            const submitButton = form.querySelector('button[type="submit"]');
            const error = form.querySelector('[data-upload-error]');
            const status = form.querySelector('[data-upload-status]');
            let uploading = false;

            picker.hidden = false;
            input.classList.add('sr-only');

            const showError = (message) => {
                error.textContent = message;
                error.hidden = !message;
                input.setAttribute('aria-invalid', String(Boolean(message)));
            };

            const validateFile = (file) => {
                if (!file) {
                    return missingFileMessage;
                }

                if (file.size === 0) {
                    return 'File PDF kosong. Pilih file lain.';
                }

                if (file.size > Number(form.dataset.maxBytes)) {
                    return 'Ukuran PDF final DIROPS maksimal 10 MB.';
                }

                return '';
            };

            input.addEventListener('change', () => {
                const file = input.files[0];
                filename.textContent = file?.name || 'Belum ada file dipilih';
                showError(file ? validateFile(file) : '');
            });
            input.addEventListener('invalid', (event) => {
                event.preventDefault();
                showError(missingFileMessage);
                input.focus();
            });
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (uploading) return;

                const file = input.files[0];
                const validationError = validateFile(file);
                showError(validationError);
                if (validationError) return;

                uploading = true;
                submitButton.disabled = true;
                input.disabled = true;
                status.hidden = false;
                status.textContent = 'Membaca PDF…';

                let requestStarted = false;
                let uploaded = false;

                try {
                    // Read the selected file before sending the request so an unavailable file
                    // cannot be submitted as an empty multipart field.
                    const bytes = await file.arrayBuffer();
                    if (bytes.byteLength !== file.size) {
                        throw new Error('The selected file could not be read completely.');
                    }

                    const payload = new FormData(form);
                    payload.set(input.name, new Blob([bytes], { type: 'application/pdf' }), file.name);
                    status.textContent = 'Mengunggah PDF…';
                    requestStarted = true;

                    const response = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json' },
                        body: payload,
                    });
                    const result = await response.json().catch(() => null);

                    if (response.ok && result?.message) {
                        uploaded = true;
                        status.textContent = result.message;
                        window.location.reload();
                        return;
                    }

                    if (response.status === 413) {
                        showError('Ukuran PDF melebihi batas upload server.');
                    } else if (response.status === 401 || response.status === 419) {
                        showError('Sesi sudah berakhir. Masuk kembali, lalu pilih ulang PDF.');
                    } else if (response.status === 403) {
                        showError('Akun ini tidak memiliki izin mengunggah final DIROPS BAST.');
                    } else if (response.status === 422 && result?.errors?.signed_document?.length) {
                        showError(result.errors.signed_document[0]);
                    } else {
                        showError('Status upload belum bisa dikonfirmasi. Periksa status DIROPS sebelum mencoba lagi.');
                    }
                } catch {
                    showError(requestStarted
                        ? 'Koneksi terputus saat upload. Periksa status DIROPS sebelum mencoba lagi.'
                        : 'PDF tidak bisa dibaca. Unduh atau simpan file di perangkat, lalu pilih kembali.');
                } finally {
                    if (!uploaded) {
                        uploading = false;
                        submitButton.disabled = false;
                        input.disabled = false;
                        status.hidden = true;
                    }
                }
            });
        });
    })();
</script>
