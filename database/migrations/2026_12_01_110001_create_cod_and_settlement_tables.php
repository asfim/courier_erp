<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_cash_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('delivery_agent_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deposit_number', 40)->unique();
            $table->decimal('declared_amount', 15, 2);
            $table->decimal('verified_amount', 15, 2)->nullable();
            $table->decimal('discrepancy_amount', 15, 2)->default(0.00);
            $table->string('payment_reference', 120)->nullable();
            $table->string('status', 24)->default('submitted')->index();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamp('verified_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'branch_id', 'status']);
            $table->index(['delivery_agent_id', 'status']);
        });

        Schema::create('cod_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('parcel_id')->unique()->constrained('parcels')->cascadeOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->nullOnDelete();
            $table->foreignId('delivery_assignment_id')->nullable()->constrained('delivery_assignments')->nullOnDelete();
            $table->foreignId('delivery_collection_id')->nullable()->constrained('delivery_collections')->nullOnDelete();
            $table->foreignId('delivery_agent_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('branch_cash_deposit_id')->nullable()->constrained('branch_cash_deposits')->nullOnDelete();
            $table->string('collection_number', 40)->unique();
            $table->decimal('expected_amount', 15, 2);
            $table->decimal('collected_amount', 15, 2);
            $table->decimal('adjusted_amount', 15, 2)->default(0.00);
            $table->string('collection_type', 24)->default('full');
            $table->string('reconciliation_status', 30)->default('pending_deposit')->index();
            $table->timestamp('collected_at')->useCurrent()->index();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reconciled_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'branch_id', 'reconciliation_status']);
            $table->index(['merchant_id', 'reconciliation_status']);
            $table->index(['delivery_agent_id', 'reconciliation_status']);
        });

        Schema::create('cod_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('cod_collection_id')->constrained('cod_collections')->cascadeOnDelete();
            $table->string('adjustment_type', 24);
            $table->decimal('amount', 15, 2);
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('approved');
            $table->timestamps();
        });

        Schema::create('merchant_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('merchant_id')->unique()->constrained('merchants')->cascadeOnDelete();
            $table->decimal('total_cod_credited', 15, 2)->default(0.00);
            $table->decimal('total_charges_debited', 15, 2)->default(0.00);
            $table->decimal('total_settled', 15, 2)->default(0.00);
            $table->decimal('pending_settlement_balance', 15, 2)->default(0.00);
            $table->decimal('available_balance', 15, 2)->default(0.00);
            $table->timestamp('last_transaction_at')->nullable();
            $table->timestamps();
        });

        Schema::create('merchant_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('settlement_number', 40)->unique();
            $table->string('cycle', 24)->default('weekly');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('total_cod', 15, 2)->default(0.00);
            $table->decimal('delivery_charges', 15, 2)->default(0.00);
            $table->decimal('cod_charges', 15, 2)->default(0.00);
            $table->decimal('other_charges', 15, 2)->default(0.00);
            $table->decimal('adjustments', 15, 2)->default(0.00);
            $table->decimal('net_payable', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0.00);
            $table->decimal('remaining_amount', 15, 2)->default(0.00);
            $table->string('payment_method', 30)->default('bank_transfer');
            $table->string('payment_reference', 120)->nullable();
            $table->string('status', 30)->default('pending_approval')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('payment_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['merchant_id', 'status']);
        });

        Schema::create('merchant_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('merchant_wallet_id')->constrained('merchant_wallets')->cascadeOnDelete();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('parcel_id')->nullable()->constrained('parcels')->nullOnDelete();
            $table->foreignId('merchant_settlement_id')->nullable()->constrained('merchant_settlements')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('transaction_number', 40)->unique();
            $table->string('transaction_type', 40)->index();
            $table->string('direction', 12);
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_after', 15, 2);
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('description', 500);
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['merchant_id', 'created_at']);
        });

        Schema::create('settlement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_settlement_id')->constrained('merchant_settlements')->cascadeOnDelete();
            $table->foreignId('parcel_id')->unique()->constrained('parcels')->cascadeOnDelete();
            $table->decimal('cod_amount', 15, 2)->default(0.00);
            $table->decimal('delivery_charge', 15, 2)->default(0.00);
            $table->decimal('cod_charge', 15, 2)->default(0.00);
            $table->decimal('other_charges', 15, 2)->default(0.00);
            $table->decimal('net_amount', 15, 2)->default(0.00);
        });

        Schema::create('settlement_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_settlement_id')->constrained('merchant_settlements')->cascadeOnDelete();
            $table->string('payment_number', 40)->unique();
            $table->decimal('amount', 15, 2);
            $table->string('payment_method', 30);
            $table->string('payment_reference', 120);
            $table->foreignId('paid_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->useCurrent();
            $table->timestamp('verified_at')->nullable();
            $table->string('status', 24)->default('verified');
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_payments');
        Schema::dropIfExists('settlement_items');
        Schema::dropIfExists('merchant_wallet_transactions');
        Schema::dropIfExists('merchant_settlements');
        Schema::dropIfExists('merchant_wallets');
        Schema::dropIfExists('cod_adjustments');
        Schema::dropIfExists('cod_collections');
        Schema::dropIfExists('branch_cash_deposits');
    }
};
