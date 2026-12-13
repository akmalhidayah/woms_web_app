<style>
    main:has(.finance-dashboard) {
        background: #f2f5fa;
    }

    .finance-dashboard {
        --finance-navy: #112949;
        --finance-teal: #106f72;
        --finance-blue: #28557d;
        --finance-gold: #c88b27;
        --finance-ink: #10243e;
        --finance-muted: #596b84;
        --finance-border: #dce4ee;
        --finance-gap: clamp(0.75rem, 1.4vw, 1.1rem);
        --finance-padding: clamp(0.85rem, 1.4vw, 1.35rem);
        container-type: inline-size;
        color: var(--finance-ink);
    }

    .finance-hero {
        display: grid;
        align-items: center;
        gap: 0.9rem 1.15rem;
        padding: var(--finance-padding);
        border: 1px solid #203c61;
        border-radius: 1.05rem;
        color: #fff;
        background: var(--finance-navy);
        background-image:
            linear-gradient(90deg, #102746 0%, #102746 40%, rgb(18 45 80 / 94%) 68%, rgb(35 42 58 / 78%) 100%),
            url('{{ asset('assets/branding/illustrations/bg-login.jpg') }}');
        background-position: center, right 40%;
        background-size: cover;
    }

    .finance-hero-intro {
        display: flex;
        align-items: center;
        gap: clamp(0.55rem, 1.05vw, 0.85rem);
        min-width: 0;
    }

    .finance-hero-icon,
    .finance-panel-icon {
        display: grid;
        flex: none;
        place-items: center;
    }

    .finance-hero-icon {
        width: clamp(2.3rem, 4vw, 2.75rem);
        aspect-ratio: 1;
        border: 1px solid rgb(255 255 255 / 15%);
        border-radius: 0.75rem;
        background: rgb(255 255 255 / 10%);
        color: #62e9da;
    }

    .finance-dashboard-picker {
        position: relative;
        width: fit-content;
        max-width: 100%;
    }

    .finance-dashboard .finance-dashboard-picker select {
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

    .finance-dashboard-picker option {
        background: #fff;
        color: var(--finance-ink);
    }

    .finance-dashboard-picker > :is(svg, i) {
        position: absolute;
        top: 50%;
        right: 0.1rem;
        translate: 0 -50%;
        color: #c8d4e4;
    }

    .finance-hero-intro p {
        margin-top: 0.15rem;
        color: #c8d4e4;
        font-size: clamp(0.72rem, 1.03cqw, 0.9rem);
    }

    .finance-hero-filters,
    .finance-month-filters {
        display: grid;
        align-items: end;
        gap: 0.55rem 0.7rem;
        min-width: 0;
    }

    .finance-hero-filters {
        grid-template-columns: minmax(0, 1fr) minmax(8.45rem, 0.34fr);
    }

    .finance-filter {
        display: grid;
        min-width: 0;
        gap: 0.35rem;
    }

    .finance-filter span,
    .finance-label,
    .finance-contract-label {
        color: var(--finance-muted);
        font-size: 0.72rem;
        font-weight: 700;
        line-height: 1.35;
        text-transform: uppercase;
    }

    .finance-hero .finance-filter span,
    .finance-contract-period {
        color: #c8d4e4;
    }

    .finance-dashboard .finance-filter select {
        width: 100%;
        min-width: 0;
        min-height: 1.95rem;
        border: 1px solid var(--finance-border);
        border-radius: 0.375rem !important;
        padding: 0.25rem 0.45rem !important;
        background-color: #f6f8fb;
        color: var(--finance-ink);
        font-size: 0.86rem !important;
        font-weight: 650;
        text-overflow: ellipsis;
    }

    .finance-hero .finance-filter select {
        background-color: #fff;
    }

    .finance-dashboard :is(select, button):focus-visible {
        outline: 2px solid #278a8f;
        outline-offset: 2px;
    }

    .finance-hero :is(select, button):focus-visible {
        outline-color: #62e9da;
    }

    .finance-contract {
        min-width: 0;
        padding-top: 0.65rem;
        border-top: 1px solid rgb(217 230 246 / 28%);
    }

    .finance-contract-label {
        color: #ffd45b;
    }

    .finance-contract-period {
        margin-top: 0.2rem;
        font-size: 0.76rem;
        text-transform: uppercase;
    }

    .finance-contract-amount {
        color: #fff;
        font-size: clamp(1.32rem, 2cqw, 1.85rem);
        font-weight: 800;
        line-height: 1.18;
        overflow-wrap: anywhere;
    }

    .finance-content,
    .finance-columns,
    .finance-column {
        display: grid;
        gap: var(--finance-gap);
        min-width: 0;
    }

    .finance-column {
        align-content: start;
    }

    .finance-panel {
        --panel-accent: var(--finance-navy);
        --panel-border: var(--finance-border);
        min-width: 0;
        padding: var(--finance-padding);
        border: 1px solid var(--panel-border);
        border-radius: 1.05rem;
        background: #fff;
    }

    .finance-panel:is(.finance-panel-navy, .finance-panel-mint, .finance-panel-blue, .finance-panel-gold) {
        border-top: 3px solid var(--panel-accent);
    }

    .finance-panel-mint {
        --panel-accent: var(--finance-teal);
        --panel-border: #cce9df;
        background: #f0faf6;
    }

    .finance-panel-blue {
        --panel-border: #d5e1ef;
        background: #f2f6fc;
    }

    .finance-panel-gold {
        --panel-accent: var(--finance-gold);
        --panel-border: #ebd7af;
        background: #fcf6e9;
    }

    .finance-heading {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        min-width: 0;
        color: var(--finance-ink);
        font-size: clamp(0.84rem, 1.22cqw, 1rem);
        font-weight: 800;
        line-height: 1.3;
        text-transform: uppercase;
    }

    .finance-heading-mark::before {
        width: 0.25rem;
        height: 1.05rem;
        flex: none;
        border-radius: 1rem;
        background: var(--finance-navy);
        content: '';
    }

    .finance-heading > svg {
        flex: none;
    }

    .finance-panel-icon {
        width: 2rem;
        height: 2rem;
        border-radius: 0.55rem;
        background: var(--panel-accent);
        color: #fff;
    }

    .finance-panel-gold .finance-panel-icon {
        background: #9a6618;
    }

    .finance-kpis {
        display: grid;
        gap: clamp(0.65rem, 1.22cqw, 0.95rem);
        margin-top: 0.9rem;
    }

    .finance-tile-navy {
        --tile-background: linear-gradient(135deg, #102846, #193c63);
        --tile-label: #dbe6f4;
        --tile-bar: #5de6d3;
    }

    .finance-tile-teal {
        --tile-background: linear-gradient(135deg, #10696d, #137d7e);
        --tile-label: #d4f8f1;
        --tile-bar: #a7f3d7;
    }

    .finance-tile-blue {
        --tile-background: linear-gradient(135deg, #1c3b5b, #2a517b);
        --tile-label: #dce9f7;
        --tile-bar: #a0cbff;
    }

    .finance-tile-gold {
        --tile-background: linear-gradient(135deg, #fbf1dd, #f5e4c2);
        --tile-label: #88500c;
        --tile-bar: #a86e19;
        --tile-ink: var(--finance-ink);
        --tile-border: #e8cc99;
        --tile-track: rgb(156 107 36 / 20%);
        --tile-pill: #fff;
    }

    .finance-tile-negative {
        --tile-background: #fff1f2;
        --tile-label: #9f1239;
        --tile-bar: #be123c;
        --tile-ink: #9f1239;
        --tile-border: #fecdd3;
        --tile-track: #fecdd3;
        --tile-pill: #fff;
    }

    .finance-kpi,
    .finance-status-tile {
        display: grid;
        gap: 0.6rem;
        min-width: 0;
        padding: clamp(0.7rem, 1.3cqw, 1.05rem);
        background: var(--tile-background);
        color: var(--tile-ink, #fff);
    }

    .finance-kpi {
        align-content: space-between;
        border: 1px solid var(--tile-border, transparent);
        border-radius: 0.8rem;
    }

    .finance-tile-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.25rem 0.4rem;
    }

    .finance-tile-header :is(h3, h4) {
        flex: 1 1 5rem;
        color: var(--tile-label);
        font-size: 0.74rem;
        font-weight: 750;
        line-height: 1.3;
        text-transform: uppercase;
    }

    .finance-percent {
        padding: 0.16rem 0.45rem;
        border: 1px solid var(--tile-border, transparent);
        border-radius: 10rem;
        background: var(--tile-pill, rgb(255 255 255 / 15%));
        color: var(--tile-label);
        font-size: 0.68rem;
        font-weight: 700;
    }

    .finance-kpi-amount,
    .finance-status-amount {
        font-size: clamp(1.05rem, 1.78cqw, 1.55rem);
        font-weight: 800;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }

    .finance-kpi-track {
        overflow: hidden;
        height: 0.38rem;
        margin-top: 0.2rem;
        border-radius: 1rem;
        background: var(--tile-track, rgb(255 255 255 / 18%));
    }

    .finance-kpi-track span {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: var(--tile-bar);
    }

    .finance-maintenance {
        display: grid;
        align-items: center;
        gap: 0.95rem;
        margin-top: 1rem;
    }

    .finance-target {
        min-width: 0;
        text-align: center;
    }

    .finance-target-amount {
        margin-top: 0.2rem;
        font-size: clamp(1rem, 1.45cqw, 1.25rem);
        font-weight: 800;
        overflow-wrap: anywhere;
    }

    .finance-gauge {
        display: grid;
        place-items: center;
        width: clamp(6.8rem, 11cqw, 8.25rem);
        aspect-ratio: 1;
        margin: 0.85rem auto;
        padding: 0.58rem;
        border-radius: 50%;
        background: conic-gradient(var(--finance-teal) var(--finance-usage), #d6eee5 0);
    }

    .finance-gauge-center {
        display: grid;
        place-content: center;
        width: 100%;
        height: 100%;
        border-radius: 50%;
        background: #f0faf6;
    }

    .finance-usage-amount {
        color: var(--finance-teal);
        font-size: clamp(1.25rem, 2cqw, 1.65rem);
        font-weight: 800;
        line-height: 1.15;
    }

    .finance-negative {
        color: #a1193c;
    }

    .finance-maintenance-summary {
        min-width: 0;
    }

    .finance-maintenance-summary h3 {
        color: var(--finance-teal);
    }

    .finance-maintenance-summary dl {
        display: grid;
        gap: 0.55rem;
        margin-top: 0.5rem;
    }

    .finance-maintenance-summary dl div,
    .finance-category-totals div {
        min-width: 0;
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--panel-border);
        border-radius: 0.65rem;
        background: #fff;
    }

    .finance-maintenance-summary dl div {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.25rem 0.6rem;
    }

    .finance-maintenance-summary dt {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        color: #42536a;
        font-size: 0.84rem;
        font-weight: 650;
    }

    .finance-maintenance-summary dt::before {
        width: 0.48rem;
        height: 0.48rem;
        flex: none;
        border-radius: 50%;
        background: var(--finance-navy);
        content: '';
    }

    .finance-maintenance-summary dl div:first-child dt::before {
        background: var(--finance-blue);
    }

    .finance-maintenance-summary dl div:nth-child(2) dt::before {
        background: var(--finance-teal);
    }

    .finance-maintenance-summary dd,
    .finance-category-totals dd {
        font-size: clamp(0.92rem, 1.22cqw, 1.14rem);
        font-weight: 800;
        overflow-wrap: anywhere;
    }

    .finance-maintenance-summary dl div:nth-child(2) dd,
    .finance-category-totals div:nth-child(2) dd {
        color: var(--finance-teal);
    }

    .finance-monitoring {
        margin-top: 1rem;
        padding-top: 0.95rem;
        border-top: 1px solid var(--panel-border);
    }

    .finance-monitoring > h3 {
        font-size: 0.77rem;
        font-weight: 800;
        text-transform: uppercase;
    }

    .finance-status-tiles {
        display: grid;
        overflow: hidden;
        margin-top: 0.6rem;
        border: 1px solid var(--panel-border);
        border-radius: 0.75rem;
    }

    .finance-status-tile {
        gap: 0.4rem;
    }

    .finance-category-totals {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.55rem;
        margin: 0.85rem 0 1rem;
    }

    .finance-category-totals dd {
        margin-top: 0.35rem;
    }

    .finance-panel-gold .finance-label {
        color: #88500c;
    }

    .finance-monthly-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.45rem;
        margin-bottom: 0.75rem;
    }

    .finance-monthly-total {
        padding: 0.25rem 0.65rem;
        border: 1px solid var(--finance-border);
        border-radius: 0.45rem;
        background: #f2f6fc;
        font-size: 0.92rem;
        font-weight: 800;
    }

    .finance-month-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .finance-apply {
        grid-column: 1 / -1;
        min-height: 1.95rem;
        padding: 0.35rem 0.85rem;
        border-radius: 0.48rem;
        background: var(--finance-navy);
        color: #fff;
        font-size: 0.8rem;
        font-weight: 700;
        cursor: pointer;
    }

    .finance-apply:hover {
        background: var(--finance-blue);
    }

    .finance-apply:disabled {
        opacity: 0.65;
        cursor: default;
    }

    .finance-chart {
        position: relative;
        width: 100%;
        min-width: 0;
        overflow: hidden;
        margin-top: 0.75rem;
    }

    .finance-chart canvas {
        max-width: 100%;
    }

    .finance-chart-monthly {
        height: clamp(14rem, 21cqw, 19rem);
    }

    .finance-chart-outstanding {
        height: clamp(10rem, 16cqw, 12rem);
    }

    .finance-chart-key {
        width: 0.6rem;
        height: 0.6rem;
        border-radius: 0.15rem;
        background: var(--finance-navy);
    }

    .finance-chart-key-teal {
        background: var(--finance-teal);
    }

    @container (min-width: 30rem) {
        .finance-kpis,
        .finance-status-tiles {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .finance-month-filters {
            grid-template-columns: repeat(2, minmax(0, 1fr)) auto;
        }

        .finance-apply {
            grid-column: auto;
        }
    }

    @container (min-width: 40rem) {
        .finance-hero {
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        }

        .finance-contract {
            grid-column: 1 / -1;
        }

        .finance-maintenance {
            grid-template-columns: minmax(0, 0.75fr) minmax(0, 1fr);
        }
    }

    @container (min-width: 56rem) {
        .finance-hero {
            grid-template-columns: minmax(0, 1.05fr) minmax(0, 1.08fr) auto;
        }

        .finance-contract {
            grid-column: auto;
            padding: 0 0 0 1.05rem;
            border-top: 0;
            border-left: 1px solid rgb(217 230 246 / 28%);
            text-align: right;
        }

        .finance-kpis {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }

        .finance-columns {
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
        }
    }
</style>
