<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $racks = [
            ['name' => 'Rak A - Modem & ONT', 'description' => 'Penyimpanan modem baru, bekas tes, dan router.'],
            ['name' => 'Rak B - Kabel & FO', 'description' => 'Roll kabel dropcore, patchcord, dan pigtail.'],
            ['name' => 'Rak C - Aksesoris & Alat', 'description' => 'Konektor SC, klem, adaptor, dan alat kerja.'],
        ];

        $rackIds = [];
        foreach ($racks as $r) {
            DB::table('stock_racks')->updateOrInsert(
                ['name' => $r['name']],
                array_merge($r, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now])
            );
            $rackIds[$r['name']] = DB::table('stock_racks')->where('name', $r['name'])->value('id');
        }

        $items = [
            [
                'code' => 'MDM-ONT',
                'name' => 'Modem ONT (ZTE / Huawei)',
                'category' => 'modem',
                'unit' => 'unit',
                'is_percent_unit' => false,
                'is_serialized' => true,
                'rack_id' => $rackIds['Rak A - Modem & ONT'],
                'supplier' => 'Supplier Utama Jaringan',
                'unit_price' => 185000,
                'min_stock' => 5,
            ],
            [
                'code' => 'KBL-DC1C',
                'name' => 'Kabel Dropcore 1 Core (Roll %)',
                'category' => 'kabel',
                'unit' => '%',
                'is_percent_unit' => true,
                'is_serialized' => false,
                'rack_id' => $rackIds['Rak B - Kabel & FO'],
                'supplier' => 'Toko Fiber Optik',
                'unit_price' => 450000,
                'min_stock' => 100,
            ],
            [
                'code' => 'KON-SC',
                'name' => 'Fast Connector SC/UPC',
                'category' => 'aksesoris',
                'unit' => 'pcs',
                'is_percent_unit' => false,
                'is_serialized' => false,
                'rack_id' => $rackIds['Rak C - Aksesoris & Alat'],
                'supplier' => 'Toko Fiber Optik',
                'unit_price' => 6500,
                'min_stock' => 20,
            ],
            [
                'code' => 'ADP-12V',
                'name' => 'Adaptor Modem 12V 1A',
                'category' => 'aksesoris',
                'unit' => 'pcs',
                'is_percent_unit' => false,
                'is_serialized' => false,
                'rack_id' => $rackIds['Rak C - Aksesoris & Alat'],
                'supplier' => 'Supplier Utama Jaringan',
                'unit_price' => 18000,
                'min_stock' => 10,
            ],
        ];

        foreach ($items as $it) {
            DB::table('stock_items')->updateOrInsert(
                ['code' => $it['code']],
                array_merge($it, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now])
            );
        }
    }
}
