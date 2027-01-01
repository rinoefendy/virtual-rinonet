<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('work_logs', 'sub_type')) {
            Schema::table('work_logs', function (Blueprint $table) {
                $table->string('sub_type', 60)->nullable()->after('job_type')->index();
            });
        }

        // Backfill sub_type & job_type dari label [OriginalType] hasil sync Firebase yang sudah ada
        $mapToCat = [
            'CCTV' => 'INSTALASI',
            'Pasang Baru' => 'INSTALASI',
            'Pindah Posisi Modem' => 'INSTALASI',
            'Pindah Rumah' => 'INSTALASI',
            'Maintenance' => 'MAINTENANCE',
            'STB' => 'MAINTENANCE',
            'Whatsapp' => 'MAINTENANCE',
            'Pengerjaan ODP' => 'SCHEDULE',
            'Pengoptimalan Jalur' => 'SCHEDULE',
            'Unspec' => 'SCHEDULE',
            'Berhenti Berlangganan' => 'STATUS_PELANGGAN',
            'Berhenti Sementara' => 'STATUS_PELANGGAN',
            'Berlangganan Kembali' => 'STATUS_PELANGGAN',
        ];

        DB::table('work_logs')->select('id', 'job_type', 'notes')->orderBy('id')->chunk(500, function ($rows) use ($mapToCat) {
            foreach ($rows as $r) {
                $sub = null;
                $cat = $r->job_type;
                $notes = (string) ($r->notes ?? '');

                if (preg_match('/^\[([^\]]+)\]\s*/', $notes, $m)) {
                    $sub = trim($m[1]);
                    $notes = trim(substr($notes, strlen($m[0])));
                    if (isset($mapToCat[$sub])) {
                        $cat = $mapToCat[$sub];
                    }
                } elseif ($cat === 'AMBIL_MODEM') {
                    $sub = 'Ambil Modem';
                } elseif ($cat === 'MAINTENANCE') {
                    $sub = 'Maintenance';
                } elseif ($cat === 'INSTALASI') {
                    $sub = 'Pasang Baru';
                } elseif ($cat === 'SCHEDULE') {
                    $sub = 'Schedule';
                }

                DB::table('work_logs')->where('id', $r->id)->update([
                    'job_type' => $cat,
                    'sub_type' => $sub,
                    'notes' => $notes !== '' ? $notes : null,
                ]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('work_logs', 'sub_type')) {
            Schema::table('work_logs', function (Blueprint $table) {
                $table->dropColumn('sub_type');
            });
        }
    }
};
