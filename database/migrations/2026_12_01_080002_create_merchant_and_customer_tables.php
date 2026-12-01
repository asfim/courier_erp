<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('assigned_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('merchant_code', 40)->unique();
            $table->string('business_name', 180);
            $table->string('owner_name', 150);
            $table->string('business_type', 40)->default('ecommerce');
            $table->string('phone', 30);
            $table->string('alternative_phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('address');
            $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->foreignId('upazila_id')->nullable()->constrained('upazilas')->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->string('bank_name', 120)->nullable();
            $table->string('bank_branch', 120)->nullable();
            $table->string('bank_account_name', 150)->nullable();
            $table->string('bank_account_number', 64)->nullable();
            $table->string('routing_number', 40)->nullable();
            $table->string('mobile_banking_provider', 30)->default('none');
            $table->string('mobile_banking_number', 30)->nullable();
            $table->string('settlement_cycle', 20)->default('weekly');
            $table->decimal('cod_charge_percent', 6, 2)->default(1.00);
            $table->decimal('return_charge_percent', 6, 2)->default(0.00);
            $table->decimal('default_inside_city_charge', 15, 2)->nullable();
            $table->string('nid_number', 60)->nullable();
            $table->string('trade_license_number', 80)->nullable();
            $table->string('nid_document_path', 255)->nullable();
            $table->string('trade_license_path', 255)->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status']);
            $table->index(['assigned_branch_id', 'status']);
            $table->index('user_id');
            $table->index('phone');
        });

        Schema::create('merchant_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->string('label', 100);
            $table->string('contact_name', 150);
            $table->string('phone', 30);
            $table->text('address');
            $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->foreignId('upazila_id')->nullable()->constrained('upazilas')->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['merchant_id', 'is_default']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_code', 40);
            $table->string('name', 150);
            $table->string('phone', 30);
            $table->string('alternative_phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'customer_code']);
            $table->index(['company_id', 'phone']);
            $table->index('user_id');
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('label', 80)->default('Home');
            $table->string('recipient_name', 150);
            $table->string('phone', 30);
            $table->text('address');
            $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->foreignId('upazila_id')->nullable()->constrained('upazilas')->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->string('landmark', 180)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['customer_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('merchant_addresses');
        Schema::dropIfExists('merchants');
    }
};
