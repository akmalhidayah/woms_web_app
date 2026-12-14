<style>
    .workshop-hero .dashboard-picker select {
        width: 30ch;
    }

    .workshop-hero-filters {
        grid-template-columns: minmax(0, 0.7fr) minmax(0, 1fr);
    }

    .workshop-panel-heading {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.55rem 0.8rem;
    }

    .workshop-badge {
        display: inline-flex;
        max-width: 100%;
        padding: 0.25rem 0.65rem;
        border: 1px solid var(--dashboard-border);
        border-radius: 10rem;
        background: #f2f6fc;
        color: var(--dashboard-muted);
        font-size: 0.72rem;
        font-weight: 700;
    }

    .workshop-badge-gold {
        border-color: #ebd7af;
        background: #fcf6e9;
        color: #88500c;
    }

    .workshop-badge-target {
        border-color: #ffc8c8;
        background: #fff1f1;
        color: #ab2529;
    }

    .workshop-badge-mint,
    .workshop-icon-mint {
        border: 1px solid #cce9df;
        background: #f0faf6;
        color: var(--dashboard-teal);
    }

    .workshop-icon-blue {
        border: 1px solid #d5e1ef;
        background: #f2f6fc;
        color: var(--dashboard-navy);
    }

    .dashboard-tile-ocean {
        --tile-background: linear-gradient(135deg, #15506a, #185f78);
        --tile-label: #d7f2fc;
        --tile-bar: #70d2ee;
    }

    .workshop-kpi {
        border-inline-start: 3px solid var(--tile-bar);
    }

    .workshop-kpi h3 {
        color: var(--tile-label);
        font-size: 0.77rem;
        font-weight: 750;
        line-height: 1.25;
        text-transform: uppercase;
    }

    .workshop-kpi-figures {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.2rem 0.65rem;
    }

    .workshop-kpi .dashboard-kpi-amount {
        font-size: clamp(1.35rem, 2.5cqw, 1.9rem);
    }

    .workshop-kpi-figures span {
        color: var(--tile-label);
        font-size: 0.72rem;
        font-weight: 650;
    }

    .workshop-completion-grid,
    .workshop-trend-grid,
    .workshop-regu-grid {
        display: grid;
        min-width: 0;
        gap: var(--dashboard-gap);
    }

    .workshop-regu-grid {
        margin-top: 0.9rem;
    }

    .workshop-regu {
        padding: clamp(0.65rem, 1.1cqw, 1rem);
    }

    .workshop-regu-heading {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.35rem 0.55rem;
    }

    .workshop-regu-heading h3 {
        flex: 1 1 5.5rem;
        font-size: 0.77rem;
        font-weight: 800;
        line-height: 1.25;
        text-transform: uppercase;
    }

    .workshop-regu-rate {
        padding: 0.18rem 0.4rem;
        border: 1px solid var(--panel-border);
        border-radius: 0.45rem;
        background: #fff;
        color: var(--panel-accent);
        font-size: 0.8rem;
        font-weight: 800;
    }

    .dashboard-panel-gold .workshop-regu-rate {
        color: #88500c;
    }

    .workshop-completion-chart {
        max-width: 23rem;
        height: clamp(13rem, 22cqw, 17rem);
        margin: 0.95rem auto 0;
    }

    .workshop-regu-chart {
        height: clamp(10rem, 16cqw, 13rem);
    }

    .workshop-trend-chart {
        height: clamp(14rem, 23cqw, 19rem);
    }

    .workshop-empty-chart {
        display: grid;
        place-items: center;
        min-height: 11rem;
        margin-top: 0.75rem;
        padding: 1rem;
        border: 1px dashed var(--panel-border);
        border-radius: 0.65rem;
        color: var(--dashboard-muted);
        font-size: 0.82rem;
        text-align: center;
    }

    @container (max-width: 26rem) {
        .dashboard-theme .workshop-hero .dashboard-picker select {
            font-size: clamp(0.72rem, 3.55cqw, 0.86rem) !important;
        }
    }

    @container (min-width: 40rem) {
        .workshop-hero {
            grid-template-columns: minmax(0, 1fr) minmax(15rem, 0.4fr);
        }

        .workshop-kpis,
        .workshop-regu-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @container (min-width: 54rem) {
        .workshop-trend-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @container (min-width: 56rem) {
        .workshop-kpis {
            grid-template-columns: repeat(5, minmax(0, 1fr));
        }

        .workshop-completion-grid {
            grid-template-columns: minmax(0, 0.62fr) minmax(0, 1fr);
        }
    }
</style>
