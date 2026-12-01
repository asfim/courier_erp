<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('divisions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 24)->unique();
            $table->string('bn_name', 120)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['status', 'name']);
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('division_id')->constrained('divisions')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('code', 24)->unique();
            $table->string('bn_name', 120)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['division_id', 'status']);
        });

        Schema::create('upazilas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 32)->unique();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['district_id', 'status']);
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 32);
            $table->string('zone_type', 30)->default('inside_city');
            $table->foreignId('default_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->decimal('base_charge_1kg', 15, 2)->default(60.00);
            $table->decimal('extra_kg_charge', 15, 2)->default(15.00);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
            $table->index(['zone_type', 'status']);
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upazila_id')->constrained('upazilas')->cascadeOnDelete();
            $table->foreignId('delivery_zone_id')->nullable()->constrained('delivery_zones')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('name', 140);
            $table->string('postal_code', 20)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_remote')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['upazila_id', 'status']);
            $table->index(['delivery_zone_id', 'status']);
            $table->index('branch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('areas');
        Schema::dropIfExists('delivery_zones');
        Schema::dropIfExists('upazilas');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('divisions');
    }
};
