<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracking_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 12);
            $table->string('sequence_date', 8);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->timestamps();

            $table->unique(['prefix', 'sequence_date']);
        });

        Schema::create('parcels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('origin_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('destination_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('current_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->unsignedBigInteger('current_hub_id')->nullable()->index();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('booked_by')->constrained('users')->restrictOnDelete();
            $table->string('tracking_number', 40)->unique();
            $table->string('invoice_number', 80)->nullable()->index();
            $table->string('booking_source', 30)->default('web');
            $table->string('parcel_category', 50)->default('regular');
            $table->string('booking_type', 30)->default('regular');
            $table->string('payment_type', 30)->default('cod');

            $table->string('sender_name', 150);
            $table->string('sender_phone', 30);
            $table->string('sender_alt_phone', 30)->nullable();
            $table->text('sender_address');
            $table->foreignId('sender_division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->foreignId('sender_district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->foreignId('sender_upazila_id')->nullable()->constrained('upazilas')->nullOnDelete();
            $table->foreignId('sender_area_id')->nullable()->constrained('areas')->nullOnDelete();

            $table->string('receiver_name', 150);
            $table->string('receiver_phone', 30);
            $table->string('receiver_alt_phone', 30)->nullable();
            $table->text('receiver_address');
            $table->foreignId('receiver_division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->foreignId('receiver_district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->foreignId('receiver_upazila_id')->nullable()->constrained('upazilas')->nullOnDelete();
            $table->foreignId('receiver_area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->string('receiver_landmark', 180)->nullable();

            $table->string('product_description', 255);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('weight_kg', 10, 3)->default(1.000);
            $table->decimal('product_value', 15, 2)->default(0.00);
            $table->decimal('cod_amount', 15, 2)->default(0.00);
            $table->decimal('prepaid_amount', 15, 2)->default(0.00);
            $table->boolean('is_fragile')->default(false);
            $table->text('special_instructions')->nullable();
            $table->string('image_path', 255)->nullable();

            $table->string('current_status', 50)->default('Booking Created')->index();
            $table->string('approval_status', 20)->default('approved')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('scheduled_delivery_date')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->unsignedBigInteger('original_parcel_id')->nullable()->index();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'current_status', 'created_at']);
            $table->index(['merchant_id', 'current_status', 'created_at']);
            $table->index(['origin_branch_id', 'current_status']);
            $table->index(['destination_branch_id', 'current_status']);
            $table->index('receiver_phone');
        });

        Schema::create('parcel_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->string('item_name', 180);
            $table->string('sku', 80)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_weight_kg', 10, 3)->default(0.500);
            $table->decimal('unit_value', 15, 2)->default(0.00);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('parcel_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parcel_id')->unique()->constrained('parcels')->cascadeOnDelete();
            $table->string('pricing_zone', 40)->default('inside_city');
            $table->decimal('base_weight_kg', 10, 3)->default(1.000);
            $table->decimal('extra_weight_kg', 10, 3)->default(0.000);
            $table->decimal('delivery_charge', 15, 2)->default(0.00);
            $table->decimal('extra_weight_charge', 15, 2)->default(0.00);
            $table->decimal('cod_charge', 15, 2)->default(0.00);
            $table->decimal('fragile_charge', 15, 2)->default(0.00);
            $table->decimal('express_charge', 15, 2)->default(0.00);
            $table->decimal('packaging_charge', 15, 2)->default(0.00);
            $table->decimal('insurance_charge', 15, 2)->default(0.00);
            $table->decimal('remote_charge', 15, 2)->default(0.00);
            $table->decimal('discount_amount', 15, 2)->default(0.00);
            $table->decimal('total_charge', 15, 2)->default(0.00);
            $table->decimal('merchant_net_payable', 15, 2)->default(0.00);
            $table->json('pricing_snapshot_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('parcel_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->string('previous_status', 50)->nullable();
            $table->string('new_status', 50)->index();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->unsignedBigInteger('hub_id')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->string('proof_image_path', 255)->nullable();
            $table->boolean('is_public_visible')->default(true);
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['parcel_id', 'created_at']);
        });

        Schema::create('parcel_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->string('document_type', 40);
            $table->string('file_path', 255);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_documents');
        Schema::dropIfExists('parcel_status_histories');
        Schema::dropIfExists('parcel_charges');
        Schema::dropIfExists('parcel_items');
        Schema::dropIfExists('parcels');
        Schema::dropIfExists('tracking_sequences');
    }
};
