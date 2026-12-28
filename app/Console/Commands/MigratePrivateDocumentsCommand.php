<?php

namespace App\Console\Commands;

use App\Models\HppSignature;
use App\Models\InitialWorkSignature;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\OrderScopeOfWork;
use App\Models\QualityControlReport;
use App\Models\QualityControlSignature;
use App\Support\PrivateDocumentStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MigratePrivateDocumentsCommand extends Command
{
    protected $signature = 'woms:migrate-private-documents
        {--dry-run : Preview sensitive files to migrate without changing storage}';

    protected $description = 'Migrate sensitive approval documents, BAST PDF attachments, and signature images from the public disk to the private local disk.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $paths = $this->collectSensitivePaths();

        $this->info($dryRun
            ? 'DRY-RUN mode: no files will be copied or deleted.'
            : 'EXECUTE mode: migrating sensitive files from public disk to private local disk.');

        $counts = [
            'checked' => 0,
            'migrated' => 0,
            'would_migrate' => 0,
            'cleaned_duplicates' => 0,
            'already_private' => 0,
            'missing' => 0,
            'failed' => 0,
        ];

        $localDisk = Storage::disk(PrivateDocumentStorage::PRIMARY_DISK);
        $publicDisk = Storage::disk(PrivateDocumentStorage::FALLBACK_DISK);

        foreach ($paths as $path) {
            $counts['checked']++;
            $inLocal = $localDisk->exists($path);
            $inPublic = $publicDisk->exists($path);

            if ($inLocal && ! $inPublic) {
                $counts['already_private']++;

                continue;
            }

            if (! $inLocal && ! $inPublic) {
                $counts['missing']++;
                $this->warn("missing: {$path}");

                continue;
            }

            if ($inLocal && $inPublic) {
                $localSize = $localDisk->size($path);
                $publicSize = $publicDisk->size($path);

                if ($localSize !== $publicSize) {
                    $counts['failed']++;
                    $this->error("size mismatch between local ({$localSize}) and public ({$publicSize}): {$path}");

                    continue;
                }

                if ($dryRun) {
                    $counts['would_migrate']++;
                    $this->line("would remove duplicate from public: {$path}");

                    continue;
                }

                if ($publicDisk->delete($path)) {
                    $counts['cleaned_duplicates']++;
                    $this->line("removed duplicate from public: {$path}");
                } else {
                    $counts['failed']++;
                    $this->error("failed to delete duplicate from public: {$path}");
                }

                continue;
            }

            if ($dryRun) {
                $counts['would_migrate']++;
                $this->line("would migrate: {$path}");

                continue;
            }

            try {
                $sourceSize = $publicDisk->size($path);
                $contents = $publicDisk->get($path);

                if (! is_string($contents)) {
                    $counts['failed']++;
                    $this->error("failed to read from public: {$path}");

                    continue;
                }

                if (! $localDisk->put($path, $contents)) {
                    $counts['failed']++;
                    $this->error("failed to write to local: {$path}");

                    continue;
                }

                if (! $localDisk->exists($path) || $localDisk->size($path) !== $sourceSize) {
                    $counts['failed']++;
                    $this->error("verification failed after copy to local: {$path}");

                    continue;
                }

                if (! $publicDisk->delete($path)) {
                    $counts['failed']++;
                    $this->error("copied to local but failed to delete from public: {$path}");

                    continue;
                }

                $counts['migrated']++;
                $this->line("migrated: {$path}");
            } catch (Throwable $exception) {
                $counts['failed']++;
                $this->error("error migrating {$path}: {$exception->getMessage()}");
            }
        }

        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            collect($counts)->map(fn (int $count, string $metric): array => [$metric, $count])->values()->all(),
        );

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function collectSensitivePaths(): array
    {
        $rawPaths = [];

        $appendColumn = static function (string $modelClass, array $columns) use (&$rawPaths): void {
            $modelClass::query()
                ->select(array_merge(['id'], $columns))
                ->chunkById(200, static function ($rows) use ($columns, &$rawPaths): void {
                    foreach ($rows as $row) {
                        foreach ($columns as $column) {
                            $normalized = PrivateDocumentStorage::normalizePath($row->getAttribute($column));
                            if ($normalized !== null) {
                                $rawPaths[$normalized] = true;
                            }
                        }
                    }
                });
        };

        $appendColumn(HppSignature::class, ['signed_document_path', 'signature_data']);
        $appendColumn(LhppBastSignature::class, ['signed_document_path', 'signature_data']);
        $appendColumn(LhppBast::class, ['attachment_pdf_path']);
        $appendColumn(InitialWorkSignature::class, ['signature_path']);
        $appendColumn(QualityControlSignature::class, ['signature_data']);
        $appendColumn(OrderScopeOfWork::class, ['tanda_tangan']);

        QualityControlReport::query()
            ->select(['id', 'payload'])
            ->chunkById(200, static function ($reports) use (&$rawPaths): void {
                foreach ($reports as $report) {
                    $signatureData = is_array($report->payload)
                        ? ($report->payload['signature']['signature_data'] ?? null)
                        : null;
                    $normalized = PrivateDocumentStorage::normalizePath(is_string($signatureData) ? $signatureData : null);
                    if ($normalized !== null) {
                        $rawPaths[$normalized] = true;
                    }
                }
            });

        $paths = array_keys($rawPaths);
        sort($paths);

        return $paths;
    }
}
