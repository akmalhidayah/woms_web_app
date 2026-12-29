<section class="woms-exec-hero" aria-label="Header & Filter Stock">
    <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
        <div class="flex items-center gap-3.5">
            <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                <i data-lucide="package-open" class="h-5 w-5" aria-hidden="true"></i>
            </span>
            <div class="min-w-0 space-y-2">
                <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">STOCK</h1>
                {{ $slot ?? '' }}
                @isset($stockFilterHtml)
                    {!! $stockFilterHtml !!}
                @endisset
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-3 xl:border-t-0 xl:pt-0">
            @include('admin.appsheet.partials.google-connection', ['googleReturnTo' => 'stock'])
        </div>
    </div>
</section>
