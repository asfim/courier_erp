<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('merchant_address_id')->nullable()->constrained('merchant_addresses')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('request_number', 40)->unique();
            $table->text('pickup_address');
            $table->string('pickup_area', 120)->nullable();
            $table->string('pickup_route', 120)->nullable();
            $table->string('contact_name', 150);
            $table->string('contact_phone', 30);
            $table->date('scheduled_date');
            $table->string('scheduled_time_slot', 60)->nullable();
            $table->unsignedInteger('estimated_parcel_count')->default(1);
            $table->unsignedInteger('actual_parcel_count')->nullable();
            $table->decimal('verified_weight_kg', 10, 3)->nullable();
            $table->string('otp_hash', 128)->nullable();
            $table->timestamp('otp_verified_at')->nullable();
            $table->string('merchant_signature_path', 255)->nullable();
            $table->string('pickup_photo_path', 255)->nullable();
            $table->decimal('pickup_commission', 15, 2)->default(0.00);
            $table->string('status', 30)->default('pending')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'branch_id', 'status']);
            $table->index(['merchant_id', 'status']);
            $table->index('scheduled_date');
        });

        Schema::create('pickup_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_request_id')->constrained('pickup_requests')->cascadeOnDelete();
            $table->foreignId('pickup_agent_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->string('route_name', 120)->nullable();
            $table->string('status', 30)->default('assigned')->index();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['pickup_agent_id', 'status']);
        });

        Schema::create('pickup_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_request_id')->constrained('pickup_requests')->cascadeOnDelete();
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['pickup_request_id', 'created_at']);
        });

        Schema::create('pickup_request_parcels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_request_id')->constrained('pickup_requests')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->decimal('verified_weight_kg', 10, 3)->nullable();
            $table->timestamp('scanned_at')->useCurrent();

            $table->unique(['pickup_request_id', 'parcel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_request_parcels');
        Schema::dropIfExists('pickup_histories');
        Schema::dropIfExists('pickup_assignments');
        Schema::dropIfExists('pickup_requests');
    }
};
