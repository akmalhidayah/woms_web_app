<?php

namespace Database\Seeders;

use App\Models\WorkshopConsumablePrice;
use App\Models\WorkshopReferencePrice;
use Illuminate\Database\Seeder;

class WorkshopEfficiencyMasterSeeder extends Seeder
{
    public function run(): void
    {
        $referencePrices = [
            // I. Steel Structure Work (Sheet harga kontrak baris 6-10)
            ['kode' => 'FAB-BEAM-L', 'kategori' => 'Steel Structure', 'nama_item' => 'Profil 600 < H < 1200', 'satuan' => 'Kg', 'harga_material' => 22500.00, 'harga_consumable' => 2199.96, 'harga_upah' => 3943.00],
            ['kode' => 'Fab.Beam', 'kategori' => 'Steel Structure', 'nama_item' => 'Profil H < 600', 'satuan' => 'Kg', 'harga_material' => 22500.00, 'harga_consumable' => 2708.64, 'harga_upah' => 4025.00],
            ['kode' => 'Fab.S.Struktur', 'kategori' => 'Steel Structure', 'nama_item' => 'Profil U, L, & Rebar', 'satuan' => 'Kg', 'harga_material' => 20812.50, 'harga_consumable' => 3733.56, 'harga_upah' => 4600.00],
            ['kode' => 'Fab.Pipa GLV', 'kategori' => 'Steel Structure', 'nama_item' => 'Profil Pipa Galvanized', 'satuan' => 'Kg', 'harga_material' => 20700.00, 'harga_consumable' => 2666.52, 'harga_upah' => 4114.00],
            ['kode' => 'Fab.Pipa CS', 'kategori' => 'Steel Structure', 'nama_item' => 'Profil Pipa Carbon Steel Structure 40 & 80', 'satuan' => 'Kg', 'harga_material' => 25759.38, 'harga_consumable' => 2666.52, 'harga_upah' => 4114.00],

            // II. Plate Work (Sheet harga kontrak baris 12-22)
            ['kode' => 'Fab.MS 1-3', 'kategori' => 'Plate Work', 'nama_item' => "Mild Steel Plate T < 4 mm (4' x 8')", 'satuan' => 'Kg', 'harga_material' => 22500.00, 'harga_consumable' => 3299.30, 'harga_upah' => 6900.00],
            ['kode' => 'Fab.MS 4-12', 'kategori' => 'Plate Work', 'nama_item' => "Mild Steel Plate T 4 - 12 mm (6' x 20')", 'satuan' => 'Kg', 'harga_material' => 22500.00, 'harga_consumable' => 2929.24, 'harga_upah' => 5175.00],
            ['kode' => 'Fab.MS > 12', 'kategori' => 'Plate Work', 'nama_item' => "Mild Steel Plate T > 12 mm (4' x 8')", 'satuan' => 'Kg', 'harga_material' => 28125.00, 'harga_consumable' => 2795.04, 'harga_upah' => 4945.00],
            ['kode' => 'Fab.WP 400', 'kategori' => 'Plate Work', 'nama_item' => 'Wear Resistant Plate HRC 400', 'satuan' => 'Kg', 'harga_material' => 39375.00, 'harga_consumable' => 13041.00, 'harga_upah' => 11500.00],
            ['kode' => 'Fab.WP 450', 'kategori' => 'Plate Work', 'nama_item' => 'Wear Resistant Plate HRC 450', 'satuan' => 'Kg', 'harga_material' => 47250.00, 'harga_consumable' => 14044.32, 'harga_upah' => 11500.00],
            ['kode' => 'Fab.WP 500', 'kategori' => 'Plate Work', 'nama_item' => 'Wear Resistant Plate HRC 500', 'satuan' => 'Kg', 'harga_material' => 50625.00, 'harga_consumable' => 15047.64, 'harga_upah' => 12500.00],
            ['kode' => 'Fab.Crussabro', 'kategori' => 'Plate Work', 'nama_item' => 'Wear Resistant Plate Crussabro', 'satuan' => 'Kg', 'harga_material' => 66375.00, 'harga_consumable' => 13068.00, 'harga_upah' => 11500.00],
            ['kode' => 'Fab.SS 253MA', 'kategori' => 'Plate Work', 'nama_item' => 'Stainless Steel Plate Avesta 253 MA', 'satuan' => 'Kg', 'harga_material' => 202875.00, 'harga_consumable' => 58793.04, 'harga_upah' => 11500.00],
            ['kode' => 'Fab.SS 310', 'kategori' => 'Plate Work', 'nama_item' => 'Stainless Steel Plate SUS 310', 'satuan' => 'Kg', 'harga_material' => 241875.00, 'harga_consumable' => 63066.04, 'harga_upah' => 13255.00],
            ['kode' => 'Fab.SS 304', 'kategori' => 'Plate Work', 'nama_item' => 'Stainless Steel Plate ASTM 304', 'satuan' => 'Kg', 'harga_material' => 84250.00, 'harga_consumable' => 28690.20, 'harga_upah' => 11500.00],
            ['kode' => 'Fab.SS 3Cr12', 'kategori' => 'Plate Work', 'nama_item' => 'Stainless Steel Plate 3 Cr 12', 'satuan' => 'Kg', 'harga_material' => 47250.00, 'harga_consumable' => 34428.24, 'harga_upah' => 13800.00],

            // III. Cutting (Sheet harga kontrak baris 24-39)
            ['kode' => 'Cut.Beam-L', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Profil 600 < H < 1200', 'satuan' => 'Kg', 'harga_material' => 22500.00, 'harga_consumable' => 737.60, 'harga_upah' => 1788.80],
            ['kode' => 'Cut.Beam', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Profil H < 600', 'satuan' => 'Kg', 'harga_material' => 22500.00, 'harga_consumable' => 737.60, 'harga_upah' => 2102.40],
            ['kode' => 'Cut.S.Struktur', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Profil U, L, & Rebar', 'satuan' => 'Kg', 'harga_material' => 20812.50, 'harga_consumable' => 745.60, 'harga_upah' => 2024.00],
            ['kode' => 'Cut.Pipa GLV', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Profil Pipa Galvanized', 'satuan' => 'Kg', 'harga_material' => 20700.00, 'harga_consumable' => 659.20, 'harga_upah' => 1881.60],
            ['kode' => 'Cut.Pipa CS', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Profil Pipa Carbon Steel Structure 40 & 80', 'satuan' => 'Kg', 'harga_material' => 25759.38, 'harga_consumable' => 644.80, 'harga_upah' => 1840.00],
            ['kode' => 'Cut.MS 1-3', 'kategori' => 'Cutting', 'nama_item' => "Cutting Mild Steel Plate T < 4 mm (4' x 8')", 'satuan' => 'Kg', 'harga_material' => 22500.00, 'harga_consumable' => 1088.00, 'harga_upah' => 4347.20],
            ['kode' => 'Cut.MS 4-12', 'kategori' => 'Cutting', 'nama_item' => "Cutting Mild Steel Plate T < 12 mm (6' x 20')", 'satuan' => 'Kg', 'harga_material' => 22500.00, 'harga_consumable' => 1088.00, 'harga_upah' => 3622.40],
            ['kode' => 'Cut.MS > 12', 'kategori' => 'Cutting', 'nama_item' => "Cutting Mild Steel Plate T > 12 mm (4' x 8')", 'satuan' => 'Kg', 'harga_material' => 28125.00, 'harga_consumable' => 1360.00, 'harga_upah' => 4225.60],
            ['kode' => 'Cut.WP 400', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Wear Resistant Plate HRC 400', 'satuan' => 'Kg', 'harga_material' => 39375.00, 'harga_consumable' => 4748.00, 'harga_upah' => 6440.00],
            ['kode' => 'Cut.WP 450', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Wear Resistant Plate HRC 450', 'satuan' => 'Kg', 'harga_material' => 47250.00, 'harga_consumable' => 5152.00, 'harga_upah' => 6440.00],
            ['kode' => 'Cut.WP 500', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Wear Resistant Plate HRC 500', 'satuan' => 'Kg', 'harga_material' => 50625.00, 'harga_consumable' => 5520.00, 'harga_upah' => 6440.00],
            ['kode' => 'Cut.Crussabro', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Wear Resistant Plate Crussabro', 'satuan' => 'Kg', 'harga_material' => 66375.00, 'harga_consumable' => 4784.00, 'harga_upah' => 6440.00],
            ['kode' => 'Cut.SS 253MA', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Stainless Steel Plate Avesta 253 MA', 'satuan' => 'Kg', 'harga_material' => 202500.00, 'harga_consumable' => 39120.00, 'harga_upah' => 11040.00],
            ['kode' => 'Cut.SS 310', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Stainless Steel Plate SUS 310', 'satuan' => 'Kg', 'harga_material' => 241875.00, 'harga_consumable' => 39120.00, 'harga_upah' => 11868.80],
            ['kode' => 'Cut.SS 304', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Stainless Steel Plate ASTM 304', 'satuan' => 'Kg', 'harga_material' => 84375.00, 'harga_consumable' => 19560.00, 'harga_upah' => 10120.00],
            ['kode' => 'Cut.SS 3Cr12', 'kategori' => 'Cutting', 'nama_item' => 'Cutting Stainless Steel Plate 3 Cr 12', 'satuan' => 'Kg', 'harga_material' => 47250.00, 'harga_consumable' => 19680.00, 'harga_upah' => 10760.00],

            // IV. Repair (Sheet harga kontrak baris 41-47)
            ['kode' => 'Repair MS', 'kategori' => 'Repair', 'nama_item' => 'Repair Mild Steel', 'satuan' => 'Kg', 'harga_material' => 25500.00, 'harga_consumable' => 7224.12, 'harga_upah' => 9288.00],
            ['kode' => 'Repair WP', 'kategori' => 'Repair', 'nama_item' => 'Repair Wear Plate', 'satuan' => 'Kg', 'harga_material' => 61875.00, 'harga_consumable' => 18810.36, 'harga_upah' => 9281.52],
            ['kode' => 'Rep.Cast Iron', 'kategori' => 'Repair', 'nama_item' => 'Repair Cast Iron (Butir Halus)', 'satuan' => 'Kg', 'harga_material' => 22260.38, 'harga_consumable' => 648865.08, 'harga_upah' => 13733.28],
            ['kode' => 'Rep.SS 304', 'kategori' => 'Repair', 'nama_item' => 'Repair Stainless Steel ASTM 304', 'satuan' => 'Kg', 'harga_material' => 84375.00, 'harga_consumable' => 145488.96, 'harga_upah' => 16624.44],
            ['kode' => 'Repair SS 310', 'kategori' => 'Repair', 'nama_item' => 'Repair Stainless Steel SUS 310', 'satuan' => 'Kg', 'harga_material' => 241875.00, 'harga_consumable' => 166827.60, 'harga_upah' => 19026.36],
            ['kode' => 'Repair SS 253MA', 'kategori' => 'Repair', 'nama_item' => 'Repair Stainless Steel Avesta 253 MA', 'satuan' => 'Kg', 'harga_material' => 202500.00, 'harga_consumable' => 129946.68, 'harga_upah' => 17699.04],
            ['kode' => 'Repair Tyre/Table', 'kategori' => 'Repair', 'nama_item' => 'Repair Tyre / Table Untuk Raw Mill / Coal Mill', 'satuan' => 'Kg', 'harga_material' => 0.00, 'harga_consumable' => 32167.80, 'harga_upah' => 11178.00],

            // V. Pengerjaan Mesin / Machining (Sheet harga kontrak baris 51-57)
            ['kode' => 'Mach.Bubut Kecil', 'kategori' => 'Pengerjaan Mesin', 'nama_item' => 'Bubut Kecil', 'satuan' => 'Jam', 'harga_material' => 0.00, 'harga_consumable' => 9253.44, 'harga_upah' => 28567.08],
            ['kode' => 'Mach.Bubut Besar', 'kategori' => 'Pengerjaan Mesin', 'nama_item' => 'Bubut Besar', 'satuan' => 'Jam', 'harga_material' => 0.00, 'harga_consumable' => 12358.44, 'harga_upah' => 43471.08],
            ['kode' => 'Mach.Frais', 'kategori' => 'Pengerjaan Mesin', 'nama_item' => 'Frais', 'satuan' => 'Jam', 'harga_material' => 0.00, 'harga_consumable' => 15463.44, 'harga_upah' => 39745.08],
            ['kode' => 'Mach.Sekrap', 'kategori' => 'Pengerjaan Mesin', 'nama_item' => 'Sekrap', 'satuan' => 'Jam', 'harga_material' => 0.00, 'harga_consumable' => 5900.04, 'harga_upah' => 24840.00],
            ['kode' => 'Mach.Gergaji', 'kategori' => 'Pengerjaan Mesin', 'nama_item' => 'Gergaji', 'satuan' => 'Jam', 'harga_material' => 0.00, 'harga_consumable' => 18568.44, 'harga_upah' => 13041.00],
            ['kode' => 'Mach.Bor', 'kategori' => 'Pengerjaan Mesin', 'nama_item' => 'Bor', 'satuan' => 'Jam', 'harga_material' => 0.00, 'harga_consumable' => 9253.44, 'harga_upah' => 14904.00],
            ['kode' => 'Mach.Gerinda Shaft', 'kategori' => 'Pengerjaan Mesin', 'nama_item' => 'Gerinda Shaft', 'satuan' => 'Jam', 'harga_material' => 0.00, 'harga_consumable' => 18568.44, 'harga_upah' => 42229.08],

            // VI. Material Khusus / Mesin (Sheet harga kontrak baris 59-69)
            ['kode' => 'Mat.Assab 760', 'kategori' => 'Material', 'nama_item' => 'Assab 760 / 1191', 'satuan' => 'Kg', 'harga_material' => 35000.27, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.Assab 705', 'kategori' => 'Material', 'nama_item' => 'Assab 705', 'satuan' => 'Kg', 'harga_material' => 70200.00, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.Hollow Bar', 'kategori' => 'Material', 'nama_item' => 'Hollow Bar', 'satuan' => 'Kg', 'harga_material' => 42120.00, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.Hexagon', 'kategori' => 'Material', 'nama_item' => 'Hexagon', 'satuan' => 'Kg', 'harga_material' => 56452.50, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.AL Bronze', 'kategori' => 'Material', 'nama_item' => 'AL Bronze AB 2 BA 810', 'satuan' => 'Kg', 'harga_material' => 245700.00, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.Bronze LG2', 'kategori' => 'Material', 'nama_item' => 'Bronze LG2 Cent. Casting', 'satuan' => 'Kg', 'harga_material' => 130525.20, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.Copper', 'kategori' => 'Material', 'nama_item' => 'Copper', 'satuan' => 'Kg', 'harga_material' => 84743.10, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.Aluminium', 'kategori' => 'Material', 'nama_item' => 'Aluminium', 'satuan' => 'Kg', 'harga_material' => 63542.70, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.SS 2205', 'kategori' => 'Material', 'nama_item' => 'Stainless Steel Avesta 2205', 'satuan' => 'Kg', 'harga_material' => 257400.00, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.SS AISI 304', 'kategori' => 'Material', 'nama_item' => 'Stainless Steel AISI 304', 'satuan' => 'Kg', 'harga_material' => 98256.60, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],
            ['kode' => 'Mat.CU Cr-Cor', 'kategori' => 'Material', 'nama_item' => 'CU. Cr - Cor (Butir Halus)', 'satuan' => 'Kg', 'harga_material' => 671580.00, 'harga_consumable' => 0.00, 'harga_upah' => 0.00],

            // VII. Mechanical Dismantling & Erection (Sheet harga kontrak baris 86-87 & Item Pekerjaan Via BMS baris 67-69)
            ['kode' => 'Mech.Dismantling', 'kategori' => 'Mechanical & Erection', 'nama_item' => 'Mechanical Dismantling', 'satuan' => 'Kg', 'harga_material' => 0.00, 'harga_consumable' => 0.00, 'harga_upah' => 2063.88],
            ['kode' => 'Mech.Erection', 'kategori' => 'Mechanical & Erection', 'nama_item' => 'Mechanical Erection', 'satuan' => 'Kg', 'harga_material' => 0.00, 'harga_consumable' => 0.00, 'harga_upah' => 1639.44],
            ['kode' => 'Mech.Dismantling+Erection', 'kategori' => 'Mechanical & Erection', 'nama_item' => 'Mechanical Dismantling & Erection (Overhaul Gearbox/Coupling)', 'satuan' => 'Kg', 'harga_material' => 0.00, 'harga_consumable' => 2063.88, 'harga_upah' => 1639.44],
        ];

        foreach ($referencePrices as $item) {
            WorkshopReferencePrice::query()->updateOrCreate(
                ['kode' => $item['kode']],
                [
                    'kategori' => $item['kategori'],
                    'nama_item' => $item['nama_item'],
                    'satuan' => $item['satuan'],
                    'harga_material' => $item['harga_material'],
                    'harga_consumable' => $item['harga_consumable'],
                    'harga_upah' => $item['harga_upah'],
                    'is_active' => true,
                ],
            );
        }

        // Master Harga Consumable Bengkel (Sheet Lap.Pemakaian Consumble + PEMAKAIAN BMS: 19 item lengkap dengan UID AppSheet asli)
        $consumablePrices = [
            ['uid_appsheet' => 'SI00013378', 'nama_barang' => 'ELECTRODA 7018', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 34350.00],
            ['uid_appsheet' => 'SI00012315', 'nama_barang' => 'E 7018; 4 MM', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 33950.00],
            ['uid_appsheet' => 'SI00013384', 'nama_barang' => 'ELECTRODA 6013', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 28750.00],
            ['uid_appsheet' => 'SI00013389', 'nama_barang' => 'E 6013; 2,5MM', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 29200.00],
            ['uid_appsheet' => 'SI00013380', 'nama_barang' => 'E 310; 3,2MM', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 240000.00],
            ['uid_appsheet' => 'SI00013386', 'nama_barang' => 'CANFER; 4MM', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 73750.00],
            ['uid_appsheet' => 'SI00013382', 'nama_barang' => 'E 312; 3,2MM', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 242000.00],
            ['uid_appsheet' => 'SI00013388', 'nama_barang' => 'E 312; 4MM', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 242000.00],
            ['uid_appsheet' => 'SI00020317', 'nama_barang' => 'E 308; 4MM', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 172000.00],
            ['uid_appsheet' => 'SI00013368', 'nama_barang' => 'E CAST IRON; 3,2MM (CHC 308)', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 810000.00],
            ['uid_appsheet' => 'SI00020354', 'nama_barang' => 'E HARDFACING', 'kategori' => 'Kawat Las', 'satuan' => 'Kg', 'harga_satuan' => 220000.00],
            ['uid_appsheet' => 'SI00013381', 'nama_barang' => 'CARBON GOUGING', 'kategori' => 'Kawat Las', 'satuan' => 'Pcs', 'harga_satuan' => 5500.00],
            ['uid_appsheet' => 'SI00029125', 'nama_barang' => 'G.STONE 7 INCH', 'kategori' => 'Gerinda', 'satuan' => 'Pcs', 'harga_satuan' => 30000.00],
            ['uid_appsheet' => '618-000083', 'nama_barang' => 'G.STONE 4 INCH', 'kategori' => 'Gerinda', 'satuan' => 'Pcs', 'harga_satuan' => 6500.00],
            ['uid_appsheet' => '618-000081', 'nama_barang' => 'DISC CUTTING 14 INCH', 'kategori' => 'Gerinda', 'satuan' => 'Pcs', 'harga_satuan' => 44000.00],
            ['uid_appsheet' => 'SI00016766', 'nama_barang' => 'OXIGEN', 'kategori' => 'Gas', 'satuan' => 'Tabung', 'harga_satuan' => 77615.00],
            ['uid_appsheet' => 'SI00016767', 'nama_barang' => 'ACETYLEN', 'kategori' => 'Gas', 'satuan' => 'Tabung', 'harga_satuan' => 402831.00],
            ['uid_appsheet' => 'SI00024532', 'nama_barang' => 'LPG', 'kategori' => 'Gas', 'satuan' => 'Tabung', 'harga_satuan' => 1225000.00],
            ['uid_appsheet' => null, 'nama_barang' => 'KAPUR BESI', 'kategori' => 'Perlengkapan Las', 'satuan' => 'Pcs', 'harga_satuan' => 2500.00],
        ];

        foreach ($consumablePrices as $item) {
            WorkshopConsumablePrice::query()->updateOrCreate(
                ['nama_barang' => $item['nama_barang']],
                [
                    'uid_appsheet' => $item['uid_appsheet'],
                    'kategori' => $item['kategori'],
                    'satuan' => $item['satuan'],
                    'harga_satuan' => $item['harga_satuan'],
                    'is_active' => true,
                ],
            );
        }
    }
}
