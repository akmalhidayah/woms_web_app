@php
    $viewerTitle = $title ?? 'Preview Dokumen';
    $viewerUrl = $url ?? null;
    $pdfJsBaseUrl = url('assets/vendor/pdfjs/3.11.174');
@endphp

<div
    id="approvalPdfPreview"
    class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-50"
    data-initial-title="{{ $viewerTitle }}"
    data-initial-pdf="{{ ($initialPdf ?? true) ? '1' : '0' }}"
    data-initial-url="{{ $viewerUrl }}"
    data-pdf-js-base-url="{{ $pdfJsBaseUrl }}"
>
    <div
        id="approvalPdfToolbar"
        class="flex items-center justify-end gap-1.5 overflow-x-auto whitespace-nowrap border-b border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 sm:px-4"
    >
        <button
            type="button"
            id="approvalPdfPrevPage"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white transition hover:border-red-200 hover:text-red-800 disabled:cursor-not-allowed disabled:opacity-50"
            aria-label="Halaman sebelumnya"
            title="Halaman sebelumnya"
        >
            <i data-lucide="chevron-left" class="h-4 w-4"></i>
        </button>
        <span id="approvalPdfPageIndicator" class="inline-flex h-8 min-w-[3.75rem] shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 px-2 text-slate-600">
            0 / 0
        </span>
        <button
            type="button"
            id="approvalPdfNextPage"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white transition hover:border-red-200 hover:text-red-800 disabled:cursor-not-allowed disabled:opacity-50"
            aria-label="Halaman berikutnya"
            title="Halaman berikutnya"
        >
            <i data-lucide="chevron-right" class="h-4 w-4"></i>
        </button>
        <button
            type="button"
            id="approvalPdfZoomOut"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white transition hover:border-red-200 hover:text-red-800 disabled:cursor-not-allowed disabled:opacity-50"
            aria-label="Perkecil"
            title="Perkecil"
        >
            <i data-lucide="minus" class="h-4 w-4"></i>
        </button>
        <span id="approvalPdfZoomLabel" class="inline-flex h-8 min-w-[3.25rem] shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 px-2 text-slate-600">100%</span>
        <button
            type="button"
            id="approvalPdfZoomIn"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white transition hover:border-red-200 hover:text-red-800 disabled:cursor-not-allowed disabled:opacity-50"
            aria-label="Perbesar"
            title="Perbesar"
        >
            <i data-lucide="plus" class="h-4 w-4"></i>
        </button>
        <button
            type="button"
            id="approvalPdfFitWidth"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white transition hover:border-red-200 hover:text-red-800 disabled:cursor-not-allowed disabled:opacity-50"
            aria-label="Fit width"
            title="Fit width"
        >
            <i data-lucide="maximize" class="h-4 w-4"></i>
        </button>
        <a
            id="activePreviewOpen"
            href="{{ $viewerUrl ?: '#' }}"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-700 transition hover:border-red-200 hover:bg-white hover:text-red-800"
            aria-label="Buka dokumen"
            title="Buka dokumen"
        >
            <i data-lucide="external-link" class="h-4 w-4"></i>
        </a>
        <a
            id="activePreviewDownload"
            href="{{ $viewerUrl ?: '#' }}"
            download
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-700 transition hover:border-red-200 hover:bg-white hover:text-red-800"
            aria-label="Download"
            title="Download"
        >
            <i data-lucide="download" class="h-4 w-4"></i>
        </a>
    </div>

    <div class="relative min-h-[28rem] overflow-hidden bg-slate-100 sm:min-h-[36rem] xl:min-h-[42rem]">
        <div
            id="approvalPdfEmptyState"
            class="hidden h-[28rem] items-center justify-center px-6 text-center sm:h-[36rem] xl:h-[42rem]"
        >
            <div>
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl border border-slate-200 bg-white text-slate-400">
                    <i data-lucide="files" class="h-5 w-5"></i>
                </div>
                <div class="mt-4 text-base font-semibold text-slate-700">Dokumen belum tersedia</div>
                <p class="mt-2 text-sm leading-6 text-slate-500">Pilih dokumen lain yang sudah tersedia untuk dipreview.</p>
            </div>
        </div>

        <div
            id="approvalPdfLoadingState"
            class="hidden h-[28rem] flex-col items-center justify-center gap-2 px-6 text-center text-sm font-semibold text-slate-600 sm:h-[36rem] xl:h-[42rem]"
        >
            <span id="approvalPdfLoadingMessage" role="status">Memuat dokumen...</span>
            <progress id="approvalPdfProgress" class="hidden h-1.5 w-40 accent-red-800" max="100" value="0" aria-label="Progres unduhan PDF"></progress>
        </div>

        <div
            id="approvalPdfErrorState"
            class="hidden border-b border-slate-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800"
        >
            <div class="flex flex-wrap items-center gap-3">
                <span id="approvalPdfErrorMessage" role="alert">Dokumen tidak dapat dimuat.</span>
                <button
                    type="button"
                    id="approvalPdfRetry"
                    class="rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold hover:bg-red-100 disabled:opacity-50"
                >
                    Coba Lagi
                </button>
            </div>
        </div>

        <div id="approvalPdfCanvasWrapper" class="hidden h-[28rem] max-w-full overflow-auto p-3 sm:h-[36rem] xl:h-[42rem] xl:p-4">
            <img id="approvalPreviewImage" class="hidden mx-auto max-w-none rounded-sm bg-white" alt="">
            <canvas id="approvalPdfCanvas" class="mx-auto block max-w-full rounded-sm bg-white"></canvas>
        </div>

    </div>
</div>

@include('approval.partials.image-loader')

@once
    <script>
        (() => {
            const root = document.getElementById('approvalPdfPreview');

            if (! root) {
                return;
            }

            const toolbar = document.getElementById('approvalPdfToolbar');
            const title = document.getElementById('activePreviewTitle');
            const openLink = document.getElementById('activePreviewOpen');
            const downloadLink = document.getElementById('activePreviewDownload');
            const prevButton = document.getElementById('approvalPdfPrevPage');
            const nextButton = document.getElementById('approvalPdfNextPage');
            const zoomOutButton = document.getElementById('approvalPdfZoomOut');
            const zoomInButton = document.getElementById('approvalPdfZoomIn');
            const fitWidthButton = document.getElementById('approvalPdfFitWidth');
            const pageIndicator = document.getElementById('approvalPdfPageIndicator');
            const zoomLabel = document.getElementById('approvalPdfZoomLabel');
            const emptyState = document.getElementById('approvalPdfEmptyState');
            const loadingState = document.getElementById('approvalPdfLoadingState');
            const loadingMessage = document.getElementById('approvalPdfLoadingMessage');
            const progressBar = document.getElementById('approvalPdfProgress');
            const errorState = document.getElementById('approvalPdfErrorState');
            const errorMessage = document.getElementById('approvalPdfErrorMessage');
            const retryButton = document.getElementById('approvalPdfRetry');
            const canvasWrapper = document.getElementById('approvalPdfCanvasWrapper');
            const canvas = document.getElementById('approvalPdfCanvas');
            const previewImage = document.getElementById('approvalPreviewImage');
            let imageUrl = null;

            if (! canvas || ! previewImage) {
                return;
            }

            const canvasContext = canvas.getContext('2d');
            const controlButtons = [prevButton, nextButton, zoomOutButton, zoomInButton, fitWidthButton];
            const pdfJsBaseUrl = root.dataset.pdfJsBaseUrl;
            const previewIdleTimeout = 30_000;
            const busyRetryDelay = 5_000;
            let libraryRequest = null;
            let activeDocumentTitle = '';
            let activeDocumentUrl = '';
            let activeRenderKey = 0;
            let pageRenderKey = 0;
            let loadingTimeout = null;
            let revisionRequest = null;
            let loadingTask = null;
            let renderTask = null;
            let pdfDocument = null;
            let imageReady = false;
            let currentPage = 1;
            let currentScale = 1;

            const loadPdfLibrary = () => {
                if (window.pdfjsLib) {
                    return Promise.resolve(window.pdfjsLib);
                }

                libraryRequest ??= new Promise((resolve, reject) => {
                    const script = document.createElement('script');
                    const fail = () => {
                        window.clearTimeout(timeout);
                        script.remove();
                        reject(new Error('PDF.js failed to load'));
                    };
                    const timeout = window.setTimeout(fail, previewIdleTimeout);

                    script.src = `${pdfJsBaseUrl}/pdf.min.js`;
                    script.addEventListener('error', fail, { once: true });
                    script.addEventListener('load', () => {
                        if (! window.pdfjsLib) {
                            fail();
                            return;
                        }

                        window.clearTimeout(timeout);
                        resolve(window.pdfjsLib);
                    }, { once: true });
                    document.head.appendChild(script);
                }).finally(() => {
                    libraryRequest = null;
                });

                return libraryRequest;
            };

            const showElement = (element, displayClass = 'block') => {
                if (! element) {
                    return;
                }

                element.classList.remove('hidden', 'flex', 'block');
                element.classList.add(displayClass);
            };

            const hideElement = (element) => {
                if (! element) {
                    return;
                }

                element.classList.add('hidden');
                element.classList.remove('flex', 'block');
            };

            const setControlsDisabled = (disabled) => {
                controlButtons.forEach((button) => {
                    if (button) {
                        button.disabled = disabled;
                    }
                });
            };

            const updateControls = () => {
                const totalPages = pdfDocument ? pdfDocument.numPages : (imageReady ? 1 : 0);
                const activePage = pdfDocument ? currentPage : (imageReady ? 1 : 0);

                if (pageIndicator) {
                    pageIndicator.textContent = `${totalPages ? activePage : 0} / ${totalPages}`;
                }

                if (zoomLabel) {
                    zoomLabel.textContent = `${Math.round(currentScale * 100)}%`;
                }

                if (prevButton) {
                    prevButton.disabled = ! pdfDocument || currentPage <= 1;
                }

                if (nextButton) {
                    nextButton.disabled = ! pdfDocument || currentPage >= totalPages;
                }

                [zoomOutButton, zoomInButton, fitWidthButton].forEach((button) => {
                    if (button) {
                        button.disabled = ! pdfDocument && ! imageReady;
                    }
                });
            };

            const resetCanvas = () => {
                if (! canvasContext) {
                    return;
                }

                canvasContext.clearRect(0, 0, canvas.width || 1, canvas.height || 1);
                canvas.width = 0;
                canvas.height = 0;
            };

            const clearLoadingTimeout = () => {
                window.clearTimeout(loadingTimeout);
                loadingTimeout = null;
            };

            const startLoadingTimeout = () => {
                clearLoadingTimeout();
                loadingTimeout = window.setTimeout(showPreviewFailure, previewIdleTimeout);
            };

            const cancelActiveRender = () => {
                activeRenderKey += 1;
                clearLoadingTimeout();
                revisionRequest?.abort();
                revisionRequest = null;
                imageReady = false;
                previewImage.style.width = '';
                previewImage.removeAttribute('src');
                if (imageUrl) {
                    URL.revokeObjectURL(imageUrl);
                    imageUrl = null;
                }
                hideElement(previewImage);
                showElement(canvas);

                if (renderTask) {
                    renderTask.cancel();
                    renderTask = null;
                }

                if (loadingTask) {
                    loadingTask.destroy().catch(() => {});
                    loadingTask = null;
                }

                pdfDocument = null;
            };

            const showEmptyState = () => {
                showElement(toolbar, 'flex');
                hideElement(loadingState);
                hideElement(errorState);
                hideElement(canvasWrapper);
                showElement(emptyState, 'flex');
                resetCanvas();
                setControlsDisabled(true);
                updateControls();
            };

            const showLoadingState = () => {
                showElement(toolbar, 'flex');
                hideElement(emptyState);
                hideElement(errorState);
                hideElement(canvasWrapper);
                showElement(loadingState, 'flex');
                hideElement(progressBar);
                if (progressBar) {
                    progressBar.value = 0;
                }
                if (loadingMessage) {
                    loadingMessage.textContent = 'Memuat dokumen...';
                }
                updateControls();
                if (retryButton) {
                    retryButton.disabled = true;
                }
            };

            const showCanvasState = () => {
                showElement(toolbar, 'flex');
                hideElement(emptyState);
                hideElement(loadingState);
                hideElement(errorState);
                showElement(canvasWrapper, 'block');
            };

            const showPreviewFailure = (error) => {
                cancelActiveRender();
                const serverBusy = [429, 503, 508].includes(error?.status);
                if (errorMessage) {
                    let message = 'Dokumen tidak dapat dimuat.';
                    if (serverBusy) {
                        message = 'Server sedang sibuk. Tunggu sebentar, lalu coba lagi.';
                    } else if (error?.status === 412) {
                        message = 'Dokumen sudah berubah. Coba lagi untuk memuat versi terbaru.';
                    }
                    errorMessage.textContent = message;
                }
                showElement(toolbar, 'flex');
                hideElement(emptyState);
                hideElement(loadingState);
                showElement(errorState, 'block');
                hideElement(canvasWrapper);
                if (retryButton) {
                    retryButton.disabled = serverBusy;
                }
                if (serverBusy) {
                    const failedRenderKey = activeRenderKey;
                    window.setTimeout(() => {
                        if (failedRenderKey === activeRenderKey && retryButton) {
                            retryButton.disabled = false;
                        }
                    }, busyRetryDelay);
                }
                resetCanvas();
                updateControls();
            };

            const renderPage = async (fitWidth = false) => {
                if (! pdfDocument) {
                    return;
                }

                const renderKey = activeRenderKey;
                const pageKey = ++pageRenderKey;
                const isCurrentRender = () => renderKey === activeRenderKey && pageKey === pageRenderKey;

                try {
                    const page = await pdfDocument.getPage(currentPage);

                    if (! isCurrentRender()) {
                        return;
                    }

                    renderTask?.cancel();

                    if (fitWidth) {
                        const baseViewport = page.getViewport({ scale: 1 });
                        const availableWidth = Math.max(canvasWrapper.parentElement.clientWidth - 32, 240);
                        currentScale = Math.min(Math.max(availableWidth / baseViewport.width, 0.5), 2.5);
                    }

                    const viewport = page.getViewport({ scale: currentScale });
                    const pixelRatio = window.devicePixelRatio || 1;
                    canvas.width = Math.floor(viewport.width * pixelRatio);
                    canvas.height = Math.floor(viewport.height * pixelRatio);
                    canvas.style.width = `${Math.floor(viewport.width)}px`;
                    canvas.style.height = `${Math.floor(viewport.height)}px`;

                    renderTask = page.render({
                        canvasContext,
                        viewport,
                        transform: pixelRatio !== 1 ? [pixelRatio, 0, 0, pixelRatio, 0, 0] : null,
                    });

                    await renderTask.promise;

                    if (isCurrentRender()) {
                        clearLoadingTimeout();
                        showCanvasState();
                        updateControls();
                    }
                } catch (error) {
                    if (isCurrentRender()) {
                        showPreviewFailure(error);
                    }
                } finally {
                    if (isCurrentRender()) {
                        renderTask = null;
                    }
                }
            };

            const renderImage = (fitWidth = false) => {
                if (! imageReady) {
                    return;
                }

                const naturalWidth = Math.max(previewImage.naturalWidth || 1, 1);

                if (fitWidth) {
                    const availableWidth = Math.max(canvasWrapper.parentElement.clientWidth - 32, 240);
                    currentScale = Math.min(Math.max(availableWidth / naturalWidth, 0.25), 2.5);
                }

                previewImage.style.width = `${Math.max(1, Math.floor(naturalWidth * currentScale))}px`;
                clearLoadingTimeout();
                hideElement(canvas);
                showElement(previewImage, 'block');
                showCanvasState();
                updateControls();
            };

            const fitToWidth = () => {
                if (imageReady) {
                    renderImage(true);
                    return Promise.resolve();
                }

                return renderPage(true);
            };

            const loadMetadata = async (documentUrl) => {
                revisionRequest = new AbortController();
                const response = await fetch(documentUrl, {
                    method: 'HEAD',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: revisionRequest.signal,
                });

                if (! response.ok) {
                    throw Object.assign(new Error('PDF revision request failed'), { status: response.status });
                }

                return {
                    etag: response.headers.get('ETag'),
                    type: response.headers.get('Content-Type')?.split(';')[0].trim(),
                };
            };

            const showLoadingProgress = (loaded, total) => {
                if (! Number.isFinite(total) || total <= 0) {
                    if (loadingMessage) {
                        loadingMessage.textContent = `Memuat dokumen... ${Math.floor(loaded / 1024)} KB`;
                    }
                    return;
                }

                const percent = Math.min(100, Math.floor(loaded * 100 / total));
                if (progressBar) {
                    progressBar.value = percent;
                    showElement(progressBar, 'block');
                }
                if (loadingMessage) {
                    loadingMessage.textContent = percent === 100
                        ? 'Menyiapkan tampilan dokumen...'
                        : `Memuat dokumen... ${percent}%`;
                }
            };

            const loadPdf = async (documentTitle, documentUrl) => {
                if (retryButton?.disabled && documentUrl && documentUrl === activeDocumentUrl) {
                    return;
                }

                cancelActiveRender();
                activeDocumentTitle = documentTitle || 'Preview Dokumen';
                activeDocumentUrl = documentUrl || '';
                currentPage = 1;
                currentScale = 1;

                if (title) {
                    title.textContent = activeDocumentTitle;
                }

                [openLink, downloadLink].forEach((link) => {
                    if (! link) {
                        return;
                    }

                    link.href = activeDocumentUrl || '#';
                });

                if (! activeDocumentUrl) {
                    showEmptyState();
                    return;
                }

                const renderKey = activeRenderKey;
                showLoadingState();
                startLoadingTimeout();

                try {
                    const library = root.dataset.initialPdf === '1' && activeDocumentUrl === root.dataset.initialUrl
                        ? loadPdfLibrary()
                        : null;
                    // Always observe both requests, including failures while HEAD is pending.
                    const [metadata, earlyLibrary] = await Promise.all([loadMetadata(activeDocumentUrl), library]);
                    const { etag, type } = metadata;
                    if (renderKey !== activeRenderKey) return;

                    if (type?.startsWith('image/')) {
                        const blob = await window.loadApprovalImage(activeDocumentUrl, {
                            etag,
                            signal: revisionRequest.signal,
                            onProgress: (loaded, total) => {
                                if (renderKey !== activeRenderKey) return;
                                showLoadingProgress(loaded, total);
                                startLoadingTimeout();
                            },
                        });
                        if (renderKey !== activeRenderKey) return;
                        revisionRequest = null;
                        const nextImageUrl = URL.createObjectURL(blob);
                        imageUrl = nextImageUrl;
                        previewImage.alt = activeDocumentTitle;
                        previewImage.src = nextImageUrl;
                        await previewImage.decode();
                        if (renderKey !== activeRenderKey) {
                            if (imageUrl === nextImageUrl) {
                                URL.revokeObjectURL(nextImageUrl);
                                imageUrl = null;
                            }
                            return;
                        }
                        imageReady = true;
                        renderImage(true);
                        return;
                    }

                    const pdfjsLib = earlyLibrary || await loadPdfLibrary();
                    if (renderKey !== activeRenderKey) return;

                    if (! pdfjsLib) {
                        showPreviewFailure();
                        return;
                    }

                    revisionRequest = null;
                    pdfjsLib.GlobalWorkerOptions.workerSrc = `${pdfJsBaseUrl}/pdf.worker.min.js`;
                    const task = pdfjsLib.getDocument({
                        url: activeDocumentUrl,
                        withCredentials: true,
                        isEvalSupported: false,
                        httpHeaders: etag ? { 'If-Match': etag } : undefined,
                    });
                    loadingTask = task;

                    let downloadedBytes = 0;
                    task.onProgress = ({ loaded, total }) => {
                        if (renderKey !== activeRenderKey || canvasWrapper.classList.contains('block') || loaded <= downloadedBytes) {
                            return;
                        }
                        downloadedBytes = loaded;
                        showLoadingProgress(loaded, total);
                        startLoadingTimeout();
                    };
                    startLoadingTimeout();

                    const loadedDocument = await task.promise;

                    if (renderKey !== activeRenderKey) {
                        return;
                    }

                    pdfDocument = loadedDocument;
                    await fitToWidth();
                } catch (error) {
                    if (renderKey === activeRenderKey) {
                        showPreviewFailure(error);
                    }
                }
            };

            retryButton?.addEventListener('click', () => loadPdf(activeDocumentTitle, activeDocumentUrl));

            prevButton?.addEventListener('click', async () => {
                if (! pdfDocument || currentPage <= 1) {
                    return;
                }

                currentPage -= 1;
                await renderPage();
            });

            nextButton?.addEventListener('click', async () => {
                if (! pdfDocument || currentPage >= pdfDocument.numPages) {
                    return;
                }

                currentPage += 1;
                await renderPage();
            });

            zoomOutButton?.addEventListener('click', async () => {
                if (! pdfDocument && ! imageReady) {
                    return;
                }

                currentScale = Math.max(currentScale - 0.15, imageReady ? 0.25 : 0.5);
                if (imageReady) {
                    renderImage();
                    return;
                }

                await renderPage();
            });

            zoomInButton?.addEventListener('click', async () => {
                if (! pdfDocument && ! imageReady) {
                    return;
                }

                currentScale = Math.min(currentScale + 0.15, 3);
                if (imageReady) {
                    renderImage();
                    return;
                }

                await renderPage();
            });

            fitWidthButton?.addEventListener('click', fitToWidth);

            window.addEventListener('resize', () => {
                if (! pdfDocument && ! imageReady) {
                    return;
                }

                window.clearTimeout(window.approvalPdfPreviewResizeTimer);
                window.approvalPdfPreviewResizeTimer = window.setTimeout(fitToWidth, 200);
            });

            window.approvalPdfPreview = {
                load: loadPdf,
            };

            loadPdf(root.dataset.initialTitle || 'Preview Dokumen', root.dataset.initialUrl || '');
        })();
    </script>
@endonce
