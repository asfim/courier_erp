<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('delivery_agent_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->string('assignment_number', 40)->unique();
            $table->string('route_name', 120)->nullable();
            $table->string('delivery_area', 120)->nullable();
            $table->date('scheduled_date');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->string('status', 30)->default('assigned')->index();
            $table->string('otp_hash', 128)->nullable();
            $table->timestamp('otp_issued_at')->nullable();
            $table->timestamp('otp_verified_at')->nullable();
            $table->timestamp('out_for_delivery_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->decimal('delivery_commission', 15, 2)->default(0.00);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['delivery_agent_id', 'is_active', 'status']);
            $table->index(['branch_id', 'scheduled_date', 'status']);
            $table->index(['parcel_id', 'is_active']);
        });

        Schema::create('delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_assignment_id')->constrained('delivery_assignments')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('delivery_agent_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->string('outcome', 30)->index();
            $table->string('failed_reason', 80)->nullable();
            $table->date('next_reattempt_date')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('attempted_at')->useCurrent()->index();

            $table->index(['parcel_id', 'attempt_number']);
        });

        Schema::create('proof_of_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_assignment_id')->unique()->constrained('delivery_assignments')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('delivery_agent_id')->constrained('users')->restrictOnDelete();
            $table->string('receiver_name', 150);
            $table->string('receiver_relation', 80)->nullable();
            $table->boolean('otp_verified')->default(false);
            $table->longText('signature_data')->nullable();
            $table->string('signature_path', 255)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('delivered_at')->useCurrent();
        });

        Schema::create('delivery_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('delivery_assignment_id')->constrained('delivery_assignments')->cascadeOnDelete();
            $table->foreignId('delivery_agent_id')->constrained('users')->restrictOnDelete();
            $table->decimal('expected_cod_amount', 15, 2)->default(0.00);
            $table->decimal('collected_amount', 15, 2)->default(0.00);
            $table->string('collection_type', 24)->default('full');
            $table->string('status', 24)->default('held_by_agent')->index();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->timestamp('collected_at')->useCurrent();
            $table->timestamps();

            $table->index(['delivery_agent_id', 'status']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_collections');
        Schema::dropIfExists('proof_of_deliveries');
        Schema::dropIfExists('delivery_attempts');
        Schema::dropIfExists('delivery_assignments');
    }
};
