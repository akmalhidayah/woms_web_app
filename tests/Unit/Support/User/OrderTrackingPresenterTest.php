<?php

namespace Tests\Unit\Support\User;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\Hpp;
use App\Models\Order;
use App\Models\OrderWorkshop;
use App\Support\User\OrderTrackingPresenter;
use Illuminate\Support\Collection;
use Tests\TestCase;

class OrderTrackingPresenterTest extends TestCase
{
    public function test_build_chart_data_aggregates_orders_and_costs_by_unit(): void
    {
        $presenter = new OrderTrackingPresenter;

        $orderA = new Order([
            'unit_kerja' => 'Unit Produksi',
            'catatan_status' => OrderUserNoteStatus::ApprovedJasa,
        ]);
        $orderA->setRelation('latestHpp', new Hpp(['total_keseluruhan' => '15000000.50']));

        $orderB = new Order([
            'unit_kerja' => 'Unit Produksi',
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop,
        ]);
        $orderB->setRelation('latestHpp', new Hpp(['total_keseluruhan' => '5000000.25']));

        $orderC = new Order([
            'unit_kerja' => 'Unit Maintenance',
            'catatan_status' => OrderUserNoteStatus::Pending,
        ]);
        $orderC->setRelation('latestHpp', null);

        $orders = new Collection([$orderA, $orderB, $orderC]);

        $approvedChart = $presenter->buildApprovedChartData($orders);
        $biayaChart = $presenter->buildBiayaChartData($orders);

        $this->assertSame(['Unit Produksi'], $approvedChart['labels']);
        $this->assertSame([2], $approvedChart['values']);
        $this->assertSame(['Unit Produksi'], $biayaChart['labels']);
        $this->assertSame([20000000.75], $biayaChart['values']);
    }

    public function test_resolve_workshop_phase_and_tone_match_workshop_progress(): void
    {
        $presenter = new OrderTrackingPresenter;

        $order = new Order([
            'catatan_status' => OrderUserNoteStatus::ApprovedWorkshop,
        ]);
        $order->setRelation('orderWorkshop', new OrderWorkshop([
            'progress_status' => OrderWorkshop::PROGRESS_DONE,
        ]));
        $order->setRelation('latestQualityControlReport', null);
        $order->setRelation('workshopHandover', null);
        $order->setRelation('workPackages', new Collection);

        $this->assertSame('Pekerjaan Selesai', $presenter->resolveWorkshopPhase($order));
        $this->assertSame('emerald', $presenter->resolveWorkshopPhaseTone($order));
    }
}
