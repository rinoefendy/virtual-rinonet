<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attendance_logs', 'photo_path')) {
            Schema::table('attendance_logs', function (Blueprint $table) {
                $table->string('photo_path', 255)->nullable()->after('clock_out_lng');
            });
        }

        if (! Schema::hasColumn('work_logs', 'photo_path')) {
            Schema::table('work_logs', function (Blueprint $table) {
                $table->string('photo_path', 255)->nullable()->after('completion_notes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('attendance_logs', 'photo_path')) {
            Schema::table('attendance_logs', function (Blueprint $table) {
                $table->dropColumn('photo_path');
            });
        }
        if (Schema::hasColumn('work_logs', 'photo_path')) {
            Schema::table('work_logs', function (Blueprint $table) {
                $table->dropColumn('photo_path');
            });
        }
    }
};
