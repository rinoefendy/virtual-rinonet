<?php

use App\Usecase\Ops\FirebaseLegacySyncUsecase;
use App\Usecase\Ops\SupabaseLegacySyncUsecase;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('legacy:sync-supabase {--clean-dummy : Hapus data dummy awal sebelum sync}', function (SupabaseLegacySyncUsecase $sync) {
    $clean = (bool) $this->option('clean-dummy');
    $this->info('Memulai sinkronisasi read-only dari Supabase...');
    $stats = $sync->syncAll($clean);
    $this->line(json_encode($stats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    $this->info('Sinkronisasi Supabase selesai.');
})->purpose('Tarik data 1 arah (idempotent) dari Supabase ke virtual_rinonet');

Artisan::command('legacy:sync-firebase', function (FirebaseLegacySyncUsecase $sync) {
    $this->info('Memulai sinkronisasi read-only dari Firebase Firestore...');
    $stats = $sync->syncAll();
    $this->line(json_encode($stats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    $this->info('Sinkronisasi Firebase selesai.');
})->purpose('Tarik data logbook 1 arah (idempotent) dari Firebase Firestore ke virtual_rinonet');

Artisan::command('legacy:mirror {--days=0 : Rentang hari terakhir yang ditarik (0 = hari ini saja)}', function (SupabaseLegacySyncUsecase $sb, FirebaseLegacySyncUsecase $fb) {
    $days = max(0, min(30, (int) $this->option('days')));
    $out = [];
    if ($sb->isConfigured()) {
        $out['supabase'] = $sb->syncRecent($days);
    }
    if ($fb->isConfigured()) {
        $out['firebase'] = $fb->syncRecent($days);
    }
    $this->line(json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
})->purpose('Auto-mirroring ringan (hari ini saja) dari Supabase & Firebase ke virtual_rinonet');

Schedule::command('legacy:mirror --days=0')->everyTenMinutes()->withoutOverlapping();
Schedule::command('legacy:sync-supabase')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('legacy:sync-firebase')->dailyAt('02:10')->withoutOverlapping();

Artisan::command('attendance:prune-photos {--days=40 : Umur maksimal file foto absensi dalam hari}', function () {
    $days = max(1, (int) $this->option('days'));
    $cutoff = now()->subDays($days)->toDateString();

    $rows = DB::table('attendance_logs')
        ->where('work_date', '<', $cutoff)
        ->whereNotNull('photo_path')
        ->select('id', 'photo_path')
        ->get();

    $deleted = 0;
    foreach ($rows as $row) {
        if ($row->photo_path && Storage::disk('public')->exists($row->photo_path)) {
            Storage::disk('public')->delete($row->photo_path);
        }
        DB::table('attendance_logs')->where('id', $row->id)->update(['photo_path' => null]);
        $deleted++;
    }

    $this->info("Auto-hapus foto absensi > {$days} hari selesai: {$deleted} file dibersihkan (data jam & GPS tetap utuh).");
})->purpose('Hapus file foto absensi berumur lebih dari 40 hari tanpa menghapus data absen');

Schedule::command('attendance:prune-photos --days=40')->dailyAt('03:00');

Artisan::command('maintenance:prune-chat-photos {--days=40 : Umur maksimal foto screenshot chat maintenance setelah selesai}', function (\App\Usecase\Ops\LogbookUsecase $logbook) {
    $days = max(1, (int) $this->option('days'));
    $res = $logbook->pruneMaintenanceChatPhotos($days);
    $this->info("Auto-hapus foto chat maintenance > {$days} hari selesai: {$res['files_deleted']} file dari {$res['tasks_pruned']} tugas dibersihkan (catatan & data tetap utuh).");
})->purpose('Hapus foto screenshot chat maintenance lebih dari 40 hari setelah selesai dikerjakan');

Schedule::command('maintenance:prune-chat-photos --days=40')->dailyAt('03:05');

Artisan::command('location:prune {--days=60 : Umur maksimal riwayat koordinat GPS dalam hari}', function () {
    $days = max(1, (int) $this->option('days'));
    $cutoff = now()->subDays($days);

    $pingsDeleted = DB::table('employee_location_pings')->where('captured_at', '<', $cutoff)->delete();
    $reqsDeleted = DB::table('employee_tracking_requests')->where('created_at', '<', $cutoff)->delete();

    $this->info("Pembersihan riwayat lokasi > {$days} hari selesai: {$pingsDeleted} titik GPS, {$reqsDeleted} permintaan.");
})->purpose('Bersihkan riwayat titik GPS lebih dari 60 hari');

Schedule::command('location:prune --days=60')->dailyAt('03:15');
