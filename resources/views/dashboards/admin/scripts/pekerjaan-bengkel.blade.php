        const summary = @json($workshopDashboard['summary']);
        const reguSummary = @json($workshopDashboard['regu']);
        const trend = @json($workshopDashboard['trend']);
        const monthlyWorkValues = @json($workshopDashboard['monthly_work_values']);
        const completionCanvas = getElement('workshopCompletionChart');
        const reguCanvases = dashboard.querySelectorAll('[data-workshop-regu-chart]');
        const trendCanvas = getElement('workshopCompletionTrendChart');
        const workValueCanvas = getElement('workshopWorkValueChart');
        const dashboardStyles = getComputedStyle(dashboard);
        const reguColors = ['navy', 'gold', 'teal'].map(tone =>
            dashboardStyles.getPropertyValue(`--dashboard-${tone}`).trim()
        );
        const [navy, gold, teal] = reguColors;
        const muted = dashboardStyles.getPropertyValue('--dashboard-muted').trim();
        const gridColor = dashboardStyles.getPropertyValue('--dashboard-border').trim();
        const formatOrderCount = value => Number(value || 0).toLocaleString('id-ID');


        const formatRupiah = (value) => `Rp ${Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 })}`;
        const compactRupiah = (value) => {
            const number = Number(value || 0);
            if (number >= 1000000000000) return `Rp ${(number / 1000000000000).toLocaleString('id-ID')} T`;
            if (number >= 1000000000) return `Rp ${(number / 1000000000).toLocaleString('id-ID')} M`;
            if (number >= 1000000) return `Rp ${(number / 1000000).toLocaleString('id-ID')} jt`;
            if (number >= 1000) return `Rp ${(number / 1000).toLocaleString('id-ID')} rb`;
            return formatRupiah(number);
        };
        const completionCenterText = {
            id: 'workshopCompletionCenterText',
            afterDraw(chart) {
                const center = chart.getDatasetMeta(0)?.data?.[0];

                if (!center) return;

                const { ctx } = chart;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = muted;
                ctx.font = '700 11px sans-serif';
                ctx.fillText('PENYELESAIAN', center.x, center.y - 15);
                ctx.fillStyle = navy;
                ctx.font = '800 30px sans-serif';
                ctx.fillText(`${Number(summary.completion_percentage || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`, center.x, center.y + 12);
                ctx.restore();
            },
        };

        if (completionCanvas) {
            const completionLabels = ['Selesai', 'Belum Selesai'];
            const completionValues = [Number(summary.completed || 0), Number(summary.incomplete || 0)];
            new Chart(completionCanvas, {
                type: 'doughnut',
                data: {
                    labels: completionLabels.map((label, index) => `${label} (${formatOrderCount(completionValues[index])})`),
                    datasets: [{
                        data: completionValues,
                        backgroundColor: [teal, '#d5e5e0'],
                        borderWidth: 0,
                        hoverOffset: 3,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '70%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                boxHeight: 10,
                                usePointStyle: true,
                                padding: 18,
                                color: navy,
                                font: { size: 11, weight: '600' },
                            },
                        },
                        tooltip: {
                            callbacks: {
                                label: context => `${completionLabels[context.dataIndex]}: ${formatOrderCount(context.raw)} order`,
                            },
                        },
                    },
                },
                plugins: [completionCenterText],
            });
        }

        reguCanvases.forEach((canvas, index) => {
            const regu = reguSummary[index] || {};
            const values = [
                Number(regu.in_progress || 0),
                Number(regu.completed || 0),
                Number(regu.total || 0),
            ];
            const valueLabels = {
                id: `workshopReguValueLabels${index}`,
                afterDatasetsDraw(chart) {
                    const { ctx, chartArea } = chart;
                    const bars = chart.getDatasetMeta(0)?.data || [];

                    ctx.save();
                    ctx.fillStyle = navy;
                    ctx.font = '700 10px sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'bottom';
                    bars.forEach((bar, barIndex) => {
                        ctx.fillText(formatOrderCount(values[barIndex]), bar.x, Math.max(bar.y - 4, chartArea.top + 10));
                    });
                    ctx.restore();
                },
            };

            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: [['ORDER', 'PROSES'], ['ORDER', 'SELESAI'], ['TOTAL', 'ORDER']],
                    datasets: [{
                        data: values,
                        backgroundColor: [teal, gold, navy],
                        maxBarThickness: 36,
                        borderRadius: 5,
                        barPercentage: 0.72,
                        categoryPercentage: 0.8,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 12 } },
                    scales: {
                        x: {
                            border: { color: gridColor },
                            grid: { display: false },
                            ticks: {
                                color: muted,
                                font: { size: 9, weight: '700' },
                                maxRotation: 0,
                                minRotation: 0,
                            },
                        },
                        y: {
                            beginAtZero: true,
                            grace: '20%',
                            display: false,
                        },
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: context => `${formatOrderCount(context.raw)} order`,
                            },
                        },
                    },
                },
                plugins: [valueLabels],
            });
        });

        if (trendCanvas) {
            const reguTrendDatasets = reguSummary.map((regu, index) => ({
                label: regu.name,
                data: trend.map(item => Number(item.regu?.[regu.name]?.completion_percentage || 0)),
                borderColor: reguColors[index] || navy,
                backgroundColor: reguColors[index] || navy,
                pointBackgroundColor: reguColors[index] || navy,
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 3,
                pointHoverRadius: 5,
                borderWidth: 2,
                tension: 0.3,
                fill: false,
            }));
            new Chart(trendCanvas, {
                type: 'line',
                data: {
                    labels: trend.map(item => item.label),
                    datasets: [
                        ...reguTrendDatasets,
                        {
                            label: `Target ${Number(summary.completion_target || 0)}%`,
                            data: trend.map(() => Number(summary.completion_target || 0)),
                            borderColor: '#c43a3f',
                            pointStyle: 'line',
                            borderDash: [7, 5],
                            borderWidth: 2,
                            pointRadius: 0,
                            tension: 0,
                            workshopTarget: true,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'nearest', intersect: false },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: { color: muted, font: { size: 10, weight: '600' } },
                        },
                        y: {
                            beginAtZero: true,
                            max: 100,
                            border: { display: false },
                            grid: { color: gridColor },
                            ticks: { color: muted, callback: value => `${value}%` },
                        },
                    },
                    plugins: {
                        legend: {
                            labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, color: muted, font: { size: 10, weight: '600' } },
                        },
                        tooltip: {
                            callbacks: {
                                title: items => trend[items[0]?.dataIndex]?.period_label || '',
                                label: context => {
                                    const point = trend[context.dataIndex] || {};

                                    if (context.dataset.workshopTarget) {
                                        return `Target: ${Number(point.target || summary.completion_target || 0).toLocaleString('id-ID')}%`;
                                    }

                                    const metric = point.regu?.[context.dataset.label] || {};

                                    return [
                                        context.dataset.label,
                                        `Total Order : ${Number(metric.total || 0).toLocaleString('id-ID')}`,
                                        `Selesai : ${Number(metric.completed || 0).toLocaleString('id-ID')}`,
                                        `Belum Selesai : ${Number(metric.incomplete || 0).toLocaleString('id-ID')}`,
                                        `Penyelesaian : ${Number(metric.completion_percentage || 0).toLocaleString('id-ID')}%`,
                                    ];
                                },
                            },
                        },
                    },
                },
            });
        }

        if (workValueCanvas) {
            new Chart(workValueCanvas, {
                type: 'line',
                data: {
                    labels: monthlyWorkValues.map(item => item.label),
                    datasets: reguSummary.map((regu, index) => ({
                        label: regu.name,
                        data: monthlyWorkValues.map(item => Number(item.regu?.[regu.name] || 0)),
                        borderColor: reguColors[index] || navy,
                        backgroundColor: reguColors[index] || navy,
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        borderWidth: 2,
                        tension: 0.3,
                        fill: false,
                    })),
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'nearest', intersect: false },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: { color: muted, font: { size: 10, weight: '600' } },
                        },
                        y: {
                            beginAtZero: true,
                            border: { display: false },
                            grid: { color: gridColor },
                            ticks: { color: muted, callback: value => compactRupiah(value) },
                        },
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, color: muted, font: { size: 10, weight: '600' } },
                        },
                        tooltip: {
                            callbacks: {
                                title: items => monthlyWorkValues[items[0]?.dataIndex]?.period_label || '',
                                label: context => [
                                    context.dataset.label,
                                    `Nilai Pekerjaan: ${formatRupiah(context.raw)}`,
                                ],
                            },
                        },
                    },
                },
            });
        }
