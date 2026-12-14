<script>
    (() => {
        document.querySelectorAll('[data-bast-dirops-upload]').forEach((form) => {
            const input = form.elements.signed_document;
            const submitButton = form.querySelector('button[type="submit"]');
            const error = form.querySelector('[data-upload-error]');
            const status = form.querySelector('[data-upload-status]');
            let uploading = false;

            const showError = (message) => {
                error.textContent = message;
                error.hidden = !message;
            };

            const validateFile = (file) => {
                if (!file || file.size === 0) {
                    return 'Pilih file PDF yang sudah ditandatangani DIROPS.';
                }

                if (file.size > Number(form.dataset.maxBytes)) {
                    return 'Ukuran PDF final DIROPS maksimal 10 MB.';
                }

                return '';
            };

            input.addEventListener('change', () => showError(validateFile(input.files[0])));
            input.addEventListener('invalid', () => showError(validateFile(input.files[0])));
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
