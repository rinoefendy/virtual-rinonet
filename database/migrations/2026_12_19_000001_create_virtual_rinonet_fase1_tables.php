<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('email', 160)->unique();
                $table->string('password');
                $table->unsignedSmallInteger('access_type')->default(2);
                $table->boolean('is_active')->default(true)->index();
                $table->rememberToken();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        if (! Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration');
            });
        }

        if (! Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration');
            });
        }

        Schema::create('org_divisi', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('org_jabatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('divisi_id')->nullable()->constrained('org_divisi')->nullOnDelete();
            $table->string('name', 100);
            $table->boolean('is_technician')->default(false)->index();
            $table->boolean('needs_attendance')->default(true);
            $table->string('default_central_role', 40)->default('teknisi');
            $table->timestamps();
            $table->unique(['divisi_id', 'name']);
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('region', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('username', 80)->unique();
            $table->string('full_name', 160);
            $table->string('email', 160)->nullable();
            $table->string('phone', 40)->nullable();
            $table->foreignId('divisi_id')->nullable()->constrained('org_divisi')->nullOnDelete();
            $table->foreignId('jabatan_id')->nullable()->constrained('org_jabatan')->nullOnDelete();
            $table->boolean('needs_attendance')->default(true);
            $table->boolean('is_technician')->default(false)->index();
            $table->string('status', 24)->default('active')->index(); // active, resigned
            $table->date('join_date')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_settings', function (Blueprint $table) {
            $table->id();
            $table->string('office_name', 120)->default('Kantor RinoNet');
            $table->decimal('office_lat', 10, 7)->nullable();
            $table->decimal('office_lng', 10, 7)->nullable();
            $table->unsignedInteger('radius_meters')->default(150);
            $table->string('work_start', 5)->default('08:00');
            $table->string('work_end', 5)->default('17:00');
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(15);
            $table->unsignedSmallInteger('min_technicians_per_day')->default(2);
            $table->unsignedSmallInteger('cutoff_day')->default(25);
            $table->timestamps();
        });

        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('work_date')->index();
            $table->timestamp('clock_in_at')->nullable();
            $table->timestamp('clock_out_at')->nullable();
            $table->decimal('clock_in_lat', 10, 7)->nullable();
            $table->decimal('clock_in_lng', 10, 7)->nullable();
            $table->unsignedInteger('clock_in_distance_m')->nullable();
            $table->decimal('clock_out_lat', 10, 7)->nullable();
            $table->decimal('clock_out_lng', 10, 7)->nullable();
            $table->string('status', 30)->default('hadir'); // hadir, terlambat, setengah_hari, manual
            $table->boolean('is_manual')->default(false);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
        });

        Schema::create('leave_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('leave_date')->index();
            $table->string('type', 30)->default('libur'); // libur, izin, sakit, cuti, tukar_libur
            $table->string('status', 20)->default('approved')->index(); // pending, approved, rejected
            $table->string('skd_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'leave_date']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->text('body');
            $table->string('slot', 20)->default('umum'); // pagi, siang, umum
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->string('actor_name', 120);
            $table->string('action', 60)->index();
            $table->string('target_type', 40);
            $table->string('target_label', 160);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('leave_schedules');
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('attendance_settings');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('org_jabatan');
        Schema::dropIfExists('org_divisi');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
