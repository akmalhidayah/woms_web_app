@php
    $contractYearList = collect($contractYears ?? [])
        ->map(static fn ($y): string => (string) $y)
        ->unique()
        ->values()
        ->all();
    $defaultContractYearValue = (string) ($defaultContractYear ?? ($contractYearList[0] ?? now()->year));
    if ($defaultContractYearValue !== '' && ! in_array($defaultContractYearValue, $contractYearList, true)) {
        array_unshift($contractYearList, $defaultContractYearValue);
    }

    $materialContractList = collect($materialContracts ?? [])->map(static fn ($c): array => [
        'id' => (string) $c->id,
        'tahun' => (string) $c->tahun,
        'jenis_item' => (string) $c->jenis_item,
        'sub_jenis_item' => (string) ($c->sub_jenis_item ?? ''),
        'kategori_item' => (string) ($c->kategori_item ?? ''),
        'nama_item' => (string) $c->nama_item,
        'satuan' => (string) ($c->satuan ?: 'Kg'),
        'harga_satuan' => (float) $c->harga_satuan,
    ])->values()->all();

    $serviceContractList = collect($serviceContracts ?? [])->map(static fn ($c): array => [
        'id' => (string) $c->id,
        'tahun' => (string) $c->tahun,
        'jenis_item' => (string) $c->jenis_item,
        'sub_jenis_item' => (string) ($c->sub_jenis_item ?? ''),
        'kategori_item' => (string) ($c->kategori_item ?? ''),
        'nama_item' => (string) $c->nama_item,
        'satuan' => (string) ($c->satuan ?: 'Kg'),
        'harga_satuan' => (float) $c->harga_satuan,
    ])->values()->all();

    $prefillScrapOrder = session('prefill_scrap_order');
    $densityPresetList = $densityPresets ?? \App\Services\WorkshopEfficiency\ScrapWeightCalculator::densityPresets();
    $profileGroupCatalog = $standardProfileGroups ?? \App\Services\WorkshopEfficiency\ScrapWeightCalculator::standardProfileGroups();
    $defaultScrapDate = (isset($month, $year) && (int) $month > 0)
        ? sprintf('%04d-%02d-%02d', (int) $year, (int) $month, min((int) now()->day, 28))
        : now()->format('Y-m-d');
    $isEfficiencyScrapOld = old('form_context') === 'efficiency_scrap';
    $oldScrapInput = $isEfficiencyScrapOld ? [
        'tanggal' => (string) old('tanggal', now()->format('Y-m-d')),
        'order_id' => (string) old('order_id', ''),
        'nomor_order' => (string) old('nomor_order', ''),
        'tipe_order' => (string) old('tipe_order', 'bengkel'),
        'sumber_material' => (string) old('sumber_material', 'material_bekas'),
        'nama_pekerjaan' => (string) old('nama_pekerjaan', ''),
        'unit_kerja' => (string) old('unit_kerja', ''),
        'seksi' => (string) old('seksi', ''),
        'contract_year' => (string) old('contract_year', $defaultContractYearValue),
        'material_contract_id' => (string) old('material_contract_id', ''),
        'service_contract_id' => (string) old('service_contract_id', ''),
        'nama_material_bekas' => (string) old('nama_material_bekas', ''),
        'bentuk_material' => (string) old('bentuk_material', 'plat'),
        'profile_group' => (string) old('profile_group', 'besi_siku'),
        'profile_code' => (string) old('profile_code', ''),
        'panjang_mm' => old('panjang_mm', ''),
        'lebar_mm' => old('lebar_mm', ''),
        'tebal_mm' => old('tebal_mm', ''),
        'diameter_luar_mm' => old('diameter_luar_mm', ''),
        'diameter_mm' => old('diameter_mm', ''),
        'qty' => old('qty', 1),
        'density' => old('density', 7.85),
        'berat_kg' => old('berat_kg', ''),
        'catatan' => (string) old('catatan', ''),
        '_return_url' => (string) old('_return_url', ''),
    ] : null;
@endphp

@once
    <style>
        /* Shared Anti-Crushing Rules for Scrap Calculator Modal across Admin Compact Pages */
        .admin-compact .efficiency-modal-backdrop {
            padding: 1rem !important;
        }
        @media (min-width: 640px) {
            .admin-compact .efficiency-modal-backdrop {
                padding: 1.5rem !important;
            }
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal {
            border-radius: 1rem !important;
            font-size: 0.875rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-modal-header {
            padding: 1.15rem 1.5rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-modal-body {
            padding: 1.5rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-modal-section {
            padding: 1.25rem !important;
            border-radius: 0.875rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-modal-footer {
            padding: 1rem 1.5rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-summary-bar {
            padding: 0.9rem 1.2rem !important;
            border-radius: 0.75rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal input:not([type="checkbox"]):not([type="radio"]),
        .admin-compact .efficiency-modal-backdrop .efficiency-modal select,
        .admin-compact .efficiency-modal-backdrop .efficiency-modal textarea {
            font-size: 0.875rem !important;
            line-height: 1.35rem !important;
            padding: 0.625rem 0.875rem !important;
            border-radius: 0.5rem !important;
            min-height: 2.65rem;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal select {
            padding-right: 2.25rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal textarea {
            min-height: 4.75rem;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-btn {
            padding: 0.625rem 1.2rem !important;
            font-size: 0.85rem !important;
            line-height: 1.25rem !important;
            border-radius: 0.5rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-pill {
            padding: 0.45rem 0.9rem !important;
            font-size: 0.78rem !important;
            line-height: 1.15rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-close-btn {
            padding: 0 !important;
            width: 2.25rem !important;
            height: 2.25rem !important;
        }
    </style>
@endonce

<div
    x-data="{
        modalOpen: false,
        editMode: false,
        isLegacyRecord: false,
        originalRefId: '',
        originalMaterialContractId: '',
        originalServiceContractId: '',
        originalMaterialNameSnapshot: '',
        originalServiceNameSnapshot: '',
        snapshotPrices: null,
        refreshPriceSnapshot: false,
        contractValidationError: '',
        returnUrl: '',
        orderContextInfo: null,
        formAction: @js(route('admin.efficiency.scrap.store')),
        contractYears: @js($contractYearList),
        defaultContractYear: @js($defaultContractYearValue),
        materialContracts: @js($materialContractList),
        serviceContracts: @js($serviceContractList),
        densityPresets: @js($densityPresetList),
        selectedDensityKey: 'mild_steel',
        profileGroups: @js($profileGroupCatalog),
        orderSearchUrl: @js(route('admin.efficiency.orders.search')),
        orderQuery: '',
        orderResults: [],
        orderLoading: false,
        orderDropdownOpen: false,
        form: {
            tanggal: @js($defaultScrapDate),
            order_id: '',
            nomor_order: '',
            tipe_order: 'bengkel',
            sumber_material: 'material_bekas',
            nama_pekerjaan: '',
            unit_kerja: '',
            seksi: '',
            contract_year: @js($defaultContractYearValue),
            material_contract_id: '',
            service_contract_id: '',
            nama_material_bekas: '',
            bentuk_material: 'plat',
            profile_group: 'besi_siku',
            profile_code: 'SIKU_50',
            panjang_mm: '',
            lebar_mm: '',
            tebal_mm: '',
            diameter_luar_mm: '',
            diameter_mm: '',
            qty: 1,
            density: 7.85,
            berat_kg: '',
            catatan: '',
        },
        init() {
            window.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && this.modalOpen) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    this.closeModal();
                }
            }, true);

            const oldInput = @js($oldScrapInput);
            if (oldInput && typeof oldInput === 'object') {
                this.openWithOldInput(oldInput);
                return;
            }

            const prefill = @js($prefillScrapOrder);
            if (prefill && typeof prefill === 'object') {
                this.openCreateWithPrefill(prefill);
                return;
            }

            if (@js(request()->boolean('open_create'))) {
                this.openCreate();
            }
        },
        closeModal() {
            this.modalOpen = false;
            this.orderDropdownOpen = false;
            this.contractValidationError = '';
        },
        availableContractYears() {
            const years = [...this.contractYears];
            if (this.form.contract_year && !years.includes(String(this.form.contract_year))) {
                years.unshift(String(this.form.contract_year));
            }
            return years;
        },
        filteredMaterialContracts() {
            const year = String(this.form.contract_year || '');
            return year
                ? this.materialContracts.filter((c) => String(c.tahun) === year)
                : this.materialContracts;
        },
        filteredServiceContracts() {
            const year = String(this.form.contract_year || '');
            return year
                ? this.serviceContracts.filter((c) => String(c.tahun) === year)
                : this.serviceContracts;
        },
        filteredServiceContractGroups() {
            const groups = [];
            const map = {};
            for (const item of this.filteredServiceContracts()) {
                const label = (item.sub_jenis_item || '').trim() || (item.jenis_item || '').trim() || 'Jasa Lainnya';
                if (!map[label]) {
                    map[label] = { label, items: [] };
                    groups.push(map[label]);
                }
                map[label].items.push(item);
            }
            return groups;
        },
        findMaterialContract(id) {
            if (!id) return null;
            return this.materialContracts.find((c) => String(c.id) === String(id)) || null;
        },
        findServiceContract(id) {
            if (!id) return null;
            return this.serviceContracts.find((c) => String(c.id) === String(id)) || null;
        },
        formatContractOption(item) {
            if (!item) return '';
            return `${item.nama_item} — ${this.formatRupiah(item.harga_satuan)} / ${item.satuan || 'Kg'}`;
        },
        onChangeContractYear() {
            const matStillValid = this.filteredMaterialContracts().some((c) => String(c.id) === String(this.form.material_contract_id));
            if (!matStillValid) {
                this.form.material_contract_id = '';
            }
            const svcStillValid = this.filteredServiceContracts().some((c) => String(c.id) === String(this.form.service_contract_id));
            if (!svcStillValid) {
                this.form.service_contract_id = '';
            }
            this.contractValidationError = '';
        },
        onChangeTipeOrder() {
            if (this.form.tipe_order === 'jasa') {
                this.form.service_contract_id = '';
            }
            this.contractValidationError = '';
        },
        defaultProfileCodeForGroup(groupKey) {
            const grp = this.profileGroups[groupKey];
            if (!grp || !grp.items) return '';
            const keys = Object.keys(grp.items);
            return keys.length ? keys[0] : '';
        },
        onChangeProfileGroup() {
            this.form.profile_code = this.defaultProfileCodeForGroup(this.form.profile_group);
            const grp = this.profileGroups[this.form.profile_group];
            if (grp && !this.form.panjang_mm) {
                this.form.panjang_mm = grp.default_length_mm || 6000;
            }
        },
        applyProfileNameToMaterial() {
            const grp = this.profileGroups[this.form.profile_group];
            const item = grp && grp.items ? grp.items[this.form.profile_code] : null;
            if (item && item.label) {
                this.form.nama_material_bekas = item.label.replace(/\s*\([^)]*\)\s*$/, '');
            }
        },
        resetEditTracking() {
            this.editMode = false;
            this.isLegacyRecord = false;
            this.originalRefId = '';
            this.originalMaterialContractId = '';
            this.originalServiceContractId = '';
            this.originalMaterialNameSnapshot = '';
            this.originalServiceNameSnapshot = '';
            this.snapshotPrices = null;
            this.refreshPriceSnapshot = false;
            this.contractValidationError = '';
        },
        openCreate() {
            this.resetEditTracking();
            this.returnUrl = '';
            this.orderContextInfo = null;
            this.formAction = @js(route('admin.efficiency.scrap.store'));
            this.orderQuery = '';
            this.orderResults = [];
            this.orderDropdownOpen = false;
            this.selectedDensityKey = 'mild_steel';
            this.form = {
                tanggal: @js(now()->format('Y-m-d')),
                order_id: '',
                nomor_order: '',
                tipe_order: 'bengkel',
                sumber_material: 'material_bekas',
                nama_pekerjaan: '',
                unit_kerja: '',
                seksi: '',
                contract_year: this.defaultContractYear,
                material_contract_id: '',
                service_contract_id: '',
                nama_material_bekas: '',
                bentuk_material: 'plat',
                profile_group: 'besi_siku',
                profile_code: 'SIKU_50',
                panjang_mm: '',
                lebar_mm: '',
                tebal_mm: '',
                diameter_luar_mm: '',
                diameter_mm: '',
                qty: 1,
                density: 7.85,
                berat_kg: '',
                catatan: '',
            };
            this.modalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        openFromOrder(payload) {
            if (!payload || typeof payload !== 'object') {
                this.openCreate();
                return;
            }
            this.openCreate();
            this.form.order_id = payload.order_id ? String(payload.order_id) : '';
            this.form.nomor_order = payload.nomor_order || '';
            this.form.nama_pekerjaan = payload.nama_pekerjaan || '';
            this.form.unit_kerja = payload.unit_kerja || '';
            this.form.seksi = payload.seksi || '';
            this.form.tipe_order = payload.tipe_order || 'bengkel';
            this.returnUrl = payload.return_url || '';
            if (payload.nomor_order || payload.nama_pekerjaan) {
                this.orderQuery = [payload.nomor_order, payload.nama_pekerjaan].filter(Boolean).join(' — ');
            }
            const existingCount = Number(payload.existing_count) || 0;
            this.orderContextInfo = existingCount > 0 ? {
                existing_count: existingCount,
                existing_total_kg: Number(payload.existing_total_kg) || 0,
                efficiency_url: payload.efficiency_url || '',
            } : null;
        },
        openCreateWithPrefill(prefill) {
            this.openCreate();
            const grp = prefill.profile_group || 'besi_siku';
            const matId = prefill.material_contract_id ? String(prefill.material_contract_id) : '';
            const svcId = prefill.service_contract_id ? String(prefill.service_contract_id) : '';
            const resolvedYear = prefill.contract_year
                || this.findMaterialContract(matId)?.tahun
                || this.findServiceContract(svcId)?.tahun
                || this.defaultContractYear;

            this.form.tanggal = prefill.tanggal || this.form.tanggal;
            this.form.order_id = prefill.order_id ? String(prefill.order_id) : '';
            this.form.nomor_order = prefill.nomor_order || '';
            this.form.tipe_order = prefill.tipe_order || 'bengkel';
            this.form.sumber_material = prefill.sumber_material || 'material_bekas';
            this.form.nama_pekerjaan = prefill.nama_pekerjaan || '';
            this.form.unit_kerja = prefill.unit_kerja || '';
            this.form.seksi = prefill.seksi || '';
            this.form.contract_year = String(resolvedYear);
            this.form.bentuk_material = prefill.bentuk_material || 'plat';
            this.form.profile_group = grp;
            this.form.profile_code = this.defaultProfileCodeForGroup(grp);
            this.form.density = prefill.density || 7.85;
            this.returnUrl = prefill.return_url || '';
            const existingCount = Number(prefill.existing_count) || 0;
            this.orderContextInfo = existingCount > 0 ? {
                existing_count: existingCount,
                existing_total_kg: Number(prefill.existing_total_kg) || 0,
                efficiency_url: prefill.efficiency_url || '',
            } : null;
            this.selectedDensityKey = '';
            this.syncDensityKeyFromValue(this.form.density);
            if (prefill.nomor_order || prefill.nama_pekerjaan) {
                this.orderQuery = [prefill.nomor_order, prefill.nama_pekerjaan].filter(Boolean).join(' — ');
            }
            this.$nextTick(() => {
                this.form.material_contract_id = matId;
                this.form.service_contract_id = this.form.tipe_order === 'bengkel' ? svcId : '';
            });
        },
        openWithOldInput(oldInput) {
            this.openCreate();
            const grp = oldInput.profile_group || 'besi_siku';
            const matId = oldInput.material_contract_id ? String(oldInput.material_contract_id) : '';
            const svcId = oldInput.service_contract_id ? String(oldInput.service_contract_id) : '';
            const resolvedYear = oldInput.contract_year
                || this.findMaterialContract(matId)?.tahun
                || this.findServiceContract(svcId)?.tahun
                || this.defaultContractYear;

            this.form.tanggal = oldInput.tanggal || this.form.tanggal;
            this.form.order_id = oldInput.order_id ? String(oldInput.order_id) : '';
            this.form.nomor_order = oldInput.nomor_order || '';
            this.form.tipe_order = oldInput.tipe_order || 'bengkel';
            this.form.sumber_material = oldInput.sumber_material || 'material_bekas';
            this.form.nama_pekerjaan = oldInput.nama_pekerjaan || '';
            this.form.unit_kerja = oldInput.unit_kerja || '';
            this.form.seksi = oldInput.seksi || '';
            this.form.contract_year = String(resolvedYear);
            this.form.nama_material_bekas = oldInput.nama_material_bekas || '';
            this.form.bentuk_material = oldInput.bentuk_material || 'plat';
            this.form.profile_group = grp;
            this.form.profile_code = oldInput.profile_code || this.defaultProfileCodeForGroup(grp);
            this.form.panjang_mm = oldInput.panjang_mm ?? '';
            this.form.lebar_mm = oldInput.lebar_mm ?? '';
            this.form.tebal_mm = oldInput.tebal_mm ?? '';
            this.form.diameter_luar_mm = oldInput.diameter_luar_mm ?? '';
            this.form.diameter_mm = oldInput.diameter_mm ?? '';
            this.form.qty = oldInput.qty ?? 1;
            this.form.density = oldInput.density ?? 7.85;
            this.form.berat_kg = oldInput.berat_kg ?? '';
            this.form.catatan = oldInput.catatan || '';
            this.returnUrl = oldInput._return_url || '';
            this.selectedDensityKey = '';
            this.syncDensityKeyFromValue(this.form.density);
            if (oldInput.nomor_order || oldInput.nama_pekerjaan) {
                this.orderQuery = [oldInput.nomor_order, oldInput.nama_pekerjaan].filter(Boolean).join(' — ');
            }
            this.$nextTick(() => {
                this.form.material_contract_id = matId;
                this.form.service_contract_id = this.form.tipe_order === 'bengkel' ? svcId : '';
            });
        },
        openEdit(item, updateUrl) {
            if (!item || !updateUrl) return;
            this.resetEditTracking();
            this.editMode = true;
            this.formAction = updateUrl;
            this.returnUrl = '';
            this.orderContextInfo = null;

            const matId = item.material_contract_id ? String(item.material_contract_id) : '';
            const svcId = item.service_contract_id ? String(item.service_contract_id) : '';
            const matSnapName = item.material_contract_name_snapshot || '';
            const svcSnapName = item.service_contract_name_snapshot || '';

            this.originalRefId = item.reference_price_id ? String(item.reference_price_id) : '';
            this.originalMaterialContractId = matId;
            this.originalServiceContractId = svcId;
            this.originalMaterialNameSnapshot = matSnapName;
            this.originalServiceNameSnapshot = svcSnapName;
            this.isLegacyRecord = !matId && !svcId && !matSnapName && !svcSnapName;
            this.snapshotPrices = {
                harga_material: Number(item.snapshot_harga_material) || 0,
                harga_consumable: Number(item.snapshot_harga_consumable) || 0,
                harga_upah: Number(item.snapshot_harga_upah) || 0,
                kode: item.kode_harga_snapshot || 'MANUAL',
            };
            this.refreshPriceSnapshot = false;

            const resolvedYear = item.contract_year_snapshot
                || this.findMaterialContract(matId)?.tahun
                || this.findServiceContract(svcId)?.tahun
                || this.defaultContractYear;

            this.orderQuery = item.nomor_order || '';
            this.orderResults = [];
            this.orderDropdownOpen = false;
            const dim = item.dimensi_json || {};
            const pGroup = dim.profile_group || 'besi_siku';
            const pCode = dim.profile_code || this.defaultProfileCodeForGroup(pGroup);
            this.form = {
                tanggal: item.tanggal || '',
                order_id: item.order_id ? String(item.order_id) : '',
                nomor_order: item.nomor_order || '',
                tipe_order: item.tipe_order || 'bengkel',
                sumber_material: item.sumber_material || 'material_bekas',
                nama_pekerjaan: item.nama_pekerjaan || '',
                unit_kerja: item.unit_kerja || '',
                seksi: item.seksi || '',
                contract_year: String(resolvedYear),
                material_contract_id: '',
                service_contract_id: '',
                nama_material_bekas: item.nama_material_bekas || '',
                bentuk_material: item.bentuk_material || 'manual',
                profile_group: pGroup,
                profile_code: pCode,
                panjang_mm: dim.panjang_mm ?? '',
                lebar_mm: dim.lebar_mm ?? '',
                tebal_mm: dim.tebal_mm ?? '',
                diameter_luar_mm: dim.diameter_luar_mm ?? '',
                diameter_mm: dim.diameter_mm ?? '',
                qty: dim.qty ?? 1,
                density: dim.density ?? 7.85,
                berat_kg: item.berat_kg ?? '',
                catatan: item.catatan || '',
            };
            this.selectedDensityKey = '';
            this.syncDensityKeyFromValue(this.form.density);
            this.modalOpen = true;
            this.$nextTick(() => {
                this.form.material_contract_id = matId;
                this.form.service_contract_id = this.form.tipe_order === 'bengkel' ? svcId : '';
                window.lucide?.createIcons();
            });
        },
        async fetchOrders() {
            this.orderLoading = true;
            this.orderDropdownOpen = true;
            try {
                const res = await fetch(`${this.orderSearchUrl}?q=${encodeURIComponent(this.orderQuery)}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                this.orderResults = Array.isArray(data.orders) ? data.orders : [];
            } catch (_) {
                this.orderResults = [];
            } finally {
                this.orderLoading = false;
            }
        },
        selectOrder(order) {
            this.form.order_id = String(order.id);
            this.form.nomor_order = order.nomor_order || '';
            this.form.nama_pekerjaan = order.nama_pekerjaan || '';
            this.form.unit_kerja = order.unit_kerja || '';
            this.form.seksi = order.seksi || '';
            this.form.tipe_order = order.tipe_order || 'bengkel';
            this.onChangeTipeOrder();
            this.orderQuery = `${order.nomor_order} — ${order.nama_pekerjaan}`;
            this.orderDropdownOpen = false;
        },
        clearOrderLink() {
            this.form.order_id = '';
            this.orderQuery = '';
            this.orderResults = [];
            this.orderContextInfo = null;
        },
        setDensity(val, key = '') {
            this.form.density = val;
            this.selectedDensityKey = key;
        },
        syncDensityKeyFromValue(val) {
            const numeric = Number(val);
            if (!Number.isFinite(numeric)) {
                this.selectedDensityKey = '';
                return;
            }
            const matches = this.densityPresets.filter((p) => Number(p.density) === numeric);
            if (matches.length === 1) {
                this.selectedDensityKey = matches[0].key;
                return;
            }
            if (matches.length > 1) {
                const stillMatchesCurrent = matches.some((p) => p.key === this.selectedDensityKey);
                if (!stillMatchesCurrent) {
                    this.selectedDensityKey = '';
                }
                return;
            }
            this.selectedDensityKey = '';
        },
        computedWeightKg() {
            const qty = Math.max(1, parseFloat(this.form.qty) || 1);
            const density = parseFloat(this.form.density) > 0 ? parseFloat(this.form.density) : 7.85;
            if (this.form.bentuk_material === 'plat') {
                const p = parseFloat(this.form.panjang_mm) || 0;
                const l = parseFloat(this.form.lebar_mm) || 0;
                const t = parseFloat(this.form.tebal_mm) || 0;
                if (p <= 0 || l <= 0 || t <= 0) return 0;
                return Math.round(((p * l * t * density * qty) / 1000000) * 1000) / 1000;
            }
            if (this.form.bentuk_material === 'profil_standar') {
                const grp = this.profileGroups[this.form.profile_group];
                const item = grp && grp.items ? grp.items[this.form.profile_code] : null;
                const p = parseFloat(this.form.panjang_mm) || 0;
                if (!item || p <= 0) return 0;
                return Math.round(((Number(item.kg_per_mm) || 0) * p * qty) * 1000) / 1000;
            }
            if (this.form.bentuk_material === 'pipa') {
                const od = parseFloat(this.form.diameter_luar_mm) || 0;
                const t = parseFloat(this.form.tebal_mm) || 0;
                const p = parseFloat(this.form.panjang_mm) || 0;
                if (od <= 0 || t <= 0 || p <= 0) return 0;
                const id = Math.max(0, od - (2 * t));
                const area = (Math.PI / 4) * ((od * od) - (id * id));
                return Math.round(((area * p * density * qty) / 1000000) * 1000) / 1000;
            }
            if (this.form.bentuk_material === 'round_bar') {
                const d = parseFloat(this.form.diameter_mm) || 0;
                const p = parseFloat(this.form.panjang_mm) || 0;
                if (d <= 0 || p <= 0) return 0;
                const area = (Math.PI / 4) * (d * d);
                return Math.round(((area * p * density * qty) / 1000000) * 1000) / 1000;
            }
            return Math.round(Math.max(0, parseFloat(this.form.berat_kg) || 0) * 1000) / 1000;
        },
        preservingLegacySnapshot() {
            return this.editMode
                && this.isLegacyRecord
                && !this.form.material_contract_id
                && !(this.form.tipe_order === 'bengkel' && this.form.service_contract_id)
                && !this.refreshPriceSnapshot;
        },
        isSameOfficialSelection() {
            if (!this.editMode || this.isLegacyRecord) return false;
            const currentSvc = this.form.tipe_order === 'bengkel' ? String(this.form.service_contract_id || '') : '';
            return String(this.form.material_contract_id || '') === String(this.originalMaterialContractId || '')
                && currentSvc === String(this.originalServiceContractId || '');
        },
        preservingOfficialSnapshot() {
            return this.isSameOfficialSelection() && !this.refreshPriceSnapshot && this.snapshotPrices !== null;
        },
        activeMaterialPrice() {
            if (this.preservingLegacySnapshot() || this.preservingOfficialSnapshot()) {
                return Math.max(0, Number(this.snapshotPrices?.harga_material) || 0);
            }
            const mat = this.findMaterialContract(this.form.material_contract_id);
            return mat ? Math.max(0, Number(mat.harga_satuan) || 0) : 0;
        },
        activeLegacyConsumablePrice() {
            if (this.preservingLegacySnapshot() && this.form.tipe_order === 'bengkel') {
                return Math.max(0, Number(this.snapshotPrices?.harga_consumable) || 0);
            }
            return 0;
        },
        activeServicePrice() {
            if (this.form.tipe_order !== 'bengkel') {
                return 0;
            }
            if (this.preservingLegacySnapshot() || this.preservingOfficialSnapshot()) {
                return Math.max(0, Number(this.snapshotPrices?.harga_upah) || 0);
            }
            const svc = this.findServiceContract(this.form.service_contract_id);
            return svc ? Math.max(0, Number(svc.harga_satuan) || 0) : 0;
        },
        effectiveUnitLabel() {
            const mat = this.findMaterialContract(this.form.material_contract_id);
            const svc = this.form.tipe_order === 'bengkel' ? this.findServiceContract(this.form.service_contract_id) : null;
            return mat?.satuan || svc?.satuan || 'Kg';
        },
        effectiveUnitPrice() {
            const total = this.activeMaterialPrice() + this.activeLegacyConsumablePrice() + this.activeServicePrice();
            return Math.round(total * 100) / 100;
        },
        effectiveBreakdownLabel() {
            const unit = this.effectiveUnitLabel();
            if (this.preservingLegacySnapshot()) {
                return `Snapshot Historis (${this.snapshotPrices?.kode || 'LAMA'}): ${this.formatRupiah(this.effectiveUnitPrice())}/${unit}`;
            }
            if (this.form.tipe_order === 'jasa') {
                return `Order Jasa: Harga Material Kontrak (${this.formatRupiah(this.activeMaterialPrice())}/${unit})`;
            }
            return `Order Bengkel: Material ${this.formatRupiah(this.activeMaterialPrice())} + Jasa ${this.formatRupiah(this.activeServicePrice())} = ${this.formatRupiah(this.effectiveUnitPrice())}/${unit}`;
        },
        hasValidContractSelection() {
            if (this.preservingLegacySnapshot() || this.preservingOfficialSnapshot()) {
                return true;
            }
            if (this.form.tipe_order === 'jasa') {
                return Boolean(this.form.material_contract_id);
            }
            return Boolean(this.form.material_contract_id) || Boolean(this.form.service_contract_id);
        },
        previewSavings() {
            return Math.round((this.computedWeightKg() * this.effectiveUnitPrice()) * 100) / 100;
        },
        handleFormSubmit(event) {
            if (!this.hasValidContractSelection()) {
                event.preventDefault();
                this.contractValidationError = this.form.tipe_order === 'jasa'
                    ? 'Pilih Item Material Kontrak dari Master Data sebelum menyimpan Order Jasa.'
                    : 'Pilih minimal satu Item Material Kontrak atau Item Jasa Fabrikasi / Konstruksi untuk Order Bengkel.';
                return;
            }
            this.contractValidationError = '';
        },
        formatRupiah(val) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
        }
    }"
    @open-scrap-create.window="openCreate()"
    @open-scrap-edit.window="openEdit($event.detail?.item, $event.detail?.updateUrl)"
    @open-order-efficiency-modal.window="openFromOrder($event.detail)"
>
    {{-- Modal Tambah / Edit Material Bekas & Kalkulator Profil Baja Standar --}}
    <div
        x-show="modalOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        class="efficiency-modal-backdrop fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[2px] sm:p-6"
    >
        <div class="efficiency-modal flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" @click.outside="closeModal()">
            {{-- Modal Header --}}
            <div class="efficiency-modal-header flex shrink-0 items-center justify-between gap-4 bg-gradient-to-r from-[#1e3a8a] via-[#1d4ed8] to-[#2563eb] px-6 py-4 text-white">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white ring-1 ring-white/25">
                        <i data-lucide="layers" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h2 class="text-base font-bold tracking-tight text-white sm:text-lg" x-text="editMode ? 'Edit Pemakaian Material & Pekerjaan' : 'Catat Pemakaian Material Bekas / Pekerjaan BMS'"></h2>
                        <p class="mt-0.5 text-xs text-blue-100">Pilih Order WOMS atau input manual, lalu pilih item resmi Kontrak Jasa Fabrikasi &amp; Konstruksi</p>
                    </div>
                </div>
                <button type="button" @click="closeModal()" class="efficiency-close-btn flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/10 text-white ring-1 ring-white/20 transition hover:bg-white/20" aria-label="Tutup modal">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <form method="POST" :action="formAction" @submit="handleFormSubmit($event)" class="flex min-h-0 flex-1 flex-col">
                @csrf
                <input type="hidden" name="form_context" value="efficiency_scrap">
                <input type="hidden" name="_return_url" :value="returnUrl">
                <template x-if="editMode">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="order_id" x-model="form.order_id">

                {{-- Scrollable Body --}}
                <div class="efficiency-modal-body flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    @if ($isEfficiencyScrapOld && $errors->any())
                        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
                            <div class="font-bold">Periksa kembali data material yang diinput:</div>
                            <ul class="mt-1.5 list-disc space-y-0.5 pl-4">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div x-show="contractValidationError" x-cloak class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800" x-text="contractValidationError"></div>

                    <template x-if="!editMode && orderContextInfo && Number(orderContextInfo.existing_count) > 0">
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-teal-200 bg-teal-50/80 px-4 py-3 text-xs text-teal-900">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-teal-600/15 text-teal-700">
                                    <i data-lucide="recycle" class="h-3.5 w-3.5"></i>
                                </span>
                                <span>
                                    Order ini sudah memiliki <strong x-text="orderContextInfo.existing_count"></strong> catatan material
                                    (<strong x-text="Number(orderContextInfo.existing_total_kg || 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) + ' Kg'"></strong>).
                                </span>
                            </div>
                            <a
                                x-show="orderContextInfo.efficiency_url"
                                :href="orderContextInfo.efficiency_url"
                                class="font-bold text-teal-800 underline hover:text-teal-950"
                            >
                                Lihat di Halaman Efisiensi &rarr;
                            </a>
                        </div>
                    </template>

                    <p class="text-xs text-slate-500">
                        <span class="font-bold text-rose-500">*</span> Isian wajib diisi &nbsp;&middot;&nbsp; Harga pembanding diambil langsung dari Master Data Kontrak Jasa Fabrikasi &amp; Konstruksi.
                    </p>

                    {{-- Section 1: Identitas Order & Pekerjaan --}}
                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-blue-100 bg-blue-50/40 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-blue-100/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">1</span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Identitas Order &amp; Pekerjaan</h3>
                        </div>

                        {{-- Pencarian Order WOMS --}}
                        <div class="relative">
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <label class="text-xs font-semibold text-slate-700">Cari &amp; Hubungkan Order / Notifikasi WOMS (Opsional)</label>
                                <button type="button" x-show="form.order_id" @click="clearOrderLink()" class="inline-flex items-center gap-1 rounded-md bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-600 ring-1 ring-rose-200 transition hover:bg-rose-100">
                                    <i data-lucide="unlink" class="h-3 w-3"></i>
                                    Lepas Order
                                </button>
                            </div>
                            <input
                                type="text"
                                x-model="orderQuery"
                                @input.debounce.300ms="fetchOrders()"
                                @focus="fetchOrders()"
                                placeholder="Ketik nomor order, notifikasi SAP, atau nama pekerjaan..."
                                class="w-full rounded-lg border border-blue-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                            >
                            <div x-show="orderDropdownOpen" @click.outside="orderDropdownOpen = false" class="absolute left-0 right-0 z-20 mt-1.5 max-h-56 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl">
                                <div x-show="orderLoading" class="px-4 py-3 text-center text-xs text-slate-500">Mencari order...</div>
                                <div x-show="!orderLoading && orderResults.length === 0" class="px-4 py-3 text-center text-xs text-slate-500">Order tidak ditemukan (bisa isi manual di bawah).</div>
                                <template x-for="ord in orderResults" :key="ord.id">
                                    <button type="button" @click="selectOrder(ord)" class="flex w-full items-start justify-between gap-3 border-b border-slate-100 px-4 py-2.5 text-left transition hover:bg-blue-50">
                                        <div>
                                            <div class="text-sm font-semibold text-slate-900" x-text="ord.nomor_order + ' — ' + ord.nama_pekerjaan"></div>
                                            <div class="mt-0.5 text-xs text-slate-500" x-text="[ord.unit_kerja, ord.seksi].filter(Boolean).join(' · ')"></div>
                                        </div>
                                        <span
                                            class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                            :class="ord.tipe_order === 'jasa' ? 'bg-blue-50 text-blue-700 ring-1 ring-blue-200' : 'bg-amber-50 text-amber-700 ring-1 ring-amber-200'"
                                            x-text="ord.tipe_order === 'jasa' ? 'Jasa' : 'Bengkel'"
                                        ></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-12">
                            <div class="lg:col-span-2">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Tanggal <span class="text-rose-500">*</span></label>
                                <input type="date" name="tanggal" x-model="form.tanggal" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div class="lg:col-span-3">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">No. Order / Notifikasi</label>
                                <input type="text" name="nomor_order" x-model="form.nomor_order" placeholder="Misal: 17050612" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div class="lg:col-span-4">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Tipe Order <span class="text-rose-500">*</span></label>
                                <select name="tipe_order" x-model="form.tipe_order" @change="onChangeTipeOrder()" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    <option value="bengkel">Order Bengkel (Material + Jasa Kontrak)</option>
                                    <option value="jasa">Order Jasa (Hanya Material Kontrak)</option>
                                </select>
                            </div>
                            <div class="lg:col-span-3">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Sumber Material <span class="text-rose-500">*</span></label>
                                <select name="sumber_material" x-model="form.sumber_material" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    <option value="material_bekas">Material Bekas (Scrap)</option>
                                    <option value="material_baru">Material Baru / Fabrikasi BMS</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Nama Pekerjaan <span class="text-rose-500">*</span></label>
                                <input type="text" name="nama_pekerjaan" x-model="form.nama_pekerjaan" required placeholder="Contoh: Pembuatan Chute Hopper Line 4" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Unit Kerja / Seksi</label>
                                <input type="text" name="unit_kerja" x-model="form.unit_kerja" placeholder="Misal: Tonasa 4" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                <input type="hidden" name="seksi" x-model="form.seksi">
                            </div>
                        </div>
                    </div>

                    {{-- Section 2: Kategori Harga Kontrak Resmi & Spesifikasi Material --}}
                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">2</span>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Kategori Harga Kontrak &amp; Spesifikasi Material</h3>
                            </div>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">
                                Sumber: Master Data Kontrak Jasa Fabrikasi &amp; Konstruksi
                            </span>
                        </div>

                        {{-- Banner Mode Edit Data Historis Lama --}}
                        <template x-if="editMode && isLegacyRecord">
                            <div class="rounded-xl border border-amber-200 bg-amber-50/80 px-4 py-3 text-xs text-amber-900">
                                <div class="font-bold">Snapshot Historis Lama (<span x-text="snapshotPrices?.kode || 'MANUAL'"></span>)</div>
                                <p class="mt-0.5 text-amber-800">
                                    Baris ini memakai snapshot harga lama (Material <strong x-text="formatRupiah(snapshotPrices?.harga_material)"></strong>, Consumable <strong x-text="formatRupiah(snapshotPrices?.harga_consumable)"></strong>, Upah <strong x-text="formatRupiah(snapshotPrices?.harga_upah)"></strong>).
                                    Biarkan pilihan kontrak di bawah kosong untuk mempertahankan snapshot lama, atau pilih item resmi dari Master Data untuk memperbaruinya.
                                </p>
                            </div>
                        </template>

                        {{-- Banner Jika Master Kontrak Masih Kosong --}}
                        <template x-if="materialContracts.length === 0 && serviceContracts.length === 0 && !editMode">
                            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                                Belum ada data item kontrak di <strong>Master Data &rarr; Kontrak Jasa Fabrikasi Konstruksi</strong>. Silakan lengkapi master kontrak terlebih dahulu.
                            </div>
                        </template>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
                            <div class="sm:col-span-3">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Tahun Kontrak</label>
                                <select name="contract_year" x-model="form.contract_year" @change="onChangeContractYear()" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    <template x-for="yr in availableContractYears()" :key="yr">
                                        <option :value="yr" :selected="String(yr) === String(form.contract_year)" x-text="'Kontrak ' + yr"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="sm:col-span-9">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Uraian Material / Spesifikasi <span class="text-rose-500">*</span></label>
                                <input type="text" name="nama_material_bekas" x-model="form.nama_material_bekas" required placeholder="Contoh: Plat MS 10mm Bekas / Besi Siku L50" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4" :class="form.tipe_order === 'bengkel' ? 'sm:grid-cols-2' : 'sm:grid-cols-1'">
                            <div>
                                <div class="mb-1.5 flex items-center justify-between gap-2">
                                    <label class="text-xs font-semibold text-slate-700">
                                        Item Material Kontrak
                                        <span x-show="form.tipe_order === 'jasa' && !preservingLegacySnapshot()" class="text-rose-500">*</span>
                                        <span x-show="form.tipe_order === 'bengkel'" class="font-normal text-slate-400">(Opsional bila murni jasa)</span>
                                    </label>
                                </div>
                                <select
                                    name="material_contract_id"
                                    x-model="form.material_contract_id"
                                    @change="contractValidationError = ''"
                                    :required="form.tipe_order === 'jasa' && !preservingLegacySnapshot() && !preservingOfficialSnapshot()"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                                >
                                    <option value="" x-text="form.tipe_order === 'jasa' ? '-- Pilih Item Material Kontrak --' : '-- Tanpa Material Kontrak (Opsional) --'"></option>
                                    <template x-for="mat in filteredMaterialContracts()" :key="mat.id">
                                        <option :value="mat.id" :selected="String(mat.id) === String(form.material_contract_id)" x-text="formatContractOption(mat)"></option>
                                    </template>
                                </select>
                            </div>

                            <div x-show="form.tipe_order === 'bengkel'">
                                <div class="mb-1.5 flex items-center justify-between gap-2">
                                    <label class="text-xs font-semibold text-slate-700">
                                        Item Jasa Fabrikasi / Konstruksi
                                        <span class="font-normal text-slate-400">(Opsional / digabung Material)</span>
                                    </label>
                                </div>
                                <select
                                    name="service_contract_id"
                                    x-model="form.service_contract_id"
                                    @change="contractValidationError = ''"
                                    :disabled="form.tipe_order !== 'bengkel'"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                                >
                                    <option value="">-- Tanpa Jasa Kontrak (Hanya Material) --</option>
                                    <template x-for="group in filteredServiceContractGroups()" :key="group.label">
                                        <optgroup :label="group.label">
                                            <template x-for="svc in group.items" :key="svc.id">
                                                <option :value="svc.id" :selected="String(svc.id) === String(form.service_contract_id)" x-text="formatContractOption(svc)"></option>
                                            </template>
                                        </optgroup>
                                    </template>
                                </select>
                            </div>
                        </div>

                        <template x-if="editMode && !isLegacyRecord && isSameOfficialSelection() && (originalMaterialContractId !== '' || originalServiceContractId !== '')">
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                                <input type="checkbox" name="refresh_price_snapshot" value="1" x-model="refreshPriceSnapshot" class="h-4 w-4 rounded border-slate-300 text-blue-600">
                                <span>Perbarui snapshot dengan harga Master terbaru</span>
                            </label>
                        </template>
                    </div>

                    {{-- Section 3: Kalkulator Berat Otomatis --}}
                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 sm:p-5">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 pb-3">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">3</span>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Kalkulator Berat Otomatis (Kg)</h3>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'plat' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="plat" x-model="form.bentuk_material" class="sr-only"> Plat
                                </label>
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'profil_standar' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="profil_standar" x-model="form.bentuk_material" @change="onChangeProfileGroup()" class="sr-only"> Profil Standar
                                </label>
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'pipa' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="pipa" x-model="form.bentuk_material" class="sr-only"> Pipa Custom
                                </label>
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'round_bar' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="round_bar" x-model="form.bentuk_material" class="sr-only"> Besi As
                                </label>
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'manual' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="manual" x-model="form.bentuk_material" class="sr-only"> Input Kg / Jam
                                </label>
                            </div>
                        </div>

                        {{-- Preset BJ --}}
                        <div class="flex flex-wrap items-center gap-2" x-show="['plat', 'pipa', 'round_bar'].includes(form.bentuk_material)">
                            <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Preset BJ:</span>
                            <template x-for="preset in densityPresets" :key="preset.key">
                                <button
                                    type="button"
                                    @click="setDensity(preset.density, preset.key)"
                                    class="efficiency-pill rounded-lg border px-3 py-1 text-xs font-semibold transition"
                                    :class="selectedDensityKey === preset.key ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-700 hover:border-blue-300 hover:bg-blue-50'"
                                    x-text="preset.label"
                                ></button>
                            </template>
                        </div>

                        {{-- 1. Plat --}}
                        <div class="grid grid-cols-2 gap-4 sm:grid-cols-5" x-show="form.bentuk_material === 'plat'">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Tebal (mm)</label>
                                <input type="number" step="0.01" min="0" name="tebal_mm" x-model="form.tebal_mm" :disabled="form.bentuk_material !== 'plat'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Lebar (mm)</label>
                                <input type="number" step="0.01" min="0" name="lebar_mm" x-model="form.lebar_mm" :disabled="form.bentuk_material !== 'plat'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Panjang (mm)</label>
                                <input type="number" step="0.01" min="0" name="panjang_mm" x-model="form.panjang_mm" :disabled="form.bentuk_material !== 'plat'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Qty (EA/Lbr)</label>
                                <input type="number" step="1" min="1" name="qty" x-model="form.qty" :disabled="form.bentuk_material !== 'plat'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">BJ (g/cm³)</label>
                                <input type="number" step="0.01" min="0.01" name="density" x-model="form.density" @input="syncDensityKeyFromValue(form.density)" :disabled="form.bentuk_material !== 'plat'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        {{-- 2. Profil Standar --}}
                        <div class="space-y-3" x-show="form.bentuk_material === 'profil_standar'">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold text-slate-600">Jenis Profil Standar</label>
                                    <select name="profile_group" x-model="form.profile_group" @change="onChangeProfileGroup()" :disabled="form.bentuk_material !== 'profil_standar'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                        <template x-for="(grp, gKey) in profileGroups" :key="gKey">
                                            <option :value="gKey" x-text="grp.label"></option>
                                        </template>
                                    </select>
                                </div>
                                <div class="sm:col-span-2">
                                    <div class="mb-1.5 flex items-center justify-between gap-2">
                                        <label class="text-xs font-semibold text-slate-600">Ukuran / Spesifikasi Profil</label>
                                        <button type="button" @click="applyProfileNameToMaterial()" class="text-xs font-semibold text-blue-600 hover:underline">Isi ke Nama Material</button>
                                    </div>
                                    <select name="profile_code" x-model="form.profile_code" :disabled="form.bentuk_material !== 'profil_standar'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                        <template x-for="(pItem, pCode) in (profileGroups[form.profile_group]?.items || {})" :key="pCode">
                                            <option :value="pCode" x-text="pItem.label"></option>
                                        </template>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="mb-1.5 block text-xs font-semibold text-slate-600">Panjang (mm)</label>
                                        <input type="number" step="0.01" min="0" name="panjang_mm" x-model="form.panjang_mm" :disabled="form.bentuk_material !== 'profil_standar'" placeholder="6000" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-xs font-semibold text-slate-600">Qty (Btg/EA)</label>
                                        <input type="number" step="1" min="1" name="qty" x-model="form.qty" :disabled="form.bentuk_material !== 'profil_standar'" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    </div>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-semibold text-slate-500">Panjang cepat:</span>
                                <button type="button" @click="form.panjang_mm = 1000" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">1.000 mm (1m)</button>
                                <button type="button" @click="form.panjang_mm = 3000" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">3.000 mm (3m)</button>
                                <button type="button" @click="form.panjang_mm = 6000" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">6.000 mm (6m)</button>
                                <button type="button" @click="form.panjang_mm = 12000" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">12.000 mm (12m)</button>
                            </div>
                        </div>

                        {{-- 3. Pipa Custom --}}
                        <div class="grid grid-cols-2 gap-4 sm:grid-cols-5" x-show="form.bentuk_material === 'pipa'">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Diameter Luar (mm)</label>
                                <input type="number" step="0.01" min="0" name="diameter_luar_mm" x-model="form.diameter_luar_mm" :disabled="form.bentuk_material !== 'pipa'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Tebal (mm)</label>
                                <input type="number" step="0.01" min="0" name="tebal_mm" x-model="form.tebal_mm" :disabled="form.bentuk_material !== 'pipa'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Panjang (mm)</label>
                                <input type="number" step="0.01" min="0" name="panjang_mm" x-model="form.panjang_mm" :disabled="form.bentuk_material !== 'pipa'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Qty</label>
                                <input type="number" step="1" min="1" name="qty" x-model="form.qty" :disabled="form.bentuk_material !== 'pipa'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">BJ (g/cm³)</label>
                                <input type="number" step="0.01" min="0.01" name="density" x-model="form.density" @input="syncDensityKeyFromValue(form.density)" :disabled="form.bentuk_material !== 'pipa'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        {{-- 4. Besi As --}}
                        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4" x-show="form.bentuk_material === 'round_bar'">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Diameter (mm)</label>
                                <input type="number" step="0.01" min="0" name="diameter_mm" x-model="form.diameter_mm" :disabled="form.bentuk_material !== 'round_bar'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Panjang (mm)</label>
                                <input type="number" step="0.01" min="0" name="panjang_mm" x-model="form.panjang_mm" :disabled="form.bentuk_material !== 'round_bar'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Qty</label>
                                <input type="number" step="1" min="1" name="qty" x-model="form.qty" :disabled="form.bentuk_material !== 'round_bar'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">BJ (g/cm³)</label>
                                <input type="number" step="0.01" min="0.01" name="density" x-model="form.density" @input="syncDensityKeyFromValue(form.density)" :disabled="form.bentuk_material !== 'round_bar'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        {{-- 5. Input Langsung --}}
                        <div x-show="form.bentuk_material === 'manual'">
                            <label class="mb-1.5 block text-xs font-semibold text-slate-600">Berat / Volume Langsung (Kg atau Jam Mesin) <span class="text-rose-500">*</span></label>
                            <input type="number" step="0.001" min="0.001" name="berat_kg" x-model="form.berat_kg" :disabled="form.bentuk_material !== 'manual'" placeholder="Contoh: 125.5" class="w-full max-w-sm rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        </div>

                        {{-- Ringkasan Hasil Kalkulasi --}}
                        <div
                            class="efficiency-summary-bar flex flex-wrap items-center justify-between gap-3 rounded-xl px-4 py-3 text-sm ring-1"
                            :class="(computedWeightKg() > 0 && hasValidContractSelection()) ? 'bg-blue-50 ring-blue-200' : 'bg-amber-50 ring-amber-200'"
                        >
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                                    <div>
                                        <span class="text-slate-600">Volume Terhitung:</span>
                                        <span class="ml-1 font-bold text-slate-900" x-text="computedWeightKg().toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 3 }) + ' ' + effectiveUnitLabel()"></span>
                                    </div>
                                    <span class="hidden text-slate-300 sm:inline">|</span>
                                    <div>
                                        <span class="text-slate-600">Harga Efektif:</span>
                                        <span class="ml-1 font-semibold text-slate-800" x-text="formatRupiah(effectiveUnitPrice()) + '/' + effectiveUnitLabel()"></span>
                                    </div>
                                </div>
                                <div class="text-xs text-slate-600" x-text="hasValidContractSelection() ? effectiveBreakdownLabel() : (form.tipe_order === 'jasa' ? 'Pilih Item Material Kontrak untuk menghitung penghematan Order Jasa.' : 'Pilih minimal satu Item Material atau Item Jasa Kontrak untuk menghitung penghematan Order Bengkel.')"></div>
                            </div>
                            <div
                                class="font-bold"
                                :class="(computedWeightKg() > 0 && hasValidContractSelection()) ? 'text-blue-700' : 'text-amber-800'"
                                x-text="!hasValidContractSelection() ? 'Pilih item kontrak terlebih dahulu' : (computedWeightKg() > 0 ? ('Estimasi Potensi / Hemat: ' + formatRupiah(previewSavings())) : 'Lengkapi dimensi / volume (> 0)')"
                            ></div>
                        </div>
                    </div>

                    {{-- Section 4: Catatan --}}
                    <div class="efficiency-modal-section space-y-3 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-slate-100 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-slate-500 text-[11px] font-bold text-white">4</span>
                            <label class="text-xs font-bold uppercase tracking-wider text-slate-800">Catatan Tambahan (Opsional)</label>
                        </div>
                        <textarea name="catatan" x-model="form.catatan" rows="2" placeholder="Keterangan tambahan lokasi scrap atau detail ukuran pekerjaan..." class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"></textarea>
                    </div>
                </div>

                {{-- Sticky Footer --}}
                <div class="efficiency-modal-footer flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                    <button type="button" @click="closeModal()" class="efficiency-btn rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Batal</button>
                    <template x-if="!editMode">
                        <button
                            type="submit"
                            name="save_and_add_more"
                            value="1"
                            class="efficiency-btn rounded-lg border border-blue-600 bg-blue-50 px-4 py-2.5 text-sm font-semibold text-blue-700 transition hover:bg-blue-100"
                        >
                            Simpan &amp; Tambah Baris Lagi untuk Order Ini
                        </button>
                    </template>
                    <button type="submit" class="efficiency-btn rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-blue-700" x-text="editMode ? 'Simpan Perubahan' : 'Simpan Catatan'"></button>
                </div>
            </form>
        </div>
    </div>
</div>
