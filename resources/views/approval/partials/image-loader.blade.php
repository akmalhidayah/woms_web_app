@once
    <script>
        // Keep slow transfers alive while data is arriving. Each preview owns its cancellation signal.
        window.loadApprovalImage = (url, { signal, etag, onProgress } = {}) => new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            let idleTimer;
            const abort = () => request.abort();
            const armTimer = () => {
                clearTimeout(idleTimer);
                idleTimer = setTimeout(abort, 30_000);
            };
            const fail = () => reject(Object.assign(new Error('Gambar gagal dimuat.'), { status: request.status }));

            if (signal?.aborted) {
                fail();
                return;
            }
            request.open('GET', url);
            request.withCredentials = true;
            request.responseType = 'blob';
            if (etag) request.setRequestHeader('If-Match', etag);
            request.onprogress = event => {
                armTimer();
                onProgress?.(event.loaded, event.lengthComputable ? event.total : 0);
            };
            request.onerror = request.onabort = fail;
            request.onload = () => {
                if (request.status < 200 || request.status >= 300) {
                    fail();
                    return;
                }
                resolve(request.response);
            };
            request.onloadend = () => {
                clearTimeout(idleTimer);
                signal?.removeEventListener('abort', abort);
            };
            signal?.addEventListener('abort', abort, { once: true });
            armTimer();
            request.send();
        });
    </script>
@endonce
