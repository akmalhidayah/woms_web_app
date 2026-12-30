@php
    $canShowPrompt = (bool) ($canManageEfficiency ?? false);
    $initialEfficiencyPrompt = $canShowPrompt ? session('efficiency_prompt_order') : null;
@endphp

@if ($canShowPrompt)
    @once
        <style>
            .admin-compact .eff-order-prompt-backdrop {
                padding: 1rem !important;
            }
            @media (min-width: 640px) {
                .admin-compact .eff-order-prompt-backdrop {
                    padding: 1.5rem !important;
                }
            }
            .admin-compact .eff-order-prompt-backdrop .eff-order-prompt-card {
                padding: 1.65rem 1.75rem !important;
                border-radius: 1rem !important;
            }
            .admin-compact .eff-order-prompt-backdrop .eff-order-prompt-summary {
                padding: 0.9rem 1.05rem !important;
                border-radius: 0.75rem !important;
            }
            .admin-compact .eff-order-prompt-backdrop .eff-order-prompt-btn {
                padding: 0.62rem 1rem !important;
                font-size: 0.8125rem !important;
                line-height: 1.25rem !important;
                border-radius: 0.625rem !important;
            }
        </style>
    @endonce

    <div
        x-data="{
            promptOpen: false,
            excluding: false,
            errorText: '',
            order: null,
            init() {
                window.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && this.promptOpen && !this.excluding) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        this.chooseLater();
                    }
                }, true);

                const initial = @js($initialEfficiencyPrompt);
                if (initial && typeof initial === 'object') {
                    this.openPrompt(initial);
                }
            },
            openPrompt(payload) {
                if (!payload || typeof payload !== 'object') return;
                this.order = payload;
                this.errorText = '';
                this.excluding = false;
                this.promptOpen = true;
                this.$nextTick(() => window.lucide?.createIcons());
            },
            async markMaterialBaru() {
                if (!this.order?.exclusion_url || this.excluding) return;
                this.excluding = true;
                this.errorText = '';
                const csrfToken = document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') || '';
                try {
                    const response = await fetch(this.order.exclusion_url, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({ exclude_from_efficiency: true }),
                        credentials: 'same-origin',
                    });
                    if (!response.ok) {
                        throw new Error('Gagal menyimpan pengaturan efisiensi order.');
                    }
                    if (this.order.order_id) {
                        document.querySelectorAll(`[data-efficiency-order-id='${this.order.order_id}']`).forEach((el) => {
                            el.classList.add('hidden');
                        });
                        document.querySelectorAll(`.edit-order-trigger[data-order-id='${this.order.order_id}']`).forEach((btn) => {
                            btn.dataset.excludeFromEfficiency = '1';
                        });
                    }
                    const currentOrder = this.order;
                    this.promptOpen = false;
                    window.dispatchEvent(new CustomEvent('efficiency-prompt-dismissed', {
                        detail: { action: 'excluded', order: currentOrder },
                    }));
                } catch (err) {
                    this.errorText = err?.message || 'Terjadi kesalahan jaringan. Silakan coba lagi.';
                } finally {
                    this.excluding = false;
                }
            },
            chooseLater() {
                if (this.excluding) return;
                const currentOrder = this.order;
                this.promptOpen = false;
                window.dispatchEvent(new CustomEvent('efficiency-prompt-dismissed', {
                    detail: { action: 'later', order: currentOrder },
                }));
            },
            recordNow() {
                if (this.excluding || !this.order) return;
                const currentOrder = { ...this.order };
                this.promptOpen = false;
                window.dispatchEvent(new CustomEvent('open-order-efficiency-modal', {
                    detail: currentOrder,
                }));
            }
        }"
        @open-efficiency-prompt-modal.window="openPrompt($event.detail)"
    >
        <div
            x-show="promptOpen"
            x-cloak
            x-transition.opacity.duration.150ms
            class="eff-order-prompt-backdrop fixed inset-0 z-[65] flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="eff-order-prompt-title"
        >
            <div class="eff-order-prompt-card w-full max-w-lg rounded-2xl border border-slate-200/90 bg-white p-6 shadow-2xl sm:p-7">
                <div class="flex flex-col items-start">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 ring-4 ring-emerald-50/70">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6" aria-hidden="true">
                            <path d="M20 6 9 17l-5-5" />
                        </svg>
                    </div>

                    <h2 id="eff-order-prompt-title" class="mt-4 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                        Order Berhasil Disimpan
                    </h2>
                    <p class="mt-1.5 text-sm font-medium text-slate-700 sm:text-base">
                        Apakah order ini menggunakan material bekas / efisiensi bengkel?
                    </p>
                </div>

                <div class="eff-order-prompt-summary mt-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-sm font-extrabold tracking-tight text-slate-900" x-text="order?.nomor_order || '-'"></span>
                        <span
                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                            :class="order?.tipe_order === 'jasa' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800'"
                            x-text="order?.tipe_order === 'jasa' ? 'Order Jasa' : 'Order Bengkel'"
                        ></span>
                    </div>
                    <div class="mt-1 text-sm font-semibold text-slate-800" x-text="order?.nama_pekerjaan || '-'"></div>
                    <div
                        class="mt-0.5 text-xs text-slate-500"
                        x-show="order?.unit_kerja || order?.seksi"
                        x-text="[order?.unit_kerja, order?.seksi].filter(Boolean).join(' · ')"
                    ></div>
                </div>

                <p class="mt-3 text-xs leading-relaxed text-slate-500 sm:text-sm">
                    Kamu juga bisa mencatatnya nanti lewat ikon efisiensi kecil di baris order.
                </p>

                <template x-if="errorText">
                    <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700" x-text="errorText"></div>
                </template>

                <div class="mt-6 flex flex-col-reverse gap-2.5 border-t border-slate-100 pt-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                    <button
                        type="button"
                        @click="markMaterialBaru()"
                        :disabled="excluding"
                        class="eff-order-prompt-btn inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-800 disabled:cursor-wait disabled:opacity-60"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5 shrink-0" aria-hidden="true">
                            <circle cx="12" cy="12" r="10" />
                            <path d="m4.9 4.9 14.2 14.2" />
                        </svg>
                        <span x-text="excluding ? 'Menyimpan...' : 'Material Baru (Tanpa Efisiensi)'"></span>
                    </button>

                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <button
                            type="button"
                            @click="chooseLater()"
                            :disabled="excluding"
                            class="eff-order-prompt-btn inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
                        >
                            Nanti Saja
                        </button>
                        <button
                            type="button"
                            @click="recordNow()"
                            :disabled="excluding"
                            class="eff-order-prompt-btn inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#0d1f38] px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-[#163052] disabled:opacity-60"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5 shrink-0" aria-hidden="true">
                                <path d="M7 19H4.815a1.83 1.83 0 0 1-1.57-.881 1.785 1.785 0 0 1-.004-1.784L7.196 9.5" />
                                <path d="M11 19h8.203a1.83 1.83 0 0 0 1.556-.89 1.784 1.784 0 0 0 0-1.775l-1.226-2.12" />
                                <path d="m14 16-3 3 3 3" />
                                <path d="M8.293 13.596 7.196 9.5 3.1 10.598" />
                                <path d="m9.344 5.811 1.093-1.892A1.83 1.83 0 0 1 11.985 3a1.784 1.784 0 0 1 1.546.888l3.943 6.843" />
                                <path d="m13.378 9.633 4.096 1.098 1.097-4.096" />
                            </svg>
                            <span>Catat Material Sekarang</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif
