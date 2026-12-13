<script>
    (() => {
        // Livewire executes incoming body scripts after inserting the new dashboard.
        const dashboard = document.currentScript.closest('[data-admin-dashboard]');
        const getElement = id => dashboard.querySelector(`#${id}`);
        const chartStatus = dashboard.querySelector('[data-dashboard-chart-status]');
        const chartMessage = dashboard.querySelector('[data-dashboard-chart-message]');
        const retryButton = dashboard.querySelector('[data-dashboard-chart-retry]');
        const lifecycle = new AbortController();
        let chartRun;
        let Chart;

        const bindSelects = form => {
            form?.querySelectorAll('select').forEach(select => {
                select.addEventListener('change', () => form.submit(), { signal: lifecycle.signal });
            });
        };

        bindSelects(getElement('dashboardTypeForm'));
        bindSelects(getElement('dashboardWorkshopFilter'));
        bindSelects(getElement('dashboardGlobalFilter'));

        function loadChartLibrary(signal) {
            if (window.Chart?.version === '4.5.1') return Promise.resolve(window.Chart);

            return new Promise((resolve, reject) => {
                const script = document.createElement('script');

                const finish = (library) => {
                    window.clearTimeout(timeout);
                    signal.removeEventListener('abort', fail);
                    script.remove();
                    if (library) {
                        resolve(library);
                    } else {
                        reject(new Error('Pustaka grafik gagal dimuat.'));
                    }
                };

                const fail = () => finish(null);
                const timeout = window.setTimeout(fail, 15_000);
                signal.addEventListener('abort', fail, { once: true });
                script.src = dashboard.dataset.chartSrc;
                script.onload = () => finish(window.Chart);
                script.onerror = fail;
                document.head.appendChild(script);
            });
        }

        function renderCharts(Chart, signal) {
            @if ($activeDashboard === 'bengkel')
                @include('dashboards.admin.scripts.pekerjaan-bengkel')
            @else
                @include('dashboards.admin.scripts.biaya-jasa')
            @endif
        }

        function stopCharts() {
            chartRun?.abort();
            dashboard.querySelectorAll('canvas').forEach(canvas => Chart?.getChart(canvas)?.destroy());
        }

        async function startCharts() {
            stopCharts();
            chartRun = new AbortController();
            const { signal } = chartRun;
            const applyFilter = getElement('applyMonthlyRealizationFilter');
            if (applyFilter) applyFilter.disabled = true;
            chartStatus.hidden = false;
            retryButton.hidden = true;
            chartMessage.textContent = 'Memuat grafik…';

            try {
                Chart = await loadChartLibrary(signal);
                if (signal.aborted || !dashboard.isConnected) return;

                renderCharts(Chart, signal);
                chartStatus.hidden = true;
            } catch (error) {
                if (signal.aborted || !dashboard.isConnected) return;

                stopCharts();
                if (applyFilter) applyFilter.disabled = true;
                chartMessage.textContent = 'Grafik gagal dimuat.';
                retryButton.hidden = false;
                console.error('Grafik dashboard gagal dimuat.', error);
            }
        }

        document.addEventListener('livewire:navigating', () => {
            stopCharts();
            lifecycle.abort();
        }, { signal: lifecycle.signal, once: true });
        retryButton.addEventListener('click', startCharts, { signal: lifecycle.signal });
        startCharts();
    })();
</script>
