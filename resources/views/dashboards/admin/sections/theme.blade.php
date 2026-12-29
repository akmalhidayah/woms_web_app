<style>
    main:has(.dashboard-theme) {
        background: #f2f5fa;
    }

    .dashboard-theme {
        --dashboard-navy: #112949;
        --dashboard-teal: #106f72;
        --dashboard-blue: #28557d;
        --dashboard-gold: #c88b27;
        --dashboard-ink: #10243e;
        --dashboard-muted: #596b84;
        --dashboard-border: #dce4ee;
        --dashboard-gap: clamp(0.75rem, 1.4vw, 1.1rem);
        --dashboard-padding: clamp(0.85rem, 1.4vw, 1.35rem);
        container-type: inline-size;
        color: var(--dashboard-ink);
    }

    .dashboard-hero {
        --hero-blue: #0d1f38;
        display: grid;
        align-items: center;
        gap: 0.9rem 1.15rem;
        padding: var(--dashboard-padding);
        border: 1px solid rgb(255 255 255 / 12%);
        border-radius: 1.05rem;
        color: #fff;
        background-color: var(--hero-blue);
        background-image:
            linear-gradient(90deg, #0d1f38 0%, #0f2442 35%, rgb(19 44 78 / 93%) 70%, rgb(25 56 96 / 82%) 100%),
            url('{{ asset('assets/branding/illustrations/bg-login.jpg') }}');
        background-position: center, right 40%;
        background-size: cover;
    }

    @media (min-width: 64rem) {
        .dashboard-hero {
            position: sticky;
            top: 3.75rem;
            z-index: 10;
        }
    }

    .dashboard-hero-intro {
        display: flex;
        align-items: center;
        gap: clamp(0.55rem, 1.05vw, 0.85rem);
        min-width: 0;
    }

    .dashboard-hero-icon,
    .dashboard-panel-icon {
        display: grid;
        flex: none;
        place-items: center;
    }

    .dashboard-hero-icon {
        width: clamp(2.3rem, 4vw, 2.75rem);
        aspect-ratio: 1;
        border: 1px solid rgb(255 255 255 / 15%);
        border-radius: 0.75rem;
        background: rgb(255 255 255 / 10%);
        color: #62e9da;
    }

    .dashboard-picker {
        position: relative;
        width: fit-content;
        max-width: 100%;
    }

    .dashboard-theme .dashboard-picker select {
        width: 24ch;
        max-width: 100%;
        appearance: none;
        border: 0;
        padding: 0.2rem 1.5rem 0.2rem 0 !important;
        background: transparent;
        color: #fff;
        font-size: clamp(0.86rem, 1.45cqw, 1.25rem) !important;
        font-weight: 800;
        line-height: 1.25;
        text-overflow: ellipsis;
        cursor: pointer;
    }

    .dashboard-picker option {
        background: #fff;
        color: var(--dashboard-ink);
    }

    .dashboard-picker > :is(svg, i) {
        position: absolute;
        top: 50%;
        right: 0.1rem;
        translate: 0 -50%;
        color: #c8d4e4;
    }

    .dashboard-hero-intro p {
        margin-top: 0.15rem;
        color: #cbd5e1;
        font-size: clamp(0.72rem, 1.03cqw, 0.9rem);
    }

    .dashboard-hero-filters,
    .dashboard-month-filters {
        display: grid;
        align-items: end;
        gap: 0.55rem 0.7rem;
        min-width: 0;
    }

    .dashboard-hero-filters {
        grid-template-columns: minmax(0, 1fr) minmax(8.45rem, 0.34fr);
    }

    .dashboard-filter {
        display: grid;
        min-width: 0;
        gap: 0.35rem;
    }

    .dashboard-filter span,
    .dashboard-label,
    .dashboard-contract-label {
        color: var(--dashboard-muted);
        font-size: 0.72rem;
        font-weight: 700;
        line-height: 1.35;
        text-transform: uppercase;
    }

    .dashboard-hero .dashboard-filter span,
    .dashboard-contract-period {
        color: #d6e2f2;
    }

    .dashboard-theme .dashboard-filter select {
        width: 100%;
        min-width: 0;
        min-height: 1.95rem;
        border: 1px solid var(--dashboard-border);
        border-radius: 0.375rem !important;
        padding: 0.25rem 0.45rem !important;
        background-color: #f6f8fb;
        color: var(--dashboard-ink);
        font-size: 0.86rem !important;
        font-weight: 650;
        text-overflow: ellipsis;
    }

    .dashboard-hero .dashboard-filter select {
        background-color: #fff;
    }

    .dashboard-theme :is(select, button):focus-visible {
        outline: 2px solid #278a8f;
        outline-offset: 2px;
    }

    .dashboard-hero :is(select, button):focus-visible {
        outline-color: #62e9da;
    }

    .dashboard-contract {
        min-width: 0;
        padding-top: 0.65rem;
        border-top: 1px solid rgb(217 230 246 / 28%);
    }

    .dashboard-contract-label {
        color: #ffd45b;
    }

    .dashboard-contract-period {
        margin-top: 0.2rem;
        font-size: 0.76rem;
        text-transform: uppercase;
    }

    .dashboard-contract-amount {
        color: #fff;
        font-size: clamp(1.32rem, 2cqw, 1.85rem);
        font-weight: 800;
        line-height: 1.18;
        overflow-wrap: anywhere;
    }

    .dashboard-content,
    .dashboard-columns,
    .dashboard-column {
        display: grid;
        gap: var(--dashboard-gap);
        min-width: 0;
    }

    .dashboard-column {
        align-content: start;
    }

    .dashboard-panel {
        --panel-accent: var(--dashboard-navy);
        --panel-border: var(--dashboard-border);
        min-width: 0;
        padding: var(--dashboard-padding);
        border: 1px solid var(--panel-border);
        border-radius: 1.05rem;
        background: #fff;
    }

    .dashboard-panel-mint {
        --panel-accent: var(--dashboard-teal);
        --panel-border: #cce9df;
        background: #f0faf6;
    }

    .dashboard-panel-blue {
        --panel-border: #d5e1ef;
        background: #f2f6fc;
    }

    .dashboard-panel-gold {
        --panel-accent: var(--dashboard-gold);
        --panel-border: #ebd7af;
        background: #fcf6e9;
    }

    .dashboard-heading {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        min-width: 0;
        color: var(--dashboard-ink);
        font-size: clamp(0.84rem, 1.22cqw, 1rem);
        font-weight: 800;
        line-height: 1.3;
        text-transform: uppercase;
    }

    .dashboard-heading-mark::before {
        width: 0.25rem;
        height: 1.05rem;
        flex: none;
        border-radius: 1rem;
        background: var(--dashboard-navy);
        content: '';
    }

    .dashboard-heading > svg {
        flex: none;
    }

    .dashboard-panel-icon {
        width: 2rem;
        height: 2rem;
        border-radius: 0.55rem;
        background: var(--panel-accent);
        color: #fff;
    }

    .dashboard-panel-gold .dashboard-panel-icon {
        background: #9a6618;
    }

    .dashboard-kpis {
        display: grid;
        gap: clamp(0.65rem, 1.22cqw, 0.95rem);
        margin-top: 0.9rem;
    }

    .dashboard-tile-navy {
        --tile-background: linear-gradient(135deg, #102846, #193c63);
        --tile-label: #dbe6f4;
        --tile-bar: #5de6d3;
    }

    .dashboard-tile-teal {
        --tile-background: linear-gradient(135deg, #10696d, #137d7e);
        --tile-label: #d4f8f1;
        --tile-bar: #a7f3d7;
    }

    .dashboard-tile-blue {
        --tile-background: linear-gradient(135deg, #1c3b5b, #2a517b);
        --tile-label: #dce9f7;
        --tile-bar: #a0cbff;
    }

    .dashboard-tile-gold {
        --tile-background: linear-gradient(135deg, #fbf1dd, #f5e4c2);
        --tile-label: #88500c;
        --tile-bar: #a86e19;
        --tile-ink: var(--dashboard-ink);
        --tile-border: #e8cc99;
        --tile-track: rgb(156 107 36 / 20%);
        --tile-pill: #fff;
    }

    .dashboard-tile-negative {
        --tile-background: #fff1f2;
        --tile-label: #9f1239;
        --tile-bar: #be123c;
        --tile-ink: #9f1239;
        --tile-border: #fecdd3;
        --tile-track: #fecdd3;
        --tile-pill: #fff;
    }

    .dashboard-kpi,
    .dashboard-status-tile {
        display: grid;
        gap: 0.6rem;
        min-width: 0;
        padding: clamp(0.7rem, 1.3cqw, 1.05rem);
        background: var(--tile-background);
        color: var(--tile-ink, #fff);
    }

    .dashboard-kpi {
        align-content: space-between;
        border: 1px solid var(--tile-border, transparent);
        border-radius: 0.8rem;
    }

    .dashboard-tile-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.25rem 0.4rem;
    }

    .dashboard-tile-header :is(h3, h4) {
        flex: 1 1 5rem;
        color: var(--tile-label);
        font-size: 0.74rem;
        font-weight: 750;
        line-height: 1.3;
        text-transform: uppercase;
    }

    .dashboard-percent {
        padding: 0.16rem 0.45rem;
        border: 1px solid var(--tile-border, transparent);
        border-radius: 10rem;
        background: var(--tile-pill, rgb(255 255 255 / 15%));
        color: var(--tile-label);
        font-size: 0.68rem;
        font-weight: 700;
    }

    .dashboard-kpi-amount,
    .dashboard-status-amount {
        font-size: clamp(1.05rem, 1.78cqw, 1.55rem);
        font-weight: 800;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }

    .dashboard-kpi-track {
        overflow: hidden;
        height: 0.38rem;
        margin-top: 0.2rem;
        border-radius: 1rem;
        background: var(--tile-track, rgb(255 255 255 / 18%));
    }

    .dashboard-kpi-track span {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: var(--tile-bar);
    }

    .dashboard-maintenance {
        display: grid;
        align-items: center;
        gap: 0.95rem;
        margin-top: 1rem;
    }

    .dashboard-target {
        min-width: 0;
        text-align: center;
    }

    .dashboard-target-amount {
        margin-top: 0.2rem;
        font-size: clamp(1rem, 1.45cqw, 1.25rem);
        font-weight: 800;
        overflow-wrap: anywhere;
    }

    .dashboard-gauge {
        display: grid;
        place-items: center;
        width: clamp(6.8rem, 11cqw, 8.25rem);
        aspect-ratio: 1;
        margin: 0.85rem auto;
        padding: 0.58rem;
        border-radius: 50%;
        background: conic-gradient(var(--dashboard-teal) var(--dashboard-usage), #d6eee5 0);
    }

    .dashboard-gauge-center {
        display: grid;
        place-content: center;
        width: 100%;
        height: 100%;
        border-radius: 50%;
        background: #f0faf6;
    }

    .dashboard-usage-amount {
        color: var(--dashboard-teal);
        font-size: clamp(1.25rem, 2cqw, 1.65rem);
        font-weight: 800;
        line-height: 1.15;
    }

    .dashboard-negative {
        color: #a1193c;
    }

    .dashboard-maintenance-summary {
        min-width: 0;
    }

    .dashboard-maintenance-summary h3 {
        color: var(--dashboard-teal);
    }

    .dashboard-maintenance-summary dl {
        display: grid;
        gap: 0.55rem;
        margin-top: 0.5rem;
    }

    .dashboard-maintenance-summary dl div,
    .dashboard-category-totals div {
        min-width: 0;
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--panel-border);
        border-radius: 0.65rem;
        background: #fff;
    }

    .dashboard-maintenance-summary dl div {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.25rem 0.6rem;
    }

    .dashboard-maintenance-summary dt {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        color: #42536a;
        font-size: 0.84rem;
        font-weight: 650;
    }

    .dashboard-maintenance-summary dt::before {
        width: 0.48rem;
        height: 0.48rem;
        flex: none;
        border-radius: 50%;
        background: var(--dashboard-navy);
        content: '';
    }

    .dashboard-maintenance-summary dl div:first-child dt::before {
        background: var(--dashboard-blue);
    }

    .dashboard-maintenance-summary dl div:nth-child(2) dt::before {
        background: var(--dashboard-teal);
    }

    .dashboard-maintenance-summary dd,
    .dashboard-category-totals dd {
        font-size: clamp(0.92rem, 1.22cqw, 1.14rem);
        font-weight: 800;
        overflow-wrap: anywhere;
    }

    .dashboard-maintenance-summary dl div:nth-child(2) dd,
    .dashboard-category-totals div:nth-child(2) dd {
        color: var(--dashboard-teal);
    }

    .dashboard-monitoring {
        margin-top: 1rem;
        padding-top: 0.95rem;
        border-top: 1px solid var(--panel-border);
    }

    .dashboard-monitoring > h3 {
        font-size: 0.77rem;
        font-weight: 800;
        text-transform: uppercase;
    }

    .dashboard-status-tiles {
        display: grid;
        overflow: hidden;
        margin-top: 0.6rem;
        border: 1px solid var(--panel-border);
        border-radius: 0.75rem;
    }

    .dashboard-status-tile {
        gap: 0.4rem;
    }

    .dashboard-category-totals {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.55rem;
        margin: 0.85rem 0 1rem;
    }

    .dashboard-category-totals dd {
        margin-top: 0.35rem;
    }

    .dashboard-panel-gold .dashboard-label {
        color: #88500c;
    }

    .dashboard-monthly-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.45rem;
        margin-bottom: 0.75rem;
    }

    .dashboard-monthly-total {
        padding: 0.25rem 0.65rem;
        border: 1px solid var(--dashboard-border);
        border-radius: 0.45rem;
        background: #f2f6fc;
        font-size: 0.92rem;
        font-weight: 800;
    }

    .dashboard-month-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .dashboard-apply {
        grid-column: 1 / -1;
        min-height: 1.95rem;
        padding: 0.35rem 0.85rem;
        border-radius: 0.48rem;
        background: var(--dashboard-navy);
        color: #fff;
        font-size: 0.8rem;
        font-weight: 700;
        cursor: pointer;
    }

    .dashboard-apply:hover {
        background: var(--dashboard-blue);
    }

    .dashboard-apply:disabled {
        opacity: 0.65;
        cursor: default;
    }

    .dashboard-chart {
        position: relative;
        width: 100%;
        min-width: 0;
        overflow: hidden;
        margin-top: 0.75rem;
    }

    .dashboard-chart canvas {
        max-width: 100%;
    }

    .dashboard-chart-monthly {
        height: clamp(14rem, 21cqw, 19rem);
    }

    .dashboard-chart-outstanding {
        height: clamp(10rem, 16cqw, 12rem);
    }

    .dashboard-chart-key {
        width: 0.6rem;
        height: 0.6rem;
        border-radius: 0.15rem;
        background: var(--dashboard-navy);
    }

    .dashboard-chart-key-teal {
        background: var(--dashboard-teal);
    }

    @container (min-width: 30rem) {
        .dashboard-kpis,
        .dashboard-status-tiles {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .dashboard-month-filters {
            grid-template-columns: repeat(2, minmax(0, 1fr)) auto;
        }

        .dashboard-apply {
            grid-column: auto;
        }
    }

    @container (min-width: 40rem) {
        .dashboard-hero-finance {
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        }

        .dashboard-contract {
            grid-column: 1 / -1;
        }

        .dashboard-maintenance {
            grid-template-columns: minmax(0, 0.75fr) minmax(0, 1fr);
        }
    }

    .overhaul-panel {
        display: flex;
        flex-direction: column;
    }

    .overhaul-panel > div {
        flex: 1 1 auto;
        min-height: 15rem;
    }

    @container (min-width: 56rem) {
        .dashboard-hero-finance {
            grid-template-columns: minmax(0, 1.05fr) minmax(0, 1.08fr) auto;
        }

        .dashboard-contract {
            grid-column: auto;
            padding: 0 0 0 1.05rem;
            border-top: 0;
            border-left: 1px solid rgb(217 230 246 / 28%);
            text-align: right;
        }

        .dashboard-kpis {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }

        .dashboard-columns {
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
        }

        .right-cost-column {
            align-content: stretch;
            grid-template-rows: repeat(2, minmax(0, 1fr));
        }

        .right-cost-column > .dashboard-panel {
            display: flex;
            flex-direction: column;
        }

        .right-cost-column > .dashboard-panel > section {
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
            min-height: 0;
        }

        .right-cost-column .dashboard-chart-outstanding {
            flex: 1 1 auto;
            height: auto;
            min-height: clamp(12rem, 18cqw, 15rem);
        }
    }
</style>
