<nav aria-label="Jenis persediaan" class="woms-exec-tab-track no-scrollbar">
    @foreach ([
        'admin.appsheet.stock-consumable.index' => 'Stock Consumable BMS',
        'admin.appsheet.stock-consumable-gudang.index' => 'Stock Consumable Gudang',
        'admin.appsheet.stock-material-bms.index' => 'Stock Material BMS',
        'admin.appsheet.stock-material-gudang.index' => 'Stock Material Gudang',
    ] as $stockRoute => $stockLabel)
        @php
            $isActiveStockTab = request()->routeIs($stockRoute);
        @endphp
        <a
            href="{{ route($stockRoute) }}"
            @if ($isActiveStockTab) aria-current="page" @endif
            class="woms-exec-tab-item transition {{ $isActiveStockTab ? 'woms-exec-tab-item-active' : '' }}"
        >
            {{ $stockLabel }}
        </a>
    @endforeach
</nav>
