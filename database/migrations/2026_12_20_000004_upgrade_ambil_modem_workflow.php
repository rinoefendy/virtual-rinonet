<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('work_logs', 'off_bulan')) {
                $table->string('off_bulan', 30)->nullable()->after('sub_type');
            }
            if (! Schema::hasColumn('work_logs', 'modem_status')) {
                $table->string('modem_status', 40)->nullable()->after('status')->index();
            }
            if (! Schema::hasColumn('work_logs', 'next_visit_date')) {
                $table->date('next_visit_date')->nullable()->after('modem_status')->index();
            }
        });

        if (! Schema::hasTable('modem_visit_notes')) {
            Schema::create('modem_visit_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_log_id')->constrained('work_logs')->cascadeOnDelete();
                $table->string('status_label', 60)->nullable();
                $table->text('note');
                $table->string('actor_name', 120)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['work_log_id', 'created_at'], 'idx_modem_visit_notes_log_created');
            });
        }

        // Backfill dasar untuk data AMBIL_MODEM yang sudah ada di work_logs
        $rows = DB::table('work_logs')->where('job_type', 'AMBIL_MODEM')->get(['id', 'status', 'notes', 'off_bulan', 'modem_status']);
        foreach ($rows as $row) {
            $modemStatus = $row->modem_status;
            if (! $modemStatus) {
                $modemStatus = match ($row->status) {
                    'completed' => 'Selesai',
                    'cancelled' => 'Bermasalah',
                    default => 'Tersedia',
                };
            }

            $offBulan = $row->off_bulan;
            if (! $offBulan && is_string($row->notes) && preg_match('/Off bulan:\s*([^|]+)/i', $row->notes, $m)) {
                $offBulan = trim($m[1]);
            }

            DB::table('work_logs')->where('id', $row->id)->update([
                'modem_status' => $modemStatus,
                'off_bulan' => $offBulan ?: null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('modem_visit_notes');

        Schema::table('work_logs', function (Blueprint $table) {
            foreach (['next_visit_date', 'modem_status', 'off_bulan'] as $col) {
                if (Schema::hasColumn('work_logs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
