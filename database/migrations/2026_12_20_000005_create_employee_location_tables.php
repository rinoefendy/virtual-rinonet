<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_location_pings')) {
            Schema::create('employee_location_pings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->decimal('lat', 10, 7);
                $table->decimal('lng', 10, 7);
                $table->unsignedInteger('accuracy_m')->nullable();
                $table->string('source', 30)->default('on_demand');
                $table->string('context_label', 120)->nullable();
                $table->timestamp('captured_at')->useCurrent();

                $table->index(['employee_id', 'captured_at'], 'idx_emp_loc_pings_emp_time');
                $table->index('captured_at', 'idx_emp_loc_pings_time');
            });
        }

        if (! Schema::hasTable('employee_tracking_requests')) {
            Schema::create('employee_tracking_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->unsignedBigInteger('requested_by');
                $table->string('mode', 20); // ping_once | live
                $table->timestamp('expires_at');
                $table->timestamp('fulfilled_at')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['employee_id', 'expires_at'], 'idx_emp_track_req_emp_exp');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_tracking_requests');
        Schema::dropIfExists('employee_location_pings');
    }
};
