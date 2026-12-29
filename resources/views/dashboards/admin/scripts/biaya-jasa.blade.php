            const startMonthSelect = getElement('monthlyStartMonth');
            const endMonthSelect = getElement('monthlyEndMonth');
            const applyFiltersButton = getElement('applyMonthlyRealizationFilter');
            const filterStatus = getElement('monthlyRealizationFilterStatus');
            const chartTotal = getElement('monthlyRealizationTotal');
            const chartEmptyState = getElement('monthlyRealizationEmptyState');
            const chartContainer = getElement('monthlyRealizationChartContainer');
            const chartCanvas = getElement('monthlyRealizationChart');
            const nonMaintenanceOutstandingCanvas = getElement('nonMaintenanceOutstandingChart');
            const capexOutstandingCanvas = getElement('capexOutstandingChart');
            const topTenGeneralCostChartContainer = getElement('topTenGeneralCostChartContainer');
            const topTenGeneralCostCanvas = getElement('topTenGeneralCostChart');
            const topTenGeneralCostEmptyState = getElement('topTenGeneralCostEmptyState');
            const topTenMaintenanceCostChartContainer = getElement('topTenMaintenanceCostChartContainer');
            const topTenMaintenanceCostCanvas = getElement('topTenMaintenanceCostChart');
            const topTenMaintenanceCostEmptyState = getElement('topTenMaintenanceCostEmptyState');
            const overhaulPrognosisCanvas = getElement('overhaulPrognosisChart');
            const initialChartData = @json($realizationChartData ?? []);
            const initialTopTenCostSections = @json($topTenCostSections ?? []);
            const initialTopTenMaintenanceCostSections = @json($topTenMaintenanceCostSections ?? []);
            const initialOverhaulPrognosis = @json($overhaulPrognosis ?? []);
            const chartEndpoint = @js(route('admin.dashboard.realization-chart'));
            const selectedAgreementId = @json($selectedOutlineAgreementId ?? null);
            const selectedDashboardYear = @json($selectedDashboardYear);
            const chartColors = {
                general: '#112949',
                maintenance: '#106f72',
                non_maintenance: '#326892',
                capex: '#ad741b',
            };
            const chartAxisColor = '#596b84';
            const chartGridColor = 'rgba(100, 123, 153, 0.18)';
            const hasRealizationChart = [
                startMonthSelect,
                endMonthSelect,
                applyFiltersButton,
                filterStatus,
                chartTotal,
                chartEmptyState,
                chartContainer,
                chartCanvas,
            ].every(Boolean);
            const monthNames = {
                1: 'Jan', 2: 'Feb', 3: 'Mar', 4: 'Apr', 5: 'Mei', 6: 'Jun',
                7: 'Jul', 8: 'Agu', 9: 'Sep', 10: 'Okt', 11: 'Nov', 12: 'Des',
            };

            function loadSavedFilters() {
                const firstRow = initialChartData[0] || {};
                const lastRow = initialChartData[initialChartData.length - 1] || firstRow;
                let savedStartMonth;
                let savedEndMonth;
                try {
                    savedStartMonth = Number(localStorage.getItem('monthlyRealizationStartMonth'));
                    savedEndMonth = Number(localStorage.getItem('monthlyRealizationEndMonth'));
                } catch {
                    // Filters still work in browsers that restrict local storage.
                }
                const hasValidSavedFilter = savedStartMonth >= 1
                    && savedStartMonth <= 12
                    && savedEndMonth >= 1
                    && savedEndMonth <= 12
                    && savedStartMonth <= savedEndMonth;
                const startMonth = hasValidSavedFilter ? savedStartMonth : Number(firstRow.month || 1);
                const endMonth = hasValidSavedFilter ? savedEndMonth : Number(lastRow.month || 12);

                if (startMonth) startMonthSelect.value = startMonth;
                if (endMonth) endMonthSelect.value = endMonth;

                renderChart(initialChartData);
                if (hasValidSavedFilter && (startMonth !== Number(firstRow.month || 1) || endMonth !== Number(lastRow.month || 12))) {
                    fetchRealizationData(startMonth, endMonth);
                }
            }

            let filterRequest;

            async function fetchRealizationData(startMonth, endMonth) {
                filterRequest?.abort();
                const request = new AbortController();
                filterRequest = request;
                const timeout = window.setTimeout(() => request.abort(), 15_000);
                const queryParams = new URLSearchParams({
                    ...(selectedAgreementId && { oa_id: selectedAgreementId }),
                    ...(selectedDashboardYear && { year: selectedDashboardYear }),
                    startMonth,
                    endMonth,
                });
                filterStatus.textContent = 'Memuat realisasi…';
                applyFiltersButton.disabled = true;

                try {
                    const response = await fetch(`${chartEndpoint}?${queryParams}`, {
                        headers: { Accept: 'application/json' },
                        signal: request.signal,
                    });
                    if (!response.ok) throw new Error('Permintaan realisasi gagal.');
                    const data = await response.json();
                    if (!Array.isArray(data)) throw new Error('Format data tidak valid.');

                    if (signal.aborted || filterRequest !== request) return;
                    renderChart(data);
                    filterStatus.textContent = '';
                } catch {
                    if (!signal.aborted && filterRequest === request) {
                        filterStatus.textContent = 'Filter gagal dimuat. Grafik menampilkan hasil sebelumnya. Klik Terapkan untuk mencoba lagi.';
                    }
                } finally {
                    window.clearTimeout(timeout);
                    if (!signal.aborted && filterRequest === request) {
                        filterRequest = null;
                        applyFiltersButton.disabled = false;
                    }
                }
            }

            signal.addEventListener('abort', () => filterRequest?.abort(), { once: true });

            function renderChart(rows) {
                const labels = rows.map(item => item.label || `${monthNames[item.month] || item.month} ${item.year}`);
                const datasetDefinitions = [
                    { key: 'general', label: 'General', color: chartColors.general },
                    { key: 'maintenance', label: 'Pemeliharaan', color: chartColors.maintenance },
                    { key: 'non_maintenance', label: 'Non Pemeliharaan', color: chartColors.non_maintenance },
                    { key: 'capex', label: 'CAPEX', color: chartColors.capex },
                ];
                const total = rows.reduce((sum, item) => sum + Number(item.general || 0), 0);
                const hasData = rows.some(item => datasetDefinitions.some(dataset => Number(item[dataset.key] || 0) > 0));

                chartTotal.textContent = formatRupiah(total);
                chartEmptyState.classList.toggle('hidden', hasData);
                chartEmptyState.classList.toggle('flex', !hasData);
                chartContainer.classList.toggle('hidden', !hasData);

                Chart.getChart(chartCanvas)?.destroy();

                if (hasData) {
                    new Chart(chartCanvas, {
                        type: 'line',
                        data: {
                            labels,
                            datasets: datasetDefinitions.map(dataset => ({
                                key: dataset.key,
                                label: dataset.label,
                                data: rows.map(item => Number(item[dataset.key] || 0)),
                                borderColor: dataset.color,
                                backgroundColor: dataset.color,
                                borderWidth: dataset.key === 'general' ? 3 : 2,
                                pointRadius: 3,
                                pointHoverRadius: 5,
                                tension: 0.3,
                                fill: false,
                            })),
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                x: {
                                    grid: { display: false },
                                    ticks: {
                                        color: chartAxisColor,
                                        display: selectedDashboardYear !== null,
                                    },
                                },
                                y: {
                                    beginAtZero: true,
                                    grid: { color: chartGridColor },
                                    border: { dash: [4, 4] },
                                    ticks: {
                                        color: chartAxisColor,
                                        callback: value => compactRupiah(value),
                                    },
                                },
                            },
                            plugins: {
                                legend: {
                                    display: true,
                                    labels: {
                                        boxWidth: 10,
                                        boxHeight: 10,
                                        color: chartAxisColor,
                                        font: { size: 10, weight: '600' },
                                    },
                                },
                                tooltip: {
                                    callbacks: {
                                        label: context => `${context.dataset.label}: ${formatRupiah(context.raw)}`,
                                    },
                                },
                            },
                        },
                    });
                }
            }

            function renderTopTenCostCharts(generalRows, maintenanceRows) {
                renderTopTenCostChart({
                    rows: generalRows,
                    canvas: topTenGeneralCostCanvas,
                    container: topTenGeneralCostChartContainer,
                    emptyState: topTenGeneralCostEmptyState,
                    pluginId: 'topTenGeneralCostSectionLabels',
                    datasetLabel: 'General',
                    color: '#112949',
                });
                renderTopTenCostChart({
                    rows: maintenanceRows,
                    canvas: topTenMaintenanceCostCanvas,
                    container: topTenMaintenanceCostChartContainer,
                    emptyState: topTenMaintenanceCostEmptyState,
                    pluginId: 'topTenMaintenanceCostSectionLabels',
                    datasetLabel: 'Pemeliharaan',
                    color: '#106f72',
                });
            }

            function renderOutstandingStageChart(canvas) {
                if (!canvas) return;

                let stages = {};
                try {
                    stages = JSON.parse(canvas.dataset.stages || '{}');
                } catch (error) {
                    console.error('Gagal membaca data outstanding kategori.', error);
                }

                const labels = ['HPP', 'Purchase Order', 'LPJ Process'];
                const amounts = [
                    Number(stages.hpp || 0),
                    Number(stages.purchase_order || 0),
                    Number(stages.lpj_process || 0),
                ];
                const colors = canvas === capexOutstandingCanvas
                    ? [chartColors.capex, chartColors.maintenance, chartColors.general]
                    : [chartColors.general, chartColors.non_maintenance, chartColors.maintenance];

                const valueLabels = {
                    id: `${canvas.id}ValueLabels`,
                    afterDatasetsDraw(chart) {
                        const { ctx, chartArea } = chart;
                        const metadata = chart.getDatasetMeta(0);

                        ctx.save();
                        ctx.fillStyle = chartColors.general;
                        ctx.font = '700 10px sans-serif';
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'bottom';

                        metadata.data.forEach((bar, index) => {
                            const y = Math.max(chartArea.top + 10, bar.y - 5);
                            ctx.fillText(compactRupiah(amounts[index]), bar.x, y);
                        });

                        ctx.restore();
                    },
                };

                new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels,
                        datasets: [{
                            data: amounts,
                            backgroundColor: colors,
                            borderRadius: 7,
                            maxBarThickness: 52,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { top: 20 } },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { display: false },
                                ticks: {
                                    color: chartAxisColor,
                                    font: { size: 10, weight: '600' },
                                    maxRotation: 0,
                                    autoSkip: false,
                                },
                            },
                            y: {
                                beginAtZero: true,
                                border: { display: false },
                                grid: { color: chartGridColor },
                                ticks: {
                                    color: chartAxisColor,
                                    maxTicksLimit: 5,
                                    callback: value => compactRupiah(value),
                                },
                            },
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: context => formatRupiah(context.raw),
                                },
                            },
                        },
                    },
                    plugins: [valueLabels],
                });
            }

            function truncateCanvasText(ctx, text, maxWidth) {
                if (maxWidth <= 0) return '';
                if (ctx.measureText(text).width <= maxWidth) return text;

                const ellipsis = '…';
                let truncated = text;
                while (truncated.length > 0 && ctx.measureText(`${truncated}${ellipsis}`).width > maxWidth) {
                    truncated = truncated.slice(0, -1);
                }

                return truncated.length > 0 ? `${truncated}${ellipsis}` : '';
            }

            function renderTopTenCostChart({
                rows,
                canvas,
                container,
                emptyState,
                pluginId,
                datasetLabel,
                color,
            }) {
                if (!canvas || !container || !emptyState) return;

                const safeRows = Array.isArray(rows) ? rows.slice(0, 10) : [];
                const sections = safeRows.map(item => String(item.section || ''));
                const amounts = safeRows.map(item => Number(item.amount || 0));
                const hasData = safeRows.length > 0;

                container.classList.toggle('hidden', !hasData);
                emptyState.classList.toggle('hidden', hasData);
                emptyState.classList.toggle('flex', !hasData);

                if (!hasData) {
                    return;
                }

                const sectionLabelsPlugin = {
                    id: pluginId,
                    afterDatasetsDraw(chart) {
                        const { ctx, chartArea } = chart;
                        const metadata = chart.getDatasetMeta(0);

                        ctx.save();
                        ctx.font = '600 11px sans-serif';
                        ctx.textAlign = 'left';
                        ctx.textBaseline = 'middle';

                        metadata.data.forEach((bar, index) => {
                            const label = `${sections[index]} · ${formatRupiah(amounts[index])}`;
                            const insideX = chartArea.left + 9;
                            const insideWidth = bar.x - insideX - 8;
                            const fullLabelWidth = ctx.measureText(label).width;

                            if (insideWidth >= fullLabelWidth) {
                                ctx.fillStyle = '#ffffff';
                                ctx.fillText(label, insideX, bar.y);
                                return;
                            }

                            const outsideX = Math.max(chartArea.left + 7, bar.x + 8);
                            const outsideWidth = chartArea.right - outsideX - 6;
                            const outsideLabel = truncateCanvasText(ctx, label, outsideWidth);

                            if (outsideLabel !== '') {
                                ctx.fillStyle = '#334155';
                                ctx.fillText(outsideLabel, outsideX, bar.y);
                            }
                        });

                        ctx.restore();
                    },
                };

                container.style.height = `${Math.max(320, Math.min(620, (safeRows.length * 54) + 52))}px`;
                new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: sections,
                        datasets: [{
                            label: datasetLabel,
                            data: amounts,
                            backgroundColor: color,
                            borderRadius: 6,
                            maxBarThickness: 34,
                            categoryPercentage: 0.76,
                            barPercentage: 0.86,
                        }],
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            x: {
                                beginAtZero: true,
                                grace: '15%',
                                grid: { display: false },
                                border: { display: false },
                                ticks: {
                                    maxTicksLimit: 5,
                                    callback: value => compactRupiah(value),
                                },
                            },
                            y: {
                                grid: { display: false },
                                border: { display: false },
                                ticks: {
                                    display: false,
                                },
                            },
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    title: items => sections[items[0]?.dataIndex] || '',
                                    label: context => `${datasetLabel}: ${formatRupiah(context.raw)}`,
                                },
                            },
                        },
                    },
                    plugins: [sectionLabelsPlugin],
                });
            }

            function renderOverhaulPrognosisChart(rows) {
                if (!overhaulPrognosisCanvas) return;

                const safeRows = Array.isArray(rows) ? rows : [];
                const labels = safeRows.map(item => item.label);
                const amounts = safeRows.map(item => Number(item.amount || 0));
                const hasPositiveOverhaul = amounts.some(value => value > 0);

                const overhaulValueLabels = {
                    id: 'overhaulValueLabels',
                    afterDatasetsDraw(chart) {
                        const { ctx, chartArea } = chart;
                        const metadata = chart.getDatasetMeta(0);

                        ctx.save();
                        ctx.fillStyle = chartColors.general;
                        ctx.font = '700 10px sans-serif';
                        ctx.textAlign = 'center';
                        ctx.textBaseline = 'bottom';

                        metadata.data.forEach((bar, index) => {
                            const y = Math.max(chartArea.top + 10, bar.y - 5);
                            ctx.fillText(compactRupiah(amounts[index]), bar.x, y);
                        });

                        ctx.restore();
                    },
                };

                new Chart(overhaulPrognosisCanvas, {
                    type: 'bar',
                    data: {
                        labels,
                        datasets: [{
                            label: 'Prognosa Biaya',
                            data: amounts,
                            backgroundColor: ['#c28b32', '#ad741b', '#8d570e'],
                            borderRadius: 8,
                            maxBarThickness: 56,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { top: 20 } },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { display: false },
                                ticks: {
                                    color: chartAxisColor,
                                    font: { size: 10, weight: '600' },
                                    maxRotation: 0,
                                    autoSkip: false,
                                },
                            },
                            y: {
                                beginAtZero: true,
                                min: 0,
                                ...(hasPositiveOverhaul ? { grace: '15%' } : { max: 1000000000 }),
                                border: { display: false },
                                grid: { color: chartGridColor },
                                ticks: {
                                    color: chartAxisColor,
                                    maxTicksLimit: 5,
                                    callback: value => compactRupiah(value),
                                },
                            },
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: context => context.label + ': ' + formatRupiah(context.raw),
                                },
                            },
                        },
                    },
                    plugins: [overhaulValueLabels],
                });
            }

            function formatRupiah(value) {
                return `Rp ${Number(value || 0).toLocaleString('id-ID')}`;
            }

            function compactRupiah(value) {
                const number = Number(value || 0);
                if (number >= 1000000000) return `Rp ${(number / 1000000000).toLocaleString('id-ID')} M`;
                if (number >= 1000000) return `Rp ${(number / 1000000).toLocaleString('id-ID')} jt`;
                if (number >= 1000) return `Rp ${(number / 1000).toLocaleString('id-ID')} rb`;
                return `Rp ${number.toLocaleString('id-ID')}`;
            }

            renderTopTenCostCharts(initialTopTenCostSections, initialTopTenMaintenanceCostSections);
            renderOverhaulPrognosisChart(initialOverhaulPrognosis);

            if (hasRealizationChart) {
                applyFiltersButton.disabled = false;
                loadSavedFilters();
                applyFiltersButton.addEventListener('click', () => {
                    const startMonth = startMonthSelect.value;
                    const endMonth = endMonthSelect.value;

                    if (Number(startMonth) > Number(endMonth)) {
                        filterStatus.textContent = 'Bulan mulai tidak boleh lebih besar dari bulan akhir.';
                        return;
                    }

                    try {
                        localStorage.setItem('monthlyRealizationStartMonth', startMonth);
                        localStorage.setItem('monthlyRealizationEndMonth', endMonth);
                    } catch {
                        // The selected period can still be applied for this visit.
                    }

                    fetchRealizationData(startMonth, endMonth);
                }, { signal });
            }

            renderOutstandingStageChart(nonMaintenanceOutstandingCanvas);
            renderOutstandingStageChart(capexOutstandingCanvas);
