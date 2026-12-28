<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('uuid')->unique()->after('id');
            $table->enum('status', ['active', 'suspended', 'deactivated'])->default('active')->after('password');
            $table->boolean('is_platform_operator')->default(false)->after('status');
            $table->boolean('mfa_enabled')->default(false)->after('is_platform_operator');
            $table->text('mfa_secret_encrypted')->nullable()->after('mfa_enabled');
            $table->timestamp('mfa_confirmed_at')->nullable()->after('mfa_secret_encrypted');
            $table->string('preferred_locale', 16)->default('en')->after('mfa_confirmed_at');
            $table->string('preferred_timezone', 64)->nullable()->after('preferred_locale');
            $table->timestamp('last_login_at')->nullable()->after('preferred_timezone');
            $table->softDeletes();

            $table->index(['status', 'email']);
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->string('slug', 64);
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('requires_mfa')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 96)->unique();
            $table->string('module', 64);
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('memberships', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->unsignedBigInteger('org_node_id')->nullable();
            $table->enum('status', ['active', 'suspended', 'revoked'])->default('active');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'tenant_id']);
            $table->index(['tenant_id', 'status']);
            $table->foreign(['tenant_id', 'org_node_id'], 'memberships_tenant_org_node_fk')
                ->references(['tenant_id', 'id'])
                ->on('org_nodes')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropIndex(['status', 'email']);
            $table->dropColumn([
                'uuid',
                'status',
                'is_platform_operator',
                'mfa_enabled',
                'mfa_secret_encrypted',
                'mfa_confirmed_at',
                'preferred_locale',
                'preferred_timezone',
                'last_login_at',
            ]);
        });
    }
};
