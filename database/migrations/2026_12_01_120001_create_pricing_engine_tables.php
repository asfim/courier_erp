<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('delivery_zone_id')->nullable()->constrained('delivery_zones')->nullOnDelete();
            $table->string('zone_type', 30)->nullable()->index();
            $table->string('name', 140);
            $table->string('code', 40)->nullable();
            $table->string('booking_type', 30)->nullable();
            $table->string('parcel_category', 30)->nullable();
            $table->decimal('min_weight_kg', 10, 3)->default(0.000);
            $table->decimal('max_weight_kg', 10, 3)->nullable();
            $table->decimal('base_weight_kg', 10, 3)->default(1.000);
            $table->decimal('base_charge', 15, 2);
            $table->decimal('extra_kg_charge', 15, 2)->default(0.00);
            $table->decimal('cod_charge_percent', 6, 2)->nullable();
            $table->decimal('fragile_charge', 15, 2)->default(0.00);
            $table->decimal('express_charge', 15, 2)->default(0.00);
            $table->decimal('packaging_charge', 15, 2)->default(0.00);
            $table->decimal('insurance_percent', 6, 2)->default(0.00);
            $table->decimal('remote_charge', 15, 2)->default(0.00);
            $table->integer('priority')->default(100);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'is_active', 'priority']);
            $table->index(['zone_type', 'booking_type', 'parcel_category']);
        });

        Schema::create('merchant_pricings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->string('zone_type', 30)->nullable();
            $table->string('booking_type', 30)->nullable();
            $table->string('parcel_category', 30)->nullable();
            $table->decimal('base_charge', 15, 2)->nullable();
            $table->decimal('extra_kg_charge', 15, 2)->nullable();
            $table->decimal('cod_charge_percent', 6, 2)->nullable();
            $table->decimal('fragile_charge', 15, 2)->nullable();
            $table->decimal('express_charge', 15, 2)->nullable();
            $table->decimal('remote_charge', 15, 2)->nullable();
            $table->decimal('discount_percent', 6, 2)->default(0.00);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['merchant_id', 'is_active']);
        });

        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('title', 140);
            $table->string('discount_type', 20)->default('fixed');
            $table->decimal('discount_value', 15, 2);
            $table->decimal('max_discount_amount', 15, 2)->nullable();
            $table->decimal('min_order_charge', 15, 2)->default(0.00);
            $table->string('applicable_booking_type', 30)->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::table('parcel_charges', function (Blueprint $table) {
            $table->unsignedBigInteger('pricing_rule_id')->nullable()->after('parcel_id');
            $table->unsignedBigInteger('merchant_pricing_id')->nullable()->after('pricing_rule_id');
            $table->string('promo_code', 40)->nullable()->after('discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('parcel_charges', function (Blueprint $table) {
            $table->dropColumn(['pricing_rule_id', 'merchant_pricing_id', 'promo_code']);
        });

        Schema::dropIfExists('promo_codes');
        Schema::dropIfExists('merchant_pricings');
        Schema::dropIfExists('pricing_rules');
    }
};
