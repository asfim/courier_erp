<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('return_number', 40)->unique();
            $table->string('return_type', 24)->default('full_return');
            $table->string('reason_code', 40);
            $table->text('reason_details')->nullable();
            $table->decimal('return_charge', 15, 2)->default(0.00);
            $table->boolean('charge_charged_to_wallet')->default(false);
            $table->string('status', 32)->default('requested')->index();
            $table->string('pickup_address', 1000)->nullable();
            $table->string('proof_photo_path', 255)->nullable();
            $table->timestamp('merchant_confirmed_at')->nullable();
            $table->foreignId('merchant_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->useCurrent();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'branch_id', 'status']);
            $table->index(['merchant_id', 'status']);
            $table->index(['parcel_id', 'status']);
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained('return_requests')->cascadeOnDelete();
            $table->string('item_name', 180);
            $table->unsignedInteger('quantity_returned')->default(1);
            $table->string('condition_status', 30)->default('good');
            $table->string('notes', 300)->nullable();
        });

        Schema::create('exchange_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('return_request_id')->nullable()->constrained('return_requests')->nullOnDelete();
            $table->foreignId('original_parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('replacement_parcel_id')->nullable()->constrained('parcels')->nullOnDelete();
            $table->string('exchange_number', 40)->unique();
            $table->string('exchange_reason', 255);
            $table->string('replacement_description', 255);
            $table->decimal('replacement_weight_kg', 10, 3)->default(1.000);
            $table->decimal('cod_difference_amount', 15, 2)->default(0.00);
            $table->decimal('exchange_charge', 15, 2)->default(0.00);
            $table->string('status', 30)->default('requested')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['merchant_id', 'status']);
        });

        Schema::create('customer_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('parcel_id')->nullable()->constrained('parcels')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('feedback_type', 24)->default('feedback');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('subject', 180);
            $table->text('message');
            $table->string('status', 24)->default('submitted')->index();
            $table->text('admin_response')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_feedbacks');
        Schema::dropIfExists('exchange_orders');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('return_requests');
    }
};
