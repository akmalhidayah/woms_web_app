<?php

namespace App\Services\BengkelTasks;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\Order;
use App\Models\OrderWorkshop;

class WorkshopOrderSummaryService
{
    /**
     * @return array{total_workshop: int, total_service: int, processed_workshop: int, processed_service: int}
     */
    public function resolve(): array
    {
        $workshopStatuses = [
            OrderUserNoteStatus::ApprovedWorkshop->value,
            OrderUserNoteStatus::ApprovedWorkshopJasa->value,
        ];
        $emergencyPriorities = [
            Order::PRIORITY_URGENT,
            Order::PRIORITY_HIGH,
        ];

        $totalWorkshop = Order::query()
            ->whereIn('catatan_status', $workshopStatuses)
            ->count();

        $completedWorkshop = $totalWorkshop > 0
            ? Order::query()
                ->whereIn('catatan_status', $workshopStatuses)
                ->whereHas('orderWorkshop', fn ($query) => $query->where('progress_status', OrderWorkshop::PROGRESS_DONE))
                ->count()
            : 0;

        $totalService = Order::query()
            ->where('catatan_status', OrderUserNoteStatus::ApprovedJasa->value)
            ->count();

        $completedService = $totalService > 0
            ? Order::query()
                ->where('catatan_status', OrderUserNoteStatus::ApprovedJasa->value)
                ->where(function ($query) use ($emergencyPriorities): void {
                    $query
                        ->where(function ($emergency) use ($emergencyPriorities): void {
                            $emergency
                                ->whereIn('prioritas', $emergencyPriorities)
                                ->whereHas('initialWork', fn ($initialWork) => $initialWork->where('progress_pekerjaan', '>=', 100));
                        })
                        ->orWhere(function ($regular) use ($emergencyPriorities): void {
                            $regular
                                ->where(function ($priority) use ($emergencyPriorities): void {
                                    $priority
                                        ->whereNull('prioritas')
                                        ->orWhereNotIn('prioritas', $emergencyPriorities);
                                })
                                ->whereHas('purchaseOrder', fn ($purchaseOrder) => $purchaseOrder->where('progress_pekerjaan', '>=', 100));
                        });
                })
                ->count()
            : 0;

        return [
            'total_workshop' => $totalWorkshop,
            'total_service' => $totalService,
            'processed_workshop' => max(0, $totalWorkshop - $completedWorkshop),
            'processed_service' => max(0, $totalService - $completedService),
        ];
    }
}
