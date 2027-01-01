<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'tracking_enabled_until')) {
                $table->timestamp('tracking_enabled_until')->nullable()->after('needs_attendance')->index();
            }
        });

        Schema::table('employee_location_pings', function (Blueprint $table) {
            if (! Schema::hasColumn('employee_location_pings', 'duty_context')) {
                $table->string('duty_context', 30)->default('jam_kerja')->after('source');
            }
        });
    }

    public function down(): void
    {
        Schema::table('employee_location_pings', function (Blueprint $table) {
            if (Schema::hasColumn('employee_location_pings', 'duty_context')) {
                $table->dropColumn('duty_context');
            }
        });

        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'tracking_enabled_until')) {
                $table->dropColumn('tracking_enabled_until');
            }
        });
    }
};
