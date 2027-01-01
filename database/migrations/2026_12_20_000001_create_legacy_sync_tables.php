<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_sync_map', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);      // supabase | firebase
            $table->string('entity', 50);      // org_divisi, app_users, stok_barang, dll
            $table->string('legacy_id', 120);
            $table->unsignedBigInteger('local_id');
            $table->timestamp('synced_at')->useCurrent();

            $table->unique(['source', 'entity', 'legacy_id']);
            $table->index(['source', 'entity', 'local_id']);
        });

        Schema::create('legacy_archive', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);
            $table->string('table_name', 80);
            $table->unsignedInteger('row_count')->default(0);
            $table->jsonb('payload');
            $table->timestamp('synced_at')->useCurrent();

            $table->unique(['source', 'table_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_archive');
        Schema::dropIfExists('legacy_sync_map');
    }
};
