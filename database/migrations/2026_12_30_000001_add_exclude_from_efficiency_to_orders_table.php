<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('orders', 'exclude_from_efficiency')) {
            return;
        }

        $afterColumn = Schema::hasColumn('orders', 'catatan')
            ? 'catatan'
            : (Schema::hasColumn('orders', 'catatan_status') ? 'catatan_status' : null);

        Schema::table('orders', function (Blueprint $table) use ($afterColumn): void {
            $column = $table->boolean('exclude_from_efficiency')->default(false);

            if ($afterColumn !== null) {
                $column->after($afterColumn);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('orders', 'exclude_from_efficiency')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('exclude_from_efficiency');
        });
    }
};
