<div
    x-data="hppForm({
        orderOptions: @js($orderOptions),
        outlineAgreementOptions: @js($outlineAgreementOptions),
        kategoriOptions: @js($kategoriOptions),
        areaOptions: @js($areaOptions),
        areaKeysByLabel: @js($areaKeysByLabel),
        insideAreaLabel: @js($insideAreaLabel),
        specialAreaLabel: @js($specialAreaLabel),
        bucketOptions: @js($bucketOptions),
        flowMatrix: @js($flowMatrix),
        initialState: @js($initialState),
        requiresApprovalReset: @js($requiresApprovalReset),
        initialRevisionReason: @js(old('revision_reason', '')),
    })"
    @hpp-total-updated.window="nilaiBucket = $event.detail.bucket"
    class="hpp-form-tomselect space-y-3"
>
    @once
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/css/tom-select.css">
        <script src="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/js/tom-select.complete.min.js"></script>
        <style>
            .hpp-form-tomselect .ts-wrapper.single .ts-control {
                min-height: 2.55rem;
                border-radius: 0.75rem;
                border-color: rgb(203 213 225);
                background: #fff;
                padding: 0.45rem 0.75rem;
                font-size: 0.76rem;
                color: rgb(51 65 85);
                box-shadow: none;
            }

            .hpp-form-tomselect .ts-wrapper.single.focus .ts-control {
                border-color: rgb(59 130 246);
                box-shadow: 0 0 0 2px rgb(219 234 254);
            }

            .hpp-form-tomselect .ts-wrapper.disabled .ts-control {
                background: rgb(248 250 252);
                color: rgb(100 116 139);
            }

            .hpp-form-tomselect .ts-dropdown {
                border-color: rgb(203 213 225);
                border-radius: 0.75rem;
                font-size: 0.76rem;
                overflow: hidden;
                z-index: 60;
            }

            .hpp-form-tomselect .ts-dropdown .option {
                padding: 0.55rem 0.75rem;
            }

            .hpp-form-tomselect .ts-dropdown .active {
                background: rgb(239 246 255);
                color: rgb(30 64 175);
            }
        </style>
    @endonce

    @if ($errors->any())
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] text-rose-700">
            <div class="font-semibold">Data HPP belum bisa disimpan.</div>
            <ul class="mt-1 list-disc pl-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="rounded-xl border border-blue-100 px-4 py-3 shadow-sm" style="background: linear-gradient(135deg, #eef4ff 0%, #f8fbff 48%, #e6f1ff 100%);">
        <div class="flex items-center gap-3">
            <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-white text-blue-600 shadow-sm ring-1 ring-blue-200">
                <i data-lucide="pencil-line" class="h-4 w-4"></i>
            </span>
            <div>
                <h1 class="text-[18px] font-bold leading-none tracking-tight text-slate-900">{{ $isEdit ? 'Edit HPP' : 'Buat HPP' }}</h1>
                <p class="mt-1 text-[10px] text-slate-500">
                    {{ $isEdit ? 'Perbarui snapshot HPP yang sudah dibuat beserta rincian item dan approval flow-nya.' : 'Order pekerjaan diambil langsung dari database order, lalu nama pekerjaan dan unit kerja terisi otomatis.' }}
                </p>
            </div>
        </div>
    </section>

    @if ($requiresApprovalReset)
        <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900 shadow-sm">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700 ring-1 ring-amber-200">
                    <i data-lucide="alert-triangle" class="h-4 w-4"></i>
                </span>
                <div class="min-w-0 flex-1 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[12px] font-bold text-amber-950">Perhatian: HPP Sudah Masuk Proses Approval</span>
                        <span class="inline-flex items-center rounded-full bg-amber-200/80 px-2 py-0.5 text-[9px] font-semibold text-amber-900">
                            {{ ($approvalResetSummary['current_status'] ?? null) === \App\Models\Hpp::STATUS_APPROVED ? 'Approved' : 'Proses Approval' }}
                        </span>
                    </div>
                    <p class="text-[11px] leading-relaxed text-amber-800">
                        Menyimpan perubahan pada HPP ini akan <strong>membatalkan seluruh tanda tangan yang sudah masuk</strong>, menghanguskan link approval sebelumnya, dan <strong>mengulang proses approval dari Step 1</strong> (atau mengembalikan HPP ke Draft jika Anda memilih Update Draft).
                    </p>
                    @if (($approvalResetSummary['signed_count'] ?? 0) > 0)
                        <p class="text-[10px] font-medium text-amber-900">
                            Status TTD saat ini: {{ $approvalResetSummary['signed_count'] }} dari {{ $approvalResetSummary['step_count'] }} step sudah ditandatangani ({{ $approvalResetSummary['signed_labels'] }}).
                        </p>
                    @else
                        <p class="text-[10px] font-medium text-amber-900">
                            Proses approval sedang berjalan ({{ $approvalResetSummary['step_count'] }} step) dan belum ada tanda tangan yang masuk.
                        </p>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ $submitRoute }}" x-ref="hppMainForm" @submit="handleFormSubmit($event)" class="space-y-3">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif
        @if ($isPkmDraft && $isEdit)
            <input type="hidden" name="hpp_updated_at" value="{{ $hpp->getRawOriginal('updated_at') }}">
        @endif
        @if ($requiresApprovalReset)
            <input type="hidden" name="confirm_restart_approval" id="confirm_restart_approval" value="0">
            <input type="hidden" name="revision_reason" id="hpp_revision_reason" value="{{ old('revision_reason', '') }}">
            <input type="hidden" name="action" id="hpp_pending_action" value="" disabled>
        @endif
        <template x-for="(step, index) in approvalFlow" :key="`approval-flow-input-${index}-${step}`">
            <input type="hidden" name="approval_flow[]" :value="step">
        </template>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-[13px] font-semibold text-slate-900">Input HPP</h2>
                </div>
                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[8px] font-semibold text-emerald-700">Order DB Connected</span>
            </div>

            @if ($orderOptions === [])
                <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-700">
                    Belum ada order yang memenuhi syarat HPP. Order harus berstatus Approved (Jasa) atau Approved (Workshop + Jasa), sudah punya dokumen Abnormalitas, Scope of Work, dan belum pernah dibuatkan HPP.
                </div>
            @endif

            @if ($outlineAgreementOptions === [])
                <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-700">
                    Belum ada Outline Agreement aktif. Buat OA aktif dulu agar HPP bisa mengambil unit pengendali dan periode OA dari database.
                </div>
            @endif

            <div class="xl:flex xl:items-start xl:gap-4">
                <div class="min-w-0 flex-1 space-y-3">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                        <div class="text-[9px] font-semibold uppercase tracking-[0.14em] text-slate-500">Nomor Dokumen HPP</div>
                        @if (filled($initialState['documentNo'] ?? null))
                            <div class="mt-1 text-[12px] font-bold text-slate-900">{{ $initialState['documentNo'] }}</div>
                        @else
                            <div class="mt-1 text-[11px] font-medium text-slate-600">Nomor dokumen akan dibuat otomatis saat HPP disubmit.</div>
                        @endif
                    </div>

                    <div class="space-y-1">
                        <label for="order_id" class="text-[10px] font-semibold text-slate-700">Order Pekerjaan</label>
                        @if ($isEdit)
                            <input type="hidden" name="order_id" x-model="selectedOrder">
                        @endif
                        <select
                            id="order_id"
                            @if (! $isEdit) name="order_id" @endif
                            x-model="selectedOrder"
                            class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-[11px] text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            @disabled($orderOptions === [] || $isEdit)
                        >
                            <option value="">Pilih order pekerjaan</option>
                            <template x-for="order in orderOptions" :key="order.value">
                                <option :value="order.value" :selected="String(order.value) === String(selectedOrder)" x-text="order.label"></option>
                            </template>
                        </select>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2">
                        <div class="space-y-1">
                            <label for="nilai_hpp_bucket" class="text-[10px] font-semibold text-slate-700">Nilai HPP</label>
                            <input
                                id="nilai_hpp_bucket"
                                type="text"
                                :value="bucketOptions[nilaiBucket] || '-'"
                                readonly
                                class="w-full rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-2 text-[11px] font-semibold text-slate-700"
                            >
                            <p class="text-[9px] text-slate-500">Ditentukan otomatis dari total keseluruhan HPP.</p>
                        </div>

                        <div class="space-y-1">
                            <label for="kategori_pekerjaan" class="text-[10px] font-semibold text-slate-700">Kategori Pekerjaan</label>
                            <select
                                id="kategori_pekerjaan"
                                name="kategori_pekerjaan"
                                x-model="kategoriPekerjaan"
                                class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-[11px] text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >
                                @foreach ($kategoriOptions as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label for="area_pekerjaan" class="text-[10px] font-semibold text-slate-700">Area Pekerjaan</label>
                        <select
                            id="area_pekerjaan"
                            name="area_pekerjaan"
                            x-model="areaPekerjaan"
                            class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-[11px] text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                        >
                            @foreach ($areaOptions as $value => $label)
                                <option
                                    value="{{ $value }}"
                                    @if ($value === $specialAreaLabel) :disabled="! specialAreaAvailable" @endif
                                >{{ $label }}</option>
                            @endforeach
                        </select>
                        <p
                            class="text-[9px]"
                            :class="specialAreaAvailable ? (specialAreaCanSubmit ? 'text-blue-600' : 'text-amber-600') : 'text-slate-500'"
                            x-show="specialAreaMessage"
                            x-text="specialAreaMessage"
                        ></p>
                    </div>

                    <div class="grid gap-3 border-t border-slate-200 pt-3 md:grid-cols-2">
                        <div class="space-y-1">
                            <label for="cost_centre" class="text-[10px] font-semibold text-slate-700">Cost Centre</label>
                            <input
                                id="cost_centre"
                                type="text"
                                name="cost_centre"
                                x-model="costCentre"
                                class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-[11px] text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                placeholder="Contoh: CC-WS-014"
                            >
                        </div>

                        <div class="space-y-1 md:col-span-2">
                            <label for="creator_note" class="text-[10px] font-semibold text-slate-700">Catatan HPP</label>
                            <textarea
                                id="creator_note"
                                name="creator_note"
                                rows="3"
                                maxlength="750"
                                class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-[11px] text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                            >{{ old('creator_note', $hpp?->creator_note) }}</textarea>
                            <p class="text-[9px] text-slate-500">Opsional. Catatan ini akan ditampilkan pada bagian Catatan Pengendali di PDF HPP.</p>
                            @error('creator_note')
                                <p class="text-[9px] font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-1 md:col-span-2">
                            <label for="nama_pekerjaan_preview" class="text-[10px] font-semibold text-slate-700">Deskripsi / Nama Pekerjaan</label>
                            <textarea
                                id="nama_pekerjaan_preview"
                                rows="2"
                                x-model="namaPekerjaan"
                                readonly
                                class="w-full rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-2 text-[11px] text-slate-700"
                            ></textarea>
                        </div>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2">
                        <div class="space-y-1">
                            <label for="seksi_peminta_preview" class="text-[10px] font-semibold text-slate-700">Seksi Peminta</label>
                            <input
                                id="seksi_peminta_preview"
                                type="text"
                                x-model="seksiPeminta"
                                readonly
                                class="w-full rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-2 text-[11px] text-slate-700"
                            >
                            <p class="text-[9px] text-slate-500">
                                Unit Kerja:
                                <span x-text="unitKerja || '-'"></span>
                            </p>
                        </div>

                        <div class="space-y-1">
                            <label for="seksi_pengendali_preview" class="text-[10px] font-semibold text-slate-700">Seksi Pengendali</label>
                            <textarea
                                id="seksi_pengendali_preview"
                                rows="2"
                                x-model="seksiPengendali"
                                readonly
                                class="w-full rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-2 text-[11px] text-slate-700"
                            ></textarea>
                            <p class="text-[9px] text-slate-500">
                                Unit Kerja:
                                <span x-text="unitKerjaPengendali || '-'"></span>
                            </p>
                        </div>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2">
                        <div class="space-y-1">
                            <label for="outline_agreement_id" class="text-[10px] font-semibold text-slate-700">Outline Agreement (OA)</label>
                            <select
                                id="outline_agreement_id"
                                name="outline_agreement_id"
                                x-model="selectedOutlineAgreement"
                                class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-[11px] text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                                @disabled($outlineAgreementOptions === [])
                            >
                                <option value="">Pilih Outline Agreement</option>
                                <template x-for="agreement in outlineAgreementOptions" :key="agreement.value">
                                    <option :value="agreement.value" :selected="String(agreement.value) === String(selectedOutlineAgreement)" x-text="agreement.label"></option>
                                </template>
                            </select>
                        </div>

                        <div class="space-y-1">
                            <label for="periode_outline_agreement" class="text-[10px] font-semibold text-slate-700">Periode OA</label>
                            <input
                                id="periode_outline_agreement"
                                type="text"
                                x-model="periodeOutlineAgreement"
                                readonly
                                class="w-full rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-2 text-[11px] text-slate-700"
                            >
                        </div>
                    </div>
                </div>

                <div class="mt-3 xl:mt-0 xl:w-[280px] xl:shrink-0">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h3 class="text-[11px] font-semibold text-slate-900">Snapshot Approval Flow</h3>
                            </div>
                            <span class="rounded-full bg-white px-2 py-0.5 text-[8px] font-medium text-slate-600 ring-1 ring-slate-200" x-text="`${approvalFlow.length} step`"></span>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span class="rounded-full bg-blue-100 px-2 py-0.5 text-[8px] font-semibold tracking-wide text-blue-700" x-text="previewCase || '-'"></span>
                            <span class="rounded-full bg-white px-2 py-0.5 text-[8px] font-medium text-slate-600 ring-1 ring-slate-200" x-text="bucketOptions[nilaiBucket] || '-'"></span>
                        </div>

                        <div class="mt-2 rounded-lg border border-slate-200 bg-white px-2.5 py-2">
                            <div class="text-[8px] uppercase tracking-[0.14em] text-slate-400">Kombinasi Aktif</div>
                            <div class="mt-0.5 text-[9px] font-semibold text-slate-700" x-text="`${kategoriPekerjaan} / ${areaPekerjaan} / ${bucketOptions[nilaiBucket] || '-'}`"></div>
                        </div>

                        <div class="mt-2 flex items-center justify-between gap-2">
                            <span class="text-[8px] font-medium text-slate-500" x-text="isDefaultApprovalFlow() ? 'Default flow' : 'Flow disesuaikan'"></span>
                            <button
                                type="button"
                                class="rounded-md border border-slate-200 bg-white px-2 py-1 text-[8px] font-semibold text-slate-600 transition hover:bg-slate-50"
                                x-show="canReorderApprovalFlow && ! isDefaultApprovalFlow()"
                                @click="resetApprovalFlow()"
                            >
                                Reset Default
                            </button>
                        </div>
                        <p
                            x-show="! canReorderApprovalFlow"
                            class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-2 py-1.5 text-[9px] font-medium text-amber-700"
                        >
                            Flow terkunci karena HPP sudah diajukan.
                        </p>

                        <ol class="mt-2 space-y-1.5">
                            <template x-for="(step, index) in approvalFlow" :key="`${previewCase}-${step}-${index}`">
                                <li
                                    class="flex items-start gap-2 rounded-lg border px-2.5 py-1.5 transition"
                                    :class="index === 0 ? 'border-emerald-100 bg-emerald-50' : 'border-slate-200 bg-white'"
                                    :draggable="approvalFlowIsReorderable()"
                                    @dragstart="startApprovalDrag(index)"
                                    @dragover.prevent
                                    @drop.prevent="dropApprovalStep(index)"
                                    @dragend="endApprovalDrag()"
                                >
                                    <button
                                        type="button"
                                        class="mt-0.5 inline-flex h-4 w-4 shrink-0 items-center justify-center rounded bg-white text-slate-400 ring-1 ring-slate-200"
                                        :class="approvalFlowIsReorderable() ? 'cursor-grab active:cursor-grabbing' : 'cursor-not-allowed opacity-40'"
                                        title="Geser urutan"
                                    >
                                        <i data-lucide="grip-vertical" class="h-3 w-3"></i>
                                    </button>
                                    <span
                                        class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[8px] font-bold"
                                        :class="index === 0 ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-700'"
                                        x-text="index + 1"
                                    ></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-[9px] font-semibold leading-4 text-slate-800" x-text="step"></div>
                                        <div class="mt-0.5 truncate text-[8px] font-medium text-slate-500" x-text="approvalSignerName(step, index)"></div>
                                    </div>
                                    <div class="flex shrink-0 flex-col gap-1">
                                        <button
                                            type="button"
                                            class="inline-flex h-4 w-4 items-center justify-center rounded border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                            title="Naikkan"
                                            @click="moveApprovalStep(index, index - 1)"
                                            :disabled="! canMoveApprovalStep(index, index - 1)"
                                        >
                                            <i data-lucide="chevron-up" class="h-3 w-3"></i>
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex h-4 w-4 items-center justify-center rounded border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                            title="Turunkan"
                                            @click="moveApprovalStep(index, index + 1)"
                                            :disabled="! canMoveApprovalStep(index, index + 1)"
                                        >
                                            <i data-lucide="chevron-down" class="h-3 w-3"></i>
                                        </button>
                                    </div>
                                </li>
                            </template>
                        </ol>
                    </div>
                </div>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex flex-col items-start gap-2 md:flex-row md:items-center">
                <span class="text-[9px] text-slate-500">Pilih jenis item dari master kontrak, lalu pilih detail item agar satuan dan harga terisi otomatis.</span>
            </div>

            @if (empty($contractCatalog))
                <div class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-700">
                    Belum ada master item kontrak. Tambahkan dulu data di menu Kontrak Jasa Fabrikasi Konstruksi agar dropdown item HPP bisa dipilih otomatis.
                </div>
            @endif

            <div id="jenis-container" class="mt-3 space-y-3"></div>

            <div class="mt-4 flex justify-start">
                <button
                    type="button"
                    id="tambah-jenis-btn"
                    class="inline-flex w-full items-center justify-center rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-blue-700 sm:w-auto"
                >
                    Tambah Jenis
                </button>
            </div>

            <div class="mt-3 border-t border-slate-200 pt-3">
                <label for="total_keseluruhan" class="text-[10px] font-semibold text-slate-700">Total Keseluruhan (Rp)</label>
                <input
                    type="text"
                    id="total_keseluruhan"
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-2 text-[11px] font-semibold text-slate-700"
                    readonly
                >
            </div>
        </section>

        <div class="flex justify-end gap-2">
            <a href="{{ $indexRoute }}" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-[10px] font-semibold text-slate-600 transition hover:bg-slate-50">
                Kembali
            </a>
            <button type="submit" name="action" value="draft" class="inline-flex items-center rounded-lg bg-slate-600 px-3 py-1.5 text-[10px] font-semibold text-white transition hover:bg-slate-700" @disabled($orderOptions === [] || $outlineAgreementOptions === [])>
                {{ $isEdit ? 'Update Draft' : 'Simpan Draft' }}
            </button>
            @unless ($isPkmDraft)
                <button
                    type="submit"
                    name="action"
                    value="submit"
                    class="inline-flex items-center rounded-lg bg-blue-600 px-3 py-1.5 text-[10px] font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="isSpecialArea() && ! specialAreaCanSubmit"
                    @disabled($orderOptions === [] || $outlineAgreementOptions === [])
                >
                    {{ $isEdit ? 'Update & Submit' : 'Submit' }}
                </button>
            @endunless
        </div>
    </form>

    @if ($requiresApprovalReset)
        <div
            x-show="showApprovalResetModal"
            x-cloak
            @keydown.escape.window="closeApprovalResetModal()"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="hpp-approval-reset-modal-title"
        >
            <div
                @click.outside="closeApprovalResetModal()"
                class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
            >
                <div class="flex items-start gap-3 border-b border-slate-100 bg-amber-50/80 px-6 py-4">
                    <span class="mt-0.5 inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700 ring-1 ring-amber-200">
                        <i data-lucide="alert-triangle" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h3 id="hpp-approval-reset-modal-title" class="text-sm font-bold text-slate-900">
                            Konfirmasi Mulai Ulang Approval HPP
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-600">
                            Pastikan Anda memahami dampak perubahan sebelum menyimpan revisi HPP ini.
                        </p>
                    </div>
                </div>

                <div class="space-y-4 px-6 py-5 text-xs text-slate-700">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Status Approval Saat Ini</span>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ ($approvalResetSummary['current_status'] ?? null) === \App\Models\Hpp::STATUS_APPROVED ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                {{ ($approvalResetSummary['current_status'] ?? null) === \App\Models\Hpp::STATUS_APPROVED ? 'Approved' : 'Proses Approval' }}
                            </span>
                        </div>
                        @if (($approvalResetSummary['signed_count'] ?? 0) > 0)
                            <p class="leading-relaxed text-slate-800">
                                <strong>{{ $approvalResetSummary['signed_count'] }} dari {{ $approvalResetSummary['step_count'] }} step</strong> sudah ditandatangani:
                                <span class="font-medium text-slate-900">{{ $approvalResetSummary['signed_labels'] }}</span>.
                            </p>
                        @else
                            <p class="leading-relaxed text-slate-800">
                                Proses approval sedang berjalan (<strong>{{ $approvalResetSummary['step_count'] }} step</strong>) dan belum ada tanda tangan yang masuk. Link approval aktif saat ini akan diperbarui.
                            </p>
                        @endif
                    </div>

                    <div
                        class="rounded-xl border px-4 py-3 leading-relaxed"
                        :class="pendingSubmitAction === 'draft' ? 'border-slate-200 bg-slate-50 text-slate-700' : 'border-amber-200 bg-amber-50 text-amber-900'"
                    >
                        <div class="font-semibold" x-text="pendingSubmitAction === 'draft' ? 'Dampak Tarik ke Draft (Update Draft):' : 'Dampak Simpan & Submit Ulang (Update & Submit):'"></div>
                        <p class="mt-1" x-show="pendingSubmitAction === 'submit'">
                            Semua tanda tangan lama akan dibatalkan, link approval lama hangus, dan email/link approval baru akan dikirim ulang mulai dari <strong>Step 1</strong>.
                        </p>
                        <p class="mt-1" x-show="pendingSubmitAction === 'draft'">
                            Semua tanda tangan lama akan dibatalkan, link approval lama hangus, dan HPP akan dikembalikan ke status <strong>Draft</strong> tanpa mengirim email approval.
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <label for="hpp_revision_reason_modal" class="text-[11px] font-semibold text-slate-700">
                                Alasan Revisi <span class="font-normal text-slate-400">(Opsional)</span>
                            </label>
                            <span class="text-[10px] text-slate-400" x-text="`${(revisionReason || '').length}/500`"></span>
                        </div>
                        <textarea
                            id="hpp_revision_reason_modal"
                            rows="3"
                            maxlength="500"
                            x-model="revisionReason"
                            placeholder="Contoh: Koreksi volume item material / penyesuaian harga satuan sesuai scope terbaru."
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"
                        ></textarea>
                        <p class="text-[10px] text-slate-500">Alasan ini akan dicatat pada riwayat audit rollback approval.</p>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                    <button
                        type="button"
                        @click="closeApprovalResetModal()"
                        :disabled="isSubmittingReset"
                        class="inline-flex items-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="confirmApprovalResetSubmit()"
                        :disabled="isSubmittingReset"
                        class="inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-semibold text-white shadow-sm transition disabled:cursor-not-allowed disabled:opacity-60"
                        :class="pendingSubmitAction === 'draft' ? 'bg-slate-700 hover:bg-slate-800' : 'bg-amber-600 hover:bg-amber-700'"
                    >
                        <span x-show="! isSubmittingReset" x-text="pendingSubmitAction === 'draft' ? 'Ya, Tarik ke Draft' : 'Ya, Simpan & Ulang Approval'"></span>
                        <span x-show="isSubmittingReset">Menyimpan...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>

<script>
    function hppForm(config) {
        return {
            orderOptions: config.orderOptions,
            outlineAgreementOptions: config.outlineAgreementOptions,
            kategoriOptions: config.kategoriOptions,
            areaOptions: config.areaOptions,
            areaKeysByLabel: config.areaKeysByLabel,
            insideAreaLabel: config.insideAreaLabel,
            specialAreaLabel: config.specialAreaLabel,
            bucketOptions: config.bucketOptions,
            flowMatrix: config.flowMatrix,
            selectedOrder: String(config.initialState.selectedOrder ?? ''),
            selectedOutlineAgreement: String(config.initialState.selectedOutlineAgreement ?? ''),
            kategoriPekerjaan: config.initialState.kategoriPekerjaan ?? 'Fabrikasi',
            areaPekerjaan: config.initialState.areaPekerjaan ?? 'Dalam',
            nilaiBucket: config.initialState.nilaiBucket ?? 'under',
            costCentre: config.initialState.costCentre ?? '',
            unitKerjaPengendali: '',
            periodeOutlineAgreement: config.initialState.periodeOutlineAgreement ?? '',
            namaPekerjaan: '',
            unitKerja: '',
            seksiPeminta: '',
            seksiPengendali: '',
            approvalFlow: [],
            approvalSignerPreview: config.initialState.approvalSignerPreview ?? {},
            canReorderApprovalFlow: Boolean(config.initialState.canReorderApprovalFlow ?? true),
            requiresApprovalReset: Boolean(config.requiresApprovalReset ?? false),
            showApprovalResetModal: false,
            pendingSubmitAction: 'submit',
            revisionReason: String(config.initialRevisionReason ?? ''),
            isSubmittingReset: false,
            specialAreaResetNotice: '',
            draggedApprovalIndex: null,
            init() {
                if (! this.selectedOrder && this.orderOptions.length > 0) {
                    this.selectedOrder = String(this.orderOptions[0].value);
                }

                if (! this.selectedOutlineAgreement && this.outlineAgreementOptions.length > 0) {
                    this.selectedOutlineAgreement = String(this.outlineAgreementOptions[0].value);
                }

                this.syncOrderFields();
                this.syncOutlineAgreementFields();
                this.syncApprovalFlow(config.initialState.approvalFlow ?? []);
                this.$watch('selectedOrder', () => this.syncOrderFields());
                this.$watch('selectedOutlineAgreement', () => this.syncOutlineAgreementFields());
                this.$watch('kategoriPekerjaan', () => {
                    if (this.canReorderApprovalFlow) {
                        this.resetApprovalFlow();
                    }
                });
                this.$watch('areaPekerjaan', () => {
                    if (this.canReorderApprovalFlow) {
                        this.resetApprovalFlow();
                    }
                });
                this.$watch('nilaiBucket', () => {
                    if (this.canReorderApprovalFlow) {
                        this.resetApprovalFlow();
                    }
                });
                this.refreshApprovalIcons();
            },
            get selectedOrderData() {
                return this.orderOptions.find((order) => String(order.value) === String(this.selectedOrder)) ?? {};
            },
            get selectedOutlineAgreementData() {
                return this.outlineAgreementOptions.find((agreement) => String(agreement.value) === String(this.selectedOutlineAgreement)) ?? {};
            },
            get specialAreaState() {
                return this.selectedOrderData.special_area ?? {};
            },
            get specialAreaAvailable() {
                return Boolean(this.selectedOrder && this.specialAreaState.available);
            },
            get specialAreaCanSubmit() {
                return Boolean(this.specialAreaAvailable && this.specialAreaState.can_submit);
            },
            get specialAreaMessage() {
                if (this.specialAreaResetNotice) {
                    return this.specialAreaResetNotice;
                }

                if (! this.selectedOrder) {
                    return 'Pilih Order Pekerjaan untuk memeriksa ketersediaan Area Khusus.';
                }

                return this.specialAreaState.reason ?? '';
            },
            isSpecialArea() {
                return this.areaPekerjaan === this.specialAreaLabel;
            },
            syncOrderFields() {
                this.specialAreaResetNotice = '';
                this.namaPekerjaan = this.selectedOrderData.nama_pekerjaan ?? '';
                this.unitKerja = this.selectedOrderData.unit_kerja ?? '';
                this.seksiPeminta = this.selectedOrderData.seksi ?? '';

                if (this.canReorderApprovalFlow && this.isSpecialArea() && ! this.specialAreaAvailable) {
                    this.areaPekerjaan = this.insideAreaLabel;
                    this.specialAreaResetNotice = 'Area Khusus tidak lagi valid untuk Order ini dan telah dikembalikan ke Dalam.';
                }

                if (this.canReorderApprovalFlow) {
                    this.resetApprovalFlow();
                }
            },
            syncOutlineAgreementFields() {
                this.unitKerjaPengendali = this.selectedOutlineAgreementData.unit_kerja_pengendali ?? '';
                this.seksiPengendali = this.selectedOutlineAgreementData.seksi_pengendali ?? '';
                this.periodeOutlineAgreement = this.selectedOutlineAgreementData.periode_outline_agreement ?? '';
            },
            get previewCase() {
                if (! this.kategoriPekerjaan || ! this.areaPekerjaan || ! this.nilaiBucket) {
                    return null;
                }

                const prefix = this.kategoriPekerjaan === 'Fabrikasi' ? 'FAB' : 'KONS';
                const areaKey = this.areaKeysByLabel?.[this.areaPekerjaan] ?? this.areaPekerjaan;
                const area = (this.isSpecialArea() ? 'Dalam' : areaKey).toUpperCase();
                const bucket = this.nilaiBucket === 'over' ? 'OVER250' : 'UNDER250';

                return `${prefix}-${area}-${bucket}`;
            },
            defaultApprovalFlow() {
                const areaKey = this.areaKeysByLabel?.[this.areaPekerjaan] ?? this.areaPekerjaan;
                const matrixAreaKey = this.isSpecialArea() ? 'Dalam' : areaKey;
                const flow = [...(this.flowMatrix?.[this.kategoriPekerjaan]?.[matrixAreaKey]?.[this.nilaiBucket] ?? [])];

                if (! this.isSpecialArea()) {
                    return flow;
                }

                const missingRoles = Array.isArray(this.specialAreaState.missing_roles)
                    ? this.specialAreaState.missing_roles
                    : [];

                return flow.filter((role) => ! missingRoles.includes(role));
            },
            approvalSignerName(step, index) {
                const byIndex = this.approvalSignerPreview?.by_index ?? {};
                const indexValue = byIndex?.[index] ?? byIndex?.[String(index)];

                if (! this.canReorderApprovalFlow && indexValue) {
                    return indexValue;
                }

                const role = String(step ?? '').trim();
                const orderMap = this.approvalSignerPreview?.orders?.[String(this.selectedOrder)] ?? {};
                const oaMap = this.approvalSignerPreview?.outline_agreements?.[String(this.selectedOutlineAgreement)] ?? {};
                const staticMap = this.approvalSignerPreview?.static ?? {};
                const specialRequesterMap = this.specialAreaState.requester_names ?? {};

                return (this.isSpecialArea() ? specialRequesterMap?.[role] : null)
                    || orderMap?.[role]
                    || oaMap?.[role]
                    || staticMap?.[role]
                    || '-';
            },
            syncApprovalFlow(candidate = []) {
                const defaultFlow = this.defaultApprovalFlow();
                const flow = Array.isArray(candidate)
                    ? candidate.map((step) => String(step ?? '').trim()).filter(Boolean)
                    : [];

                if (! this.canReorderApprovalFlow) {
                    this.approvalFlow = flow.length > 0 ? flow : defaultFlow;
                    this.refreshApprovalIcons();

                    return;
                }

                if (this.isSpecialArea()) {
                    this.approvalFlow = defaultFlow;
                    this.refreshApprovalIcons();

                    return;
                }

                this.approvalFlow = this.hasSameApprovalRoles(flow, defaultFlow) ? flow : defaultFlow;
                this.refreshApprovalIcons();
            },
            resetApprovalFlow() {
                if (! this.canReorderApprovalFlow) {
                    return;
                }

                this.approvalFlow = this.defaultApprovalFlow();
                this.refreshApprovalIcons();
            },
            hasSameApprovalRoles(left, right) {
                if (! Array.isArray(left) || ! Array.isArray(right) || left.length !== right.length) {
                    return false;
                }

                const counts = (items) => items.reduce((result, item) => {
                    result[item] = (result[item] ?? 0) + 1;

                    return result;
                }, {});

                const leftCounts = counts(left);
                const rightCounts = counts(right);

                return Object.keys(leftCounts).length === Object.keys(rightCounts).length
                    && Object.keys(leftCounts).every((key) => leftCounts[key] === rightCounts[key]);
            },
            isDefaultApprovalFlow() {
                const defaultFlow = this.defaultApprovalFlow();

                return this.approvalFlow.length === defaultFlow.length
                    && this.approvalFlow.every((step, index) => step === defaultFlow[index]);
            },
            canMoveApprovalStep(from, to) {
                if (! this.canReorderApprovalFlow || this.isSpecialArea()) {
                    return false;
                }

                if (to < 0 || to >= this.approvalFlow.length || from === to) {
                    return false;
                }

                const flow = [...this.approvalFlow];
                const [step] = flow.splice(from, 1);
                flow.splice(to, 0, step);

                return ! flow.includes('DIROPS') || flow[flow.length - 1] === 'DIROPS';
            },
            approvalFlowIsReorderable() {
                return this.canReorderApprovalFlow && ! this.isSpecialArea();
            },
            moveApprovalStep(from, to) {
                if (! this.canMoveApprovalStep(from, to)) {
                    return;
                }

                const flow = [...this.approvalFlow];
                const [step] = flow.splice(from, 1);
                flow.splice(to, 0, step);
                this.approvalFlow = flow;
                this.refreshApprovalIcons();
            },
            startApprovalDrag(index) {
                if (! this.approvalFlowIsReorderable()) {
                    return;
                }

                this.draggedApprovalIndex = index;
            },
            dropApprovalStep(index) {
                if (! this.canReorderApprovalFlow) {
                    this.draggedApprovalIndex = null;

                    return;
                }

                if (this.draggedApprovalIndex === null) {
                    return;
                }

                this.moveApprovalStep(this.draggedApprovalIndex, index);
                this.draggedApprovalIndex = null;
            },
            endApprovalDrag() {
                this.draggedApprovalIndex = null;
            },
            handleFormSubmit(event) {
                if (! this.requiresApprovalReset) {
                    return;
                }

                const confirmInput = document.getElementById('confirm_restart_approval');
                if (confirmInput && confirmInput.value === '1') {
                    return;
                }

                event.preventDefault();

                const submitterValue = event.submitter?.name === 'action' && event.submitter?.value
                    ? event.submitter.value
                    : 'submit';

                this.pendingSubmitAction = submitterValue === 'draft' ? 'draft' : 'submit';
                this.isSubmittingReset = false;
                this.showApprovalResetModal = true;
                this.refreshApprovalIcons();
            },
            closeApprovalResetModal() {
                if (this.isSubmittingReset) {
                    return;
                }

                this.showApprovalResetModal = false;
            },
            confirmApprovalResetSubmit() {
                if (this.isSubmittingReset) {
                    return;
                }

                this.isSubmittingReset = true;

                const confirmInput = document.getElementById('confirm_restart_approval');
                const reasonInput = document.getElementById('hpp_revision_reason');
                const pendingActionInput = document.getElementById('hpp_pending_action');

                if (confirmInput) {
                    confirmInput.value = '1';
                }

                if (reasonInput) {
                    reasonInput.value = String(this.revisionReason ?? '').trim();
                }

                if (pendingActionInput) {
                    pendingActionInput.disabled = false;
                    pendingActionInput.value = this.pendingSubmitAction || 'submit';
                }

                this.$refs.hppMainForm?.submit();
            },
            refreshApprovalIcons() {
                this.$nextTick(() => window.lucide?.createIcons());
            },
        };
    }

    document.addEventListener('DOMContentLoaded', () => {
        const container = document.getElementById('jenis-container');
        const tambahJenisBtn = document.getElementById('tambah-jenis-btn');
        const totalAllEl = document.getElementById('total_keseluruhan');
        const presetGroups = @js($itemGroupPresets);
        const contractCatalog = @js($contractCatalog);

        if (! container || ! tambahJenisBtn || ! totalAllEl) {
            return;
        }

        let jenisCounter = 0;

        tambahJenisBtn.addEventListener('click', () => addJenis(null));

        function normalizeKey(value) {
            return String(value ?? '').trim();
        }

        function uniqueValues(values) {
            return [...new Set(values.map(normalizeKey).filter(Boolean))];
        }

        function isDummyOption(value) {
            const normalized = normalizeKey(value).toLowerCase();

            return normalized === ''
                || normalized === 'tanpa sub jenis'
                || normalized === 'tanpa subjenis'
                || normalized === 'tanpa kategori';
        }

        function uniqueRealValues(values) {
            return uniqueValues(values).filter((value) => ! isDummyOption(value));
        }

        const jenisOptions = uniqueValues(contractCatalog.map((item) => item.jenis_item));

        function normalizeDecimalString(value) {
            const raw = String(value ?? '').trim();

            if (!raw) {
                return '0';
            }

            const cleaned = raw.replace(/[^0-9,.\-]/g, '');

            if (!cleaned || cleaned === '-' || cleaned === '.' || cleaned === ',') {
                return '0';
            }

            const isNegative = cleaned.startsWith('-');
            let unsigned = cleaned.replace(/-/g, '');

            if (!unsigned || unsigned === '.' || unsigned === ',') {
                return '0';
            }

            if (unsigned.includes(',') && unsigned.includes('.')) {
                unsigned = unsigned.lastIndexOf(',') > unsigned.lastIndexOf('.')
                    ? unsigned.replace(/\./g, '').replace(',', '.')
                    : unsigned.replace(/,/g, '');
            } else if (unsigned.includes(',')) {
                unsigned = (unsigned.match(/,/g) || []).length > 1
                    ? unsigned.replace(/,/g, '')
                    : unsigned.replace(',', '.');
            } else if ((unsigned.match(/\./g) || []).length > 1) {
                unsigned = unsigned.replace(/\./g, '');
            }

            const [rawInteger = '0', rawDecimal = ''] = unsigned.split('.', 2);
            const integer = rawInteger.replace(/^0+(?=\d)/, '') || '0';
            const decimal = rawDecimal.slice(0, 6).replace(/0+$/, '');

            if (integer === '0' && !decimal) {
                return '0';
            }

            return `${isNegative ? '-' : ''}${integer}${decimal ? `.${decimal}` : ''}`;
        }

        function normalizeCurrencyDecimal(value) {
            const normalized = normalizeDecimalString(value);

            if (! normalized.includes('.')) {
                return `${normalized}.00`;
            }

            const [integer = '0', decimal = ''] = normalized.split('.', 2);

            return `${integer}.${decimal.padEnd(2, '0').slice(0, 2)}`;
        }

        function parseDecimalParts(value) {
            const normalized = normalizeDecimalString(value);
            const isNegative = normalized.startsWith('-');
            const unsigned = isNegative ? normalized.slice(1) : normalized;
            const [integer = '0', decimal = ''] = unsigned.split('.', 2);

            return {
                negative: isNegative,
                digits: BigInt(`${integer}${decimal}` || '0'),
                scale: decimal.length,
            };
        }

        function roundScaledBigInt(value, currentScale, targetScale) {
            if (currentScale <= targetScale) {
                return value * (10n ** BigInt(targetScale - currentScale));
            }

            const diff = currentScale - targetScale;
            const factor = 10n ** BigInt(diff);
            const quotient = value / factor;
            const remainder = value % factor;
            const threshold = factor / 2n;

            return remainder >= threshold ? quotient + 1n : quotient;
        }

        function formatScaledBigInt(value, scale) {
            const negative = value < 0n;
            const absolute = negative ? -value : value;
            const digits = absolute.toString().padStart(scale + 1, '0');
            const integer = digits.slice(0, Math.max(1, digits.length - scale));
            const decimal = scale > 0 ? digits.slice(-scale) : '';

            return `${negative ? '-' : ''}${integer}${scale > 0 ? `.${decimal}` : ''}`;
        }

        function multiplyToCurrencyString(left, right) {
            const leftParts = parseDecimalParts(left);
            const rightParts = parseDecimalParts(right);
            const sign = leftParts.negative === rightParts.negative ? 1n : -1n;
            const product = leftParts.digits * rightParts.digits * sign;
            const scaled = roundScaledBigInt(product, leftParts.scale + rightParts.scale, 2);

            return formatScaledBigInt(scaled, 2);
        }

        function addCurrencyStrings(left, right) {
            const leftParts = parseDecimalParts(left);
            const rightParts = parseDecimalParts(right);
            const leftScaled = roundScaledBigInt(leftParts.negative ? -leftParts.digits : leftParts.digits, leftParts.scale, 2);
            const rightScaled = roundScaledBigInt(rightParts.negative ? -rightParts.digits : rightParts.digits, rightParts.scale, 2);

            return formatScaledBigInt(leftScaled + rightScaled, 2);
        }

        function formatCurrencyDisplay(value) {
            const normalized = normalizeDecimalString(value);
            const [integerRaw = '0', decimalRaw = '00'] = normalized.split('.', 2);
            const negative = integerRaw.startsWith('-');
            const integer = negative ? integerRaw.slice(1) : integerRaw;
            const formattedInteger = integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            const decimal = (decimalRaw || '').padEnd(2, '0').slice(0, 2);

            return `${negative ? '-' : ''}${formattedInteger},${decimal}`;
        }

        function getSubJenisOptions(jenisItem) {
            return uniqueRealValues(
                contractCatalog
                    .filter((item) => normalizeKey(item.jenis_item) === normalizeKey(jenisItem))
                    .map((item) => item.sub_jenis_item),
            );
        }

        function getKategoriOptions(jenisItem, subJenisItem, useSubJenis = true) {
            return uniqueRealValues(
                contractCatalog
                    .filter((item) =>
                        normalizeKey(item.jenis_item) === normalizeKey(jenisItem)
                        && (! useSubJenis || normalizeKey(item.sub_jenis_item) === normalizeKey(subJenisItem))
                    )
                    .map((item) => item.kategori_item),
            );
        }

        function getItemOptions(jenisItem, subJenisItem, kategoriItem, useSubJenis = true, useKategori = true) {
            return contractCatalog.filter((item) =>
                normalizeKey(item.jenis_item) === normalizeKey(jenisItem)
                && (! useSubJenis || normalizeKey(item.sub_jenis_item) === normalizeKey(subJenisItem))
                && (! useKategori || normalizeKey(item.kategori_item) === normalizeKey(kategoriItem))
            );
        }

        function searchableController(selectEl, searchPlaceholder) {
            if (! selectEl) {
                return null;
            }

            if (selectEl._hppSearchable) {
                return selectEl._hppSearchable;
            }

            const controller = {
                instance: null,
                init() {
                    if (! window.TomSelect) {
                        return this;
                    }

                    this.instance = selectEl.tomselect ?? new TomSelect(selectEl, {
                        create: false,
                        persist: false,
                        maxOptions: null,
                        placeholder: searchPlaceholder,
                        sortField: [{ field: '$order' }],
                        render: {
                            no_results() {
                                return '<div class="no-results px-3 py-2 text-slate-500">Tidak ada data</div>';
                            },
                        },
                    });

                    return this;
                },
                refresh() {
                    if (! window.TomSelect) {
                        return;
                    }

                    if (! selectEl.tomselect) {
                        this.init();

                        return;
                    }

                    this.instance = selectEl.tomselect;
                    this.instance.sync();
                    this.instance.refreshOptions(false);
                },
                clear() {
                    if (! selectEl.tomselect) {
                        return;
                    }

                    selectEl.tomselect.setTextboxValue('');
                    selectEl.tomselect.refreshOptions(false);
                },
                destroy() {
                    if (selectEl.tomselect) {
                        selectEl.tomselect.destroy();
                    }

                    this.instance = null;
                },
            };

            selectEl._hppSearchable = controller;

            return controller.init();
        }

        function destroySearchableSelect(selectEl) {
            selectEl?._hppSearchable?.destroy();
        }

        function refreshSearchableSelect(selectEl) {
            selectEl?._hppSearchable?.refresh();
        }

        function clearSearchableSelect(selectEl) {
            selectEl?._hppSearchable?.clear();
        }

        function syncSearchableDisabled(selectEl) {
            if (! selectEl?.tomselect) {
                return;
            }

            if (selectEl.disabled) {
                selectEl.tomselect.disable();
            } else {
                selectEl.tomselect.enable();
            }
        }

        function populateItemSelect(selectEl, options, placeholder, selectedValue = '', fallbackMeta = null) {
            const normalizedSelected = normalizeKey(selectedValue);
            destroySearchableSelect(selectEl);
            const fragment = document.createDocumentFragment();
            const firstOption = document.createElement('option');
            firstOption.value = '';
            firstOption.textContent = placeholder;
            fragment.appendChild(firstOption);

            const seen = new Set();

            options.forEach((option) => {
                const value = normalizeKey(option?.nama_item);

                if (! value || seen.has(value)) {
                    return;
                }

                seen.add(value);

                const optionEl = document.createElement('option');
                optionEl.value = value;
                optionEl.textContent = option?.nama_item ?? value;
                optionEl.dataset.satuan = option?.satuan ?? '';
                optionEl.dataset.hargaSatuan = normalizeCurrencyDecimal(option?.harga_satuan ?? '0');
                optionEl.selected = value === normalizedSelected;
                fragment.appendChild(optionEl);
            });

            if (normalizedSelected && ! seen.has(normalizedSelected)) {
                const fallbackOption = document.createElement('option');
                fallbackOption.value = normalizedSelected;
                fallbackOption.textContent = selectedValue;
                if (fallbackMeta) {
                    fallbackOption.dataset.satuan = fallbackMeta.satuan ?? '';
                    fallbackOption.dataset.hargaSatuan = normalizeCurrencyDecimal(fallbackMeta.hargaSatuan ?? '0');
                }
                fallbackOption.selected = true;
                fragment.appendChild(fallbackOption);
            }

            selectEl.innerHTML = '';
            selectEl.appendChild(fragment);
            refreshSearchableSelect(selectEl);
        }

        function populateSelect(selectEl, options, placeholder, selectedValue = '') {
            const normalizedSelected = normalizeKey(selectedValue);
            destroySearchableSelect(selectEl);
            const fragment = document.createDocumentFragment();
            const firstOption = document.createElement('option');
            firstOption.value = '';
            firstOption.textContent = placeholder;
            fragment.appendChild(firstOption);

            const normalizedOptions = [];
            const seen = new Set();

            options.forEach((option) => {
                const value = normalizeKey(typeof option === 'string' ? option : option?.value);
                const label = typeof option === 'string' ? option : (option?.label ?? option?.value ?? '');

                if (! value || seen.has(value)) {
                    return;
                }

                seen.add(value);
                normalizedOptions.push({ value, label });
            });

            if (normalizedSelected && ! seen.has(normalizedSelected)) {
                normalizedOptions.unshift({ value: normalizedSelected, label: selectedValue });
            }

            normalizedOptions.forEach((option) => {
                const optionEl = document.createElement('option');
                optionEl.value = option.value;
                optionEl.textContent = option.label;
                optionEl.selected = normalizeKey(option.value) === normalizedSelected;
                fragment.appendChild(optionEl);
            });

            selectEl.innerHTML = '';
            selectEl.appendChild(fragment);
            refreshSearchableSelect(selectEl);
        }

        function addJenis(preset = null) {
            const g = jenisCounter++;
            const wrap = document.createElement('div');
            wrap.className = 'jenis-block rounded-2xl border border-slate-200 bg-slate-50 p-4 shadow-sm';
            const titleVal = preset?.title ?? (jenisOptions[0] ?? '');

            wrap.innerHTML = `
                <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-500">Jenis Item</div>
                    </div>
                    <button type="button" class="hapus-jenis inline-flex w-full items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm font-bold text-rose-600 transition hover:bg-rose-100 sm:w-auto">
                        Hapus Jenis
                    </button>
                </div>

                <select name="jenis_label_visible[${g}]" class="jenis-label mb-3 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-[13px] text-slate-700"></select>

                <div class="items-container space-y-3" data-g="${g}"></div>

                <div class="mt-4 flex justify-end">
                        <button type="button" class="tambah-item inline-flex w-full items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-bold text-emerald-700 transition hover:bg-emerald-100 sm:w-auto">
                            Tambah Item
                        </button>
                </div>

                <div class="mt-3 text-right text-[13px] text-slate-700">
                    <span>Subtotal: </span>
                    <span class="subtotal font-semibold text-blue-600" data-raw="0">0</span>
                </div>
            `;

            container.appendChild(wrap);

            const itemsContainer = wrap.querySelector('.items-container');
            const subtotalEl = wrap.querySelector('.subtotal');
            const jenisLabelEl = wrap.querySelector('.jenis-label');

            populateSelect(
                jenisLabelEl,
                jenisOptions,
                jenisOptions.length > 0 ? 'Pilih jenis item' : 'Belum ada jenis item master',
                titleVal,
            );

            wrap.querySelector('.tambah-item').addEventListener('click', () => {
                addItem(itemsContainer, subtotalEl, g, null);
            });

            wrap.querySelector('.hapus-jenis').addEventListener('click', () => {
                wrap.remove();
                updateGrandTotal();
            });

            jenisLabelEl.addEventListener('change', () => {
                itemsContainer.querySelectorAll('.uraian-item').forEach((itemEl) => {
                    if (typeof itemEl.refreshContractOptions === 'function') {
                        itemEl.refreshContractOptions(true);
                    }
                });
            });

            if (preset?.items && Array.isArray(preset.items) && preset.items.length > 0) {
                preset.items.forEach((item) => addItem(itemsContainer, subtotalEl, g, item));
            } else {
                addItem(itemsContainer, subtotalEl, g, null);
            }

            recalcSubtotal(itemsContainer, subtotalEl);
        }

        function addItem(list, subtotalEl, gIndex, data = null) {
            const item = document.createElement('div');
            item.className = 'uraian-item rounded-2xl border border-slate-200 bg-white p-4 shadow-sm';
            let initialSubJenis = data?.sub_jenis_item ?? '';
            let initialKategori = data?.kategori_item ?? '';
            let initialNamaItem = data?.nama_item ?? '';

            item.innerHTML = `
                <div class="mb-3 flex justify-end">
                    <button type="button" class="remove-item inline-flex w-full items-center justify-center rounded-lg bg-rose-50 px-3 py-2 text-[12px] font-semibold text-rose-600 transition hover:bg-rose-100 hover:text-rose-700 sm:w-auto">
                        Hapus Item
                    </button>
                </div>

                <div class="mb-3 grid gap-3 md:grid-cols-2">
                    <div class="sub-jenis-field">
                        <label class="mb-1 block text-[11px] font-medium text-slate-600">Sub Jenis Item</label>
                        <select name="sub_jenis_item[${gIndex}][]" class="sub-jenis-item w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-[12px] text-slate-700"></select>
                    </div>
                    <div class="kategori-field">
                        <label class="mb-1 block text-[11px] font-medium text-slate-600">Kategori Item</label>
                        <select name="kategori_item[${gIndex}][]" class="kategori-item w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-[12px] text-slate-700"></select>
                    </div>
                </div>

                <div class="mb-3 grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-slate-600">Nama Item</label>
                        <select name="nama_item[${gIndex}][]" class="nama-item w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-[12px] text-slate-700"></select>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-slate-600">Ukuran & Quantity</label>
                        <input type="text" name="jumlah_item[${gIndex}][]" value="${escapeAttr(data?.jumlah_item ?? '')}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-[12px] text-slate-700" placeholder="Ukuran & Quantity">
                    </div>
                </div>

                <div class="mb-3 grid gap-3 lg:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-slate-600">Qty</label>
                        <input type="number" name="qty[${gIndex}][]" value="${escapeAttr(data?.qty ?? '')}" min="0" step="0.01" class="qty w-full rounded-xl border border-slate-300 px-3 py-2.5 text-[12px] text-slate-700" placeholder="Total (Berat/Jmlh Jam/Luasan)">
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-slate-600">Satuan</label>
                        <input type="text" name="satuan[${gIndex}][]" value="${escapeAttr(data?.satuan ?? '')}" class="satuan w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 text-[12px] text-slate-700" placeholder="Satuan" readonly>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-slate-600">Harga Satuan</label>
                        <input type="text" name="harga_satuan[${gIndex}][]" value="${escapeAttr(data?.harga_satuan ?? '')}" class="harga-satuan w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 text-[12px] text-slate-700" placeholder="Harga satuan" readonly>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-slate-600">Harga Total</label>
                        <input type="text" name="harga_total[${gIndex}][]" value="${escapeAttr(data?.harga_total ?? '')}" class="harga-total w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 text-[12px] font-semibold text-slate-700" placeholder="Harga total" readonly>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-[11px] font-medium text-slate-600">Keterangan</label>
                    <input type="text" name="keterangan[${gIndex}][]" value="${escapeAttr(data?.keterangan ?? '')}" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-[12px] text-slate-700" placeholder="Keterangan (opsional)">
                </div>
            `;

            list.appendChild(item);

            const jenisLabelEl = list.closest('.jenis-block').querySelector('.jenis-label');
            const subJenisField = item.querySelector('.sub-jenis-field');
            const kategoriField = item.querySelector('.kategori-field');
            const subJenisEl = item.querySelector('.sub-jenis-item');
            const kategoriEl = item.querySelector('.kategori-item');
            const namaItemEl = item.querySelector('.nama-item');
            const qtyEl = item.querySelector('.qty');
            const satuanEl = item.querySelector('.satuan');
            const hsEl = item.querySelector('.harga-satuan');
            const htEl = item.querySelector('.harga-total');

            searchableController(subJenisEl, 'Cari sub jenis item...');
            searchableController(kategoriEl, 'Cari kategori item...');
            searchableController(namaItemEl, 'Cari nama item...');

            function recompute() {
                htEl.value = multiplyToCurrencyString(qtyEl.value, hsEl.value);
                htEl.setAttribute('value', htEl.value);
                recalcSubtotal(list, subtotalEl);
            }

            function syncSubJenis(reset = false) {
                const selectedValue = reset ? '' : (initialSubJenis || subJenisEl.value);
                const options = getSubJenisOptions(jenisLabelEl.value).map((value) => ({ value, label: value }));
                const shouldShow = options.length > 0 || ! isDummyOption(selectedValue);

                populateSelect(
                    subJenisEl,
                    options,
                    'Pilih sub jenis item',
                    selectedValue,
                );
                clearSearchableSelect(subJenisEl);

                subJenisField.classList.toggle('hidden', ! shouldShow);
                if (! shouldShow) {
                    subJenisEl.value = '';
                    clearSearchableSelect(subJenisEl);
                }

                initialSubJenis = '';
            }

            function syncKategori(reset = false) {
                const selectedValue = reset ? '' : (initialKategori || kategoriEl.value);
                const useSubJenis = ! subJenisField.classList.contains('hidden');
                const options = getKategoriOptions(jenisLabelEl.value, subJenisEl.value, useSubJenis).map((value) => ({ value, label: value }));
                const shouldShow = options.length > 0 || ! isDummyOption(selectedValue);

                populateSelect(
                    kategoriEl,
                    options,
                    'Pilih kategori item',
                    selectedValue,
                );
                clearSearchableSelect(kategoriEl);

                kategoriField.classList.toggle('hidden', ! shouldShow);
                if (! shouldShow) {
                    kategoriEl.value = '';
                    clearSearchableSelect(kategoriEl);
                }

                initialKategori = '';
            }

            function syncNamaItem(reset = false) {
                const selectedValue = reset ? '' : (initialNamaItem || namaItemEl.value);
                const options = getItemOptions(
                    jenisLabelEl.value,
                    subJenisEl.value,
                    kategoriEl.value,
                    ! subJenisField.classList.contains('hidden'),
                    ! kategoriField.classList.contains('hidden'),
                );

                populateItemSelect(
                    namaItemEl,
                    options,
                    options.length > 0 ? 'Pilih nama item' : 'Tidak ada item tersedia',
                    selectedValue,
                    ! reset && data && normalizeKey(data?.nama_item ?? '') === normalizeKey(selectedValue)
                        ? { satuan: data?.satuan ?? '', hargaSatuan: data?.harga_satuan ?? '0' }
                        : null,
                );
                clearSearchableSelect(namaItemEl);

                namaItemEl.disabled = options.length === 0;
                syncSearchableDisabled(namaItemEl);
                if (options.length === 0) {
                    namaItemEl.value = '';
                }

                initialNamaItem = '';
            }

            function syncItemMeta() {
                const selectedOption = namaItemEl.selectedOptions?.[0];
                const hargaSatuan = selectedOption?.dataset?.hargaSatuan ?? '';
                const satuan = selectedOption?.dataset?.satuan ?? '';

                if (! selectedOption || normalizeKey(namaItemEl.value) === '') {
                    satuanEl.value = '';
                    hsEl.value = '';
                    hsEl.setAttribute('value', '');
                    recompute();

                    return;
                }

                satuanEl.value = satuan;
                hsEl.value = hargaSatuan;
                hsEl.setAttribute('value', hsEl.value);
                recompute();
            }

            qtyEl.addEventListener('input', recompute);
            namaItemEl.addEventListener('change', syncItemMeta);
            subJenisEl.addEventListener('change', () => {
                initialKategori = '';
                initialNamaItem = '';
                syncKategori(true);
                syncNamaItem(true);
                syncItemMeta();
            });
            kategoriEl.addEventListener('change', () => {
                initialNamaItem = '';
                syncNamaItem(true);
                syncItemMeta();
            });

            item.querySelector('.remove-item').addEventListener('click', () => {
                item.remove();
                recalcSubtotal(list, subtotalEl);
            });

            item.refreshContractOptions = (reset = false) => {
                if (reset) {
                    initialSubJenis = '';
                    initialKategori = '';
                    initialNamaItem = '';
                }

                syncSubJenis(reset);
                syncKategori(reset);
                syncNamaItem(reset);
                syncItemMeta();
            };

            item.refreshContractOptions();
        }

        function recalcSubtotal(list, subtotalEl) {
            let subtotal = '0.00';

            list.querySelectorAll('.harga-total').forEach((ht) => {
                subtotal = addCurrencyStrings(subtotal, ht.value || '0');
            });

            subtotalEl.dataset.raw = subtotal;
            subtotalEl.textContent = formatCurrencyDisplay(subtotal);

            updateGrandTotal();
        }

        function updateGrandTotal() {
            let grand = '0.00';

            document.querySelectorAll('.subtotal').forEach((subtotal) => {
                grand = addCurrencyStrings(grand, subtotal.dataset.raw || '0');
            });

            totalAllEl.value = formatCurrencyDisplay(grand);

            const grandParts = parseDecimalParts(grand);
            const grandCents = roundScaledBigInt(
                grandParts.negative ? -grandParts.digits : grandParts.digits,
                grandParts.scale,
                2,
            );

            window.dispatchEvent(new CustomEvent('hpp-total-updated', {
                detail: {
                    bucket: grandCents > 25000000000n ? 'over' : 'under',
                },
            }));
        }

        function escapeAttr(value) {
            if (value == null) return '';
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }

        if (Array.isArray(presetGroups) && presetGroups.length > 0) {
            presetGroups.forEach((group) => addJenis(group));
        } else {
            addJenis();
        }
    });
</script>
