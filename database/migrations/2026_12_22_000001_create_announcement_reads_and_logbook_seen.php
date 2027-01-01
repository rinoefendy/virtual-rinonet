<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('announcement_reads')) {
            Schema::create('announcement_reads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('announcement_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('read_at')->useCurrent();
                $table->unique(['announcement_id', 'user_id']);
                $table->index('user_id');
            });
        }

        if (! Schema::hasTable('user_view_states')) {
            Schema::create('user_view_states', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->timestamp('logbook_seen_at')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_view_states');
        Schema::dropIfExists('announcement_reads');
    }
};
