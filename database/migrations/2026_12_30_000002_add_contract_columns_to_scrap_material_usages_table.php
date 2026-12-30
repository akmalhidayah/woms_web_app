<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scrap_material_usages')) {
            return;
        }

        $supportsForeignKey = $this->canAttachContractForeignKeys();

        Schema::table('scrap_material_usages', function (Blueprint $table) use ($supportsForeignKey): void {
            if (! Schema::hasColumn('scrap_material_usages', 'material_contract_id')) {
                if ($supportsForeignKey) {
                    $table->foreignId('material_contract_id')
                        ->nullable()
                        ->after('reference_price_id')
                        ->constrained('fabrication_construction_contracts')
                        ->nullOnDelete();
                } else {
                    $table->unsignedBigInteger('material_contract_id')
                        ->nullable()
                        ->index()
                        ->after('reference_price_id');
                }
            }

            if (! Schema::hasColumn('scrap_material_usages', 'service_contract_id')) {
                if ($supportsForeignKey) {
                    $table->foreignId('service_contract_id')
                        ->nullable()
                        ->after('material_contract_id')
                        ->constrained('fabrication_construction_contracts')
                        ->nullOnDelete();
                } else {
                    $table->unsignedBigInteger('service_contract_id')
                        ->nullable()
                        ->index()
                        ->after('material_contract_id');
                }
            }

            if (! Schema::hasColumn('scrap_material_usages', 'contract_year_snapshot')) {
                $table->string('contract_year_snapshot', 40)
                    ->nullable()
                    ->after('kode_harga_snapshot');
            }

            if (! Schema::hasColumn('scrap_material_usages', 'material_contract_name_snapshot')) {
                $table->text('material_contract_name_snapshot')
                    ->nullable()
                    ->after('contract_year_snapshot');
            }

            if (! Schema::hasColumn('scrap_material_usages', 'service_contract_name_snapshot')) {
                $table->text('service_contract_name_snapshot')
                    ->nullable()
                    ->after('material_contract_name_snapshot');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('scrap_material_usages')) {
            return;
        }

        $hasMaterialFk = $this->hasForeignKey('scrap_material_usages', 'scrap_material_usages_material_contract_id_foreign');
        $hasServiceFk = $this->hasForeignKey('scrap_material_usages', 'scrap_material_usages_service_contract_id_foreign');

        Schema::table('scrap_material_usages', function (Blueprint $table) use ($hasMaterialFk, $hasServiceFk): void {
            if (Schema::hasColumn('scrap_material_usages', 'service_contract_name_snapshot')) {
                $table->dropColumn('service_contract_name_snapshot');
            }

            if (Schema::hasColumn('scrap_material_usages', 'material_contract_name_snapshot')) {
                $table->dropColumn('material_contract_name_snapshot');
            }

            if (Schema::hasColumn('scrap_material_usages', 'contract_year_snapshot')) {
                $table->dropColumn('contract_year_snapshot');
            }

            if (Schema::hasColumn('scrap_material_usages', 'service_contract_id')) {
                if ($hasServiceFk) {
                    $table->dropForeign('scrap_material_usages_service_contract_id_foreign');
                }
                $table->dropColumn('service_contract_id');
            }

            if (Schema::hasColumn('scrap_material_usages', 'material_contract_id')) {
                if ($hasMaterialFk) {
                    $table->dropForeign('scrap_material_usages_material_contract_id_foreign');
                }
                $table->dropColumn('material_contract_id');
            }
        });
    }

    private function canAttachContractForeignKeys(): bool
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            return true;
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return true;
        }

        $database = DB::getDatabaseName();
        $engines = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', $database)
            ->whereIn('TABLE_NAME', ['scrap_material_usages', 'fabrication_construction_contracts'])
            ->pluck('ENGINE', 'TABLE_NAME');

        return strtoupper((string) ($engines['scrap_material_usages'] ?? '')) === 'INNODB'
            && strtoupper((string) ($engines['fabrication_construction_contracts'] ?? '')) === 'INNODB';
    }

    private function hasForeignKey(string $table, string $constraintName): bool
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            return false;
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return true;
        }

        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $constraintName)
            ->where('CONSTRAINT_TYPE', 'FOREIGN KEY')
            ->exists();
    }
};
