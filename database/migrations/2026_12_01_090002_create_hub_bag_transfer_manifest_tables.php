<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hubs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 160);
            $table->string('code', 32);
            $table->string('hub_type', 30)->default('main');
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('address')->nullable();
            $table->string('division', 80)->nullable();
            $table->string('district', 80)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'hub_type', 'status']);
        });

        Schema::create('hub_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hub_id')->constrained('hubs')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role_title', 80)->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['hub_id', 'user_id']);
        });

        Schema::create('bags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('origin_hub_id')->nullable()->constrained('hubs')->nullOnDelete();
            $table->foreignId('origin_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('destination_hub_id')->nullable()->constrained('hubs')->nullOnDelete();
            $table->foreignId('destination_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('bag_number', 40)->unique();
            $table->string('seal_number', 60)->nullable();
            $table->unsignedInteger('parcel_count')->default(0);
            $table->decimal('total_weight_kg', 10, 3)->default(0.000);
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('sealed_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('bag_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bag_id')->constrained('bags')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('added_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('added_at')->useCurrent();
            $table->timestamp('unpacked_at')->nullable();

            $table->unique(['bag_id', 'parcel_id']);
        });

        Schema::create('parcel_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('transfer_number', 40)->unique();
            $table->string('transfer_type', 30)->default('branch_to_hub');
            $table->foreignId('from_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('from_hub_id')->nullable()->constrained('hubs')->nullOnDelete();
            $table->foreignId('to_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('to_hub_id')->nullable()->constrained('hubs')->nullOnDelete();
            $table->string('vehicle_number', 60)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->unsignedInteger('expected_count')->default(0);
            $table->unsignedInteger('received_count')->default(0);
            $table->unsignedInteger('missing_count')->default(0);
            $table->unsignedInteger('damaged_count')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status']);
            $table->index(['to_branch_id', 'status']);
            $table->index(['to_hub_id', 'status']);
        });

        Schema::create('transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parcel_transfer_id')->constrained('parcel_transfers')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('bag_id')->nullable()->constrained('bags')->nullOnDelete();
            $table->timestamp('dispatch_scanned_at')->nullable();
            $table->foreignId('dispatch_scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('receive_status', 20)->default('pending')->index();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('damage_notes', 255)->nullable();

            $table->unique(['parcel_transfer_id', 'parcel_id']);
        });

        Schema::create('manifests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('parcel_transfer_id')->unique()->constrained('parcel_transfers')->cascadeOnDelete();
            $table->string('manifest_number', 40)->unique();
            $table->string('vehicle_number', 60)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->unsignedInteger('total_parcels')->default(0);
            $table->decimal('total_weight_kg', 10, 3)->default(0.000);
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create('manifest_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manifest_id')->constrained('manifests')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->string('tracking_number', 40);
            $table->string('destination_branch_name', 180)->nullable();
            $table->decimal('weight_kg', 10, 3)->default(1.000);
            $table->decimal('cod_amount', 15, 2)->default(0.00);

            $table->unique(['manifest_id', 'parcel_id']);
        });

        Schema::create('hub_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hub_id')->constrained('hubs')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('parcel_transfer_id')->nullable()->constrained('parcel_transfers')->nullOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('condition', 20)->default('good');
            $table->string('notes', 255)->nullable();
            $table->timestamp('received_at')->useCurrent();

            $table->index(['hub_id', 'received_at']);
        });

        Schema::create('hub_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hub_id')->constrained('hubs')->cascadeOnDelete();
            $table->foreignId('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('parcel_transfer_id')->nullable()->constrained('parcel_transfers')->nullOnDelete();
            $table->foreignId('dispatched_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('dispatched_at')->useCurrent();

            $table->index(['hub_id', 'dispatched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_dispatches');
        Schema::dropIfExists('hub_receipts');
        Schema::dropIfExists('manifest_items');
        Schema::dropIfExists('manifests');
        Schema::dropIfExists('transfer_items');
        Schema::dropIfExists('parcel_transfers');
        Schema::dropIfExists('bag_items');
        Schema::dropIfExists('bags');
        Schema::dropIfExists('hub_staff');
        Schema::dropIfExists('hubs');
    }
};
