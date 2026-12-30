<?php

namespace App\Console\Commands;

use App\Exceptions\AppSheet\GoogleOAuthException;
use App\Exceptions\AppSheet\GoogleSheetsException;
use App\Services\WorkshopEfficiency\HistoryConsumableSyncService;
use App\Services\WorkshopEfficiency\WorkshopEfficiencyAnalyticsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncWorkshopConsumablesCommand extends Command
{
    protected $signature = 'woms:sync-consumables {--year= : Tahun target (default tahun berjalan)} {--month= : Bulan target 1-12 (default bulan berjalan)}';

    protected $description = 'Tarik transaksi keluar History Consumable dari Google Sheets AppSheet ke modul Efisiensi Bengkel';

    public function handle(HistoryConsumableSyncService $syncService): int
    {
        $yearOption = $this->option('year');
        $monthOption = $this->option('month');

        $year = $yearOption !== null && $yearOption !== ''
            ? (int) $yearOption
            : (int) now()->year;
        $month = $monthOption !== null && $monthOption !== ''
            ? (int) $monthOption
            : (int) now()->month;

        if ($year < 2020 || $year > 2100) {
            $this->error('Parameter --year harus berada di rentang 2020–2100.');

            return Command::FAILURE;
        }

        if ($month < 1 || $month > 12) {
            $this->error('Parameter --month harus berada di rentang 1–12.');

            return Command::FAILURE;
        }

        $periodLabel = WorkshopEfficiencyAnalyticsService::monthName($month).' '.$year;

        try {
            $result = $syncService->syncMonth($year, $month, null);
        } catch (GoogleOAuthException|GoogleSheetsException $exception) {
            Log::warning('Scheduled sync History Consumable gagal.', [
                'year' => $year,
                'month' => $month,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            $this->error(sprintf(
                'Gagal sinkronisasi History Consumable (%s): %s',
                $periodLabel,
                $exception->getMessage(),
            ));

            return Command::FAILURE;
        }

        $this->info(sprintf(
            'Sinkronisasi History Consumable (%s) selesai: imported=%d, skipped_duplicate=%d, imported_unpriced=%d.',
            $periodLabel,
            $result['imported'],
            $result['skipped_duplicate'],
            $result['imported_unpriced'],
        ));

        return Command::SUCCESS;
    }
}
