<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_reference_prices', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 60)->unique();
            $table->string('kategori', 80)->index();
            $table->string('nama_item', 255);
            $table->string('satuan', 30)->default('Kg');
            $table->decimal('harga_material', 15, 2)->default(0);
            $table->decimal('harga_consumable', 15, 2)->default(0);
            $table->decimal('harga_upah', 15, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('workshop_consumable_prices', function (Blueprint $table) {
            $table->id();
            $table->string('uid_appsheet', 100)->nullable()->index();
            $table->string('nama_barang', 255)->unique();
            $table->string('kategori', 100)->nullable()->index();
            $table->string('satuan', 40)->default('Pcs');
            $table->decimal('harga_satuan', 15, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('scrap_material_usages', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal')->index();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('nomor_order', 100)->nullable()->index();
            $table->string('tipe_order', 20)->default('bengkel')->index(); // bengkel | jasa
            $table->string('sumber_material', 30)->default('material_bekas')->index(); // material_bekas | material_baru
            $table->string('nama_pekerjaan', 255);
            $table->string('unit_kerja', 150)->nullable();
            $table->string('seksi', 150)->nullable();
            $table->foreignId('reference_price_id')->nullable()->constrained('workshop_reference_prices')->nullOnDelete();
            $table->string('kode_harga_snapshot', 60)->nullable();
            $table->string('nama_material_bekas', 255);
            $table->string('bentuk_material', 30)->default('manual'); // plat | profil_standar | pipa | round_bar | manual
            $table->json('dimensi_json')->nullable();
            $table->decimal('berat_kg', 12, 3)->default(0);
            $table->decimal('snapshot_harga_material', 15, 2)->default(0);
            $table->decimal('snapshot_harga_consumable', 15, 2)->default(0);
            $table->decimal('snapshot_harga_upah', 15, 2)->default(0);
            $table->decimal('snapshot_harga_satuan_efektif', 15, 2)->default(0);
            $table->decimal('total_penghematan', 16, 2)->default(0);
            $table->text('catatan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tanggal', 'tipe_order']);
            $table->index(['tanggal', 'sumber_material']);
        });

        Schema::create('workshop_consumable_usages', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal')->index();
            $table->foreignId('consumable_price_id')->nullable()->constrained('workshop_consumable_prices')->nullOnDelete();
            $table->string('uid_appsheet', 100)->nullable()->index();
            $table->string('nama_barang', 255);
            $table->string('kategori', 100)->nullable()->index();
            $table->string('satuan', 40)->default('Pcs');
            $table->decimal('qty', 12, 3)->default(0);
            $table->decimal('harga_satuan', 15, 2)->default(0);
            $table->decimal('total_biaya', 16, 2)->default(0);
            $table->string('tujuan_penggunaan', 255)->nullable();
            $table->string('sumber', 30)->default('manual')->index(); // manual | history_consumable
            $table->string('external_hash', 64)->nullable()->unique();
            $table->text('catatan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tanggal', 'sumber']);
        });

        Schema::create('workshop_os_labor_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedInteger('jumlah_personil')->default(0);
            $table->decimal('gaji_pokok_per_personil', 15, 2)->default(0);
            $table->decimal('total_gaji_pokok', 16, 2)->default(0);
            $table->decimal('lembur_fabrikasi', 15, 2)->default(0);
            $table->decimal('lembur_refurbish', 15, 2)->default(0);
            $table->decimal('total_biaya_os', 16, 2)->default(0);
            $table->text('catatan')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_os_labor_costs');
        Schema::dropIfExists('workshop_consumable_usages');
        Schema::dropIfExists('scrap_material_usages');
        Schema::dropIfExists('workshop_consumable_prices');
        Schema::dropIfExists('workshop_reference_prices');
    }
};
