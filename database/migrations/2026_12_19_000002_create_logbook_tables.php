<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_logs', function (Blueprint $table) {
            $table->id();
            $table->date('work_date')->index();
            $table->string('session', 20)->default('pagi'); // pagi, siang
            $table->string('job_type', 30)->index(); // INSTALASI, SCHEDULE, MAINTENANCE, AMBIL_MODEM
            $table->string('customer_name', 160)->index();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->string('area_name', 120)->nullable();
            $table->string('gmaps_url', 500)->nullable();
            $table->string('whatsapp', 40)->nullable();
            $table->string('status', 24)->default('open')->index(); // open, in_progress, completed, cancelled
            $table->boolean('is_self_initiated')->default(false);
            $table->foreignId('pic_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('reported_at')->useCurrent();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('response_minutes')->nullable();
            $table->unsignedInteger('execution_minutes')->nullable();
            $table->unsignedInteger('total_minutes')->nullable();
            $table->text('notes')->nullable();
            $table->text('completion_notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('work_log_technicians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_log_id')->constrained('work_logs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->boolean('is_pic')->default(false);
            $table->timestamps();
            $table->unique(['work_log_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_log_technicians');
        Schema::dropIfExists('work_logs');
    }
};
