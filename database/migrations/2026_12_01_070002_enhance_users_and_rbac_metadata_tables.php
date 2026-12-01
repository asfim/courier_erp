<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained('companies')->nullOnDelete();
            $table->foreignId('primary_branch_id')->nullable()->after('company_id')->constrained('branches')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->after('primary_branch_id')->constrained('departments')->nullOnDelete();
            $table->string('user_type', 30)->default('staff')->after('name');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('employee_code', 40)->nullable()->after('phone');
            $table->string('avatar_path', 255)->nullable()->after('password');
            $table->string('status', 20)->default('active')->after('avatar_path');
            $table->boolean('two_factor_enabled')->default(false)->after('status');
            $table->text('two_factor_secret')->nullable()->after('two_factor_enabled');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            $table->unsignedSmallInteger('failed_login_attempts')->default(0)->after('two_factor_confirmed_at');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');
            $table->timestamp('last_login_at')->nullable()->after('locked_until');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->boolean('force_password_change')->default(false)->after('last_login_ip');
            $table->unsignedBigInteger('invited_by')->nullable()->after('force_password_change');
            $table->timestamp('invitation_accepted_at')->nullable()->after('invited_by');
            $table->softDeletes();

            $table->index(['company_id', 'status']);
            $table->index(['primary_branch_id', 'status']);
            $table->index(['user_type', 'status']);
            $table->index('phone');
        });

        Schema::create('branch_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_access_financials')->default(false);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'user_id']);
            $table->index(['user_id', 'is_primary']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->string('display_name', 120)->nullable()->after('name');
            $table->string('scope_level', 30)->default('branch')->after('guard_name');
            $table->string('description', 255)->nullable()->after('scope_level');
            $table->boolean('is_system')->default(true)->after('description');
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->string('module', 64)->nullable()->after('name')->index();
            $table->string('action', 40)->nullable()->after('module');
            $table->string('display_name', 120)->nullable()->after('action');
        });

        Schema::create('user_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 128)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitations');

        Schema::table('permissions', function (Blueprint $table) {
            $table->dropIndex(['module']);
            $table->dropColumn(['module', 'action', 'display_name']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'scope_level', 'description', 'is_system']);
        });

        Schema::dropIfExists('branch_users');

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropForeign(['primary_branch_id']);
            $table->dropForeign(['department_id']);
            $table->dropIndex(['company_id', 'status']);
            $table->dropIndex(['primary_branch_id', 'status']);
            $table->dropIndex(['user_type', 'status']);
            $table->dropIndex(['phone']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'company_id',
                'primary_branch_id',
                'department_id',
                'user_type',
                'phone',
                'employee_code',
                'avatar_path',
                'status',
                'two_factor_enabled',
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'failed_login_attempts',
                'locked_until',
                'last_login_at',
                'last_login_ip',
                'force_password_change',
                'invited_by',
                'invitation_accepted_at',
            ]);
        });
    }
};
