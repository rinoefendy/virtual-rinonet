<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('work_logs', 'maintenance_meta')) {
                $table->json('maintenance_meta')->nullable()->after('photo_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_logs', function (Blueprint $table) {
            if (Schema::hasColumn('work_logs', 'maintenance_meta')) {
                $table->dropColumn('maintenance_meta');
            }
        });
    }
};
