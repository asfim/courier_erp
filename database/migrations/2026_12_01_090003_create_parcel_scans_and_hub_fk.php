<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcel_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('bag_id')->nullable()->constrained('bags')->nullOnDelete();
            $table->foreignId('parcel_transfer_id')->nullable()->constrained('parcel_transfers')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('hub_id')->nullable()->constrained('hubs')->nullOnDelete();
            $table->foreignId('scanned_by')->constrained('users')->restrictOnDelete();
            $table->string('scan_type', 40)->index();
            $table->string('barcode_value', 64)->index();
            $table->string('scan_method', 24)->default('manual');
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('remarks', 255)->nullable();
            $table->timestamp('scanned_at')->useCurrent()->index();

            $table->index(['parcel_id', 'scan_type']);
            $table->index(['hub_id', 'scanned_at']);
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('parcels', function (Blueprint $table) {
                $table->foreign('current_hub_id')->references('id')->on('hubs')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('parcels', function (Blueprint $table) {
                $table->dropForeign(['current_hub_id']);
            });
        }

        Schema::dropIfExists('parcel_scans');
    }
};
