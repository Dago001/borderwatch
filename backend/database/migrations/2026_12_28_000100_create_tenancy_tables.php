<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->char('iso_alpha2', 2)->unique();
            $table->char('iso_alpha3', 3)->unique();
            $table->string('name', 120);
            $table->string('default_timezone', 64)->default('UTC');
            $table->string('default_locale', 16)->default('en');
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->enum('deployment_model', ['shared', 'dedicated', 'private_gov'])->default('shared');
            $table->enum('status', ['active', 'suspended', 'archived'])->default('active');
            $table->string('data_residency_region', 64)->default('sovereign-local');
            $table->boolean('allow_cross_border_sharing')->default(false);
            $table->timestamps();

            $table->index(['status', 'code']);
        });

        Schema::create('tenant_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('theme_key', 64)->default('default');
            $table->string('institution_name', 160);
            $table->string('primary_color_hex', 16)->default('#1B365D');
            $table->string('default_locale', 16)->default('en');
            $table->json('supported_locales');
            $table->string('timezone', 64)->default('UTC');
            $table->json('terminology')->nullable();
            $table->json('community_policy')->nullable();
            $table->json('emergency_guidance')->nullable();
            $table->boolean('is_official_government_deployment')->default(false);
            $table->string('pilot_notice', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('org_nodes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('node_type', 64); // organisation, agency, department, command, unit, border_post
            $table->string('code', 64);
            $table->string('name', 160);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'node_type']);
            $table->index(['tenant_id', 'parent_id']);
            // Composite uniqueness + FK makes cross-tenant parent links impossible at the DB layer
            $table->unique(['tenant_id', 'id'], 'org_nodes_tenant_id_id_unique');
            $table->foreign(['tenant_id', 'parent_id'], 'org_nodes_tenant_parent_fk')
                ->references(['tenant_id', 'id'])
                ->on('org_nodes')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('org_nodes');
        Schema::dropIfExists('tenant_configs');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('countries');
    }
};
