<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class VirtualRinoNetSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        if (DB::table('attendance_settings')->count() === 0) {
            DB::table('attendance_settings')->insert([
                'office_name' => 'Kantor RinoNet',
                'office_lat' => null,
                'office_lng' => null,
                'radius_meters' => 150,
                'work_start' => '08:00',
                'work_end' => '17:00',
                'late_tolerance_minutes' => 15,
                'min_technicians_per_day' => 2,
                'cutoff_day' => 25,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $divisiList = [
            ['name' => 'Operasional & Lapangan', 'description' => 'Tim teknisi instalasi, maintenance, dan penarikan modem.'],
            ['name' => 'Admin & CS', 'description' => 'Admin logbook, pelayanan pelanggan, dan koordinasi jadwal.'],
            ['name' => 'Gudang & Logistik', 'description' => 'Pengelolaan stok barang, rak office, dan barcode modem.'],
            ['name' => 'Manajemen & Finance', 'description' => 'Direksi, HR, absensi, dan keuangan.'],
        ];

        $divIds = [];
        foreach ($divisiList as $d) {
            DB::table('org_divisi')->updateOrInsert(
                ['name' => $d['name']],
                array_merge($d, ['is_active' => true, 'created_at' => $now, 'updated_at' => $now])
            );
            $divIds[$d['name']] = DB::table('org_divisi')->where('name', $d['name'])->value('id');
        }

        $jabatanList = [
            ['divisi' => 'Manajemen & Finance', 'name' => 'Direksi / Owner', 'is_technician' => false, 'needs_attendance' => false, 'default_central_role' => 'superadmin'],
            ['divisi' => 'Operasional & Lapangan', 'name' => 'Teknisi Lapangan', 'is_technician' => true, 'needs_attendance' => true, 'default_central_role' => 'teknisi'],
            ['divisi' => 'Operasional & Lapangan', 'name' => 'Koordinator Teknisi', 'is_technician' => true, 'needs_attendance' => true, 'default_central_role' => 'teknisi'],
            ['divisi' => 'Admin & CS', 'name' => 'Admin Logbook & CS', 'is_technician' => false, 'needs_attendance' => true, 'default_central_role' => 'admin_logbook'],
            ['divisi' => 'Gudang & Logistik', 'name' => 'Admin Gudang', 'is_technician' => false, 'needs_attendance' => true, 'default_central_role' => 'admin_gudang'],
            ['divisi' => 'Manajemen & Finance', 'name' => 'Admin Finance & HR', 'is_technician' => false, 'needs_attendance' => true, 'default_central_role' => 'finance_hr'],
        ];

        $jabIds = [];
        foreach ($jabatanList as $j) {
            DB::table('org_jabatan')->updateOrInsert(
                ['divisi_id' => $divIds[$j['divisi']], 'name' => $j['name']],
                [
                    'is_technician' => $j['is_technician'],
                    'needs_attendance' => $j['needs_attendance'],
                    'default_central_role' => $j['default_central_role'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
            $jabIds[$j['name']] = DB::table('org_jabatan')
                ->where('divisi_id', $divIds[$j['divisi']])
                ->where('name', $j['name'])
                ->value('id');
        }

        $saUsername = env('SUPERADMIN_NAME') ?: 'RinoEfendy';
        $saEmail = env('SUPERADMIN_EMAIL') ?: 'rinoefendy65@gmail.com';
        $saPassword = env('SUPERADMIN_PASSWORD') ?: 'Ri201009*';

        $userId = DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower($saEmail)])->value('id');
        if (! $userId) {
            $userId = DB::table('users')->insertGetId([
                'name' => $saUsername,
                'email' => $saEmail,
                'password' => Hash::make($saPassword),
                'access_type' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('employees')->updateOrInsert(
            ['username' => $saUsername],
            [
                'user_id' => $userId,
                'full_name' => 'Rino Efendy',
                'email' => $saEmail,
                'divisi_id' => $divIds['Manajemen & Finance'],
                'jabatan_id' => $jabIds['Direksi / Owner'],
                'needs_attendance' => false,
                'is_technician' => false,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }
}
