<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS idx_work_logs_job_status ON work_logs (job_type, status)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_work_logs_date_status ON work_logs (work_date DESC, status)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_work_logs_cust_lower ON work_logs (LOWER(TRIM(customer_name)))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_work_logs_cust_lower');
        DB::statement('DROP INDEX IF EXISTS idx_work_logs_date_status');
        DB::statement('DROP INDEX IF EXISTS idx_work_logs_job_status');
    }
};
