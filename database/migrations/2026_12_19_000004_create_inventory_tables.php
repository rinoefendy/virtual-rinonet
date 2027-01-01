<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_racks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 160);
            $table->string('category', 40)->default('lainnya')->index(); // modem, kabel, aksesoris, perangkat, lainnya
            $table->string('unit', 24)->default('pcs'); // pcs, unit, %, meter, roll
            $table->boolean('is_percent_unit')->default(false);
            $table->boolean('is_serialized')->default(false)->index();
            $table->foreignId('rack_id')->nullable()->constrained('stock_racks')->nullOnDelete();
            $table->string('supplier', 160)->nullable();
            $table->unsignedBigInteger('unit_price')->nullable();
            $table->decimal('office_qty_baru', 10, 2)->default(0);
            $table->decimal('office_qty_bekas', 10, 2)->default(0);
            $table->decimal('office_qty_rusak', 10, 2)->default(0);
            $table->decimal('tas_qty_baru', 10, 2)->default(0);
            $table->decimal('tas_qty_bekas', 10, 2)->default(0);
            $table->decimal('tas_qty_rusak', 10, 2)->default(0);
            $table->decimal('min_stock', 10, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('stock_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->string('serial_code', 80)->unique();
            $table->string('condition', 20)->default('baru'); // baru, bekas, rusak
            $table->string('location', 24)->default('office')->index(); // office, tas, pelanggan, rma
            $table->string('customer_name', 160)->nullable();
            $table->foreignId('work_log_id')->nullable()->constrained('work_logs')->nullOnDelete();
            $table->string('notes', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->string('tx_type', 30)->index(); // masuk, serah_tas, pakai, kembali_office, ambil_modem, keluar_rusak
            $table->decimal('qty', 10, 2);
            $table->string('condition', 20)->default('baru');
            $table->string('serial_code', 80)->nullable()->index();
            $table->string('supplier', 160)->nullable();
            $table->unsignedBigInteger('total_nominal')->nullable();
            $table->string('invoice_photo_path', 255)->nullable();
            $table->string('finance_status', 24)->default('not_applicable')->index(); // not_applicable, pending_finance, verified, rejected
            $table->string('finance_notes', 400)->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('work_log_id')->nullable()->constrained('work_logs')->nullOnDelete();
            $table->string('customer_name', 160)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name', 120);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->nullable()->constrained('stock_items')->nullOnDelete();
            $table->string('custom_item_name', 160)->nullable();
            $table->string('request_type', 24)->index(); // harian, beli, pakai, kembali
            $table->decimal('qty', 10, 2)->default(1);
            $table->string('condition', 20)->default('baru');
            $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->string('requested_by_name', 120);
            $table->unsignedBigInteger('processed_by_user_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_requests');
        Schema::dropIfExists('stock_transactions');
        Schema::dropIfExists('stock_serials');
        Schema::dropIfExists('stock_items');
        Schema::dropIfExists('stock_racks');
    }
};
