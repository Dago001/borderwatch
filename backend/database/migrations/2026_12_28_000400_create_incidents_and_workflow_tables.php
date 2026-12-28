<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incident_categories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name', 160);
            $table->string('description', 500)->nullable();
            $table->enum('audience', ['officer', 'community', 'both'])->default('both');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id'], 'incident_categories_tenant_id_id_unique');
        });

        Schema::create('workflow_stages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 64); // draft, submitted, received, initial_review, clarification_required, referred, under_assessment, verified, closed, rejected
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_initial')->default(false);
            $table->boolean('is_terminal')->default(false);
            $table->boolean('requires_separation_of_duties')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id'], 'workflow_stages_tenant_id_id_unique');
        });

        Schema::create('workflow_transitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('from_stage_id');
            $table->unsignedBigInteger('to_stage_id');
            $table->string('action_code', 64); // submit, receive, review, request_clarification, refer, verify, reject, close, reopen
            $table->string('required_permission', 96)->default('incidents.review');
            $table->boolean('requires_reason')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'from_stage_id', 'to_stage_id'], 'wf_trans_unique');
            $table->foreign(['tenant_id', 'from_stage_id'], 'wf_trans_from_fk')
                ->references(['tenant_id', 'id'])->on('workflow_stages')->restrictOnDelete();
            $table->foreign(['tenant_id', 'to_stage_id'], 'wf_trans_to_fk')
                ->references(['tenant_id', 'id'])->on('workflow_stages')->restrictOnDelete();
        });

        Schema::create('incidents', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference_number', 64);
            $table->uuid('client_record_id')->nullable();
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('reporting_org_node_id')->nullable();
            $table->foreignId('reporting_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('current_stage_id');
            $table->foreignId('assigned_reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description');
            $table->text('initial_assessment')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('administrative_region', 120)->nullable();
            $table->string('border_area', 160)->nullable();
            $table->string('location_description', 255)->nullable();
            $table->dateTime('occurred_at', 3);
            $table->dateTime('reported_at', 3);
            $table->dateTime('received_at', 3);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_draft')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'reference_number']);
            $table->unique(['tenant_id', 'client_record_id']);
            $table->unique(['tenant_id', 'id'], 'incidents_tenant_id_id_unique');
            $table->index(['tenant_id', 'current_stage_id', 'received_at']);
            $table->foreign(['tenant_id', 'category_id'], 'incidents_category_fk')
                ->references(['tenant_id', 'id'])->on('incident_categories')->restrictOnDelete();
            $table->foreign(['tenant_id', 'current_stage_id'], 'incidents_stage_fk')
                ->references(['tenant_id', 'id'])->on('workflow_stages')->restrictOnDelete();
            $table->foreign(['tenant_id', 'reporting_org_node_id'], 'incidents_org_node_fk')
                ->references(['tenant_id', 'id'])->on('org_nodes')->restrictOnDelete();
        });

        Schema::create('incident_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('incident_id');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('accuracy_meters')->nullable();
            $table->enum('precision_level', ['exact', 'approximate', 'redacted'])->default('exact');
            $table->timestamps();

            $table->unique(['tenant_id', 'incident_id']);
            $table->foreign(['tenant_id', 'incident_id'], 'incident_locations_incident_fk')
                ->references(['tenant_id', 'id'])->on('incidents')->cascadeOnDelete();
        });

        // Native MySQL 8.4 Spatial POINT with SRID 4326 (WGS 84) + Spatial Index
        DB::statement('ALTER TABLE incident_locations ADD COLUMN coordinates POINT NOT NULL SRID 4326 AFTER longitude');
        DB::statement('ALTER TABLE incident_locations ADD SPATIAL INDEX incident_locations_coordinates_spatial (coordinates)');

        Schema::create('incident_revisions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('incident_id');
            $table->unsignedInteger('version');
            $table->foreignId('changed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('change_reason', 255)->nullable();
            $table->json('snapshot');
            $table->timestamp('recorded_at', 3)->useCurrent();

            $table->unique(['tenant_id', 'incident_id', 'version']);
            $table->foreign(['tenant_id', 'incident_id'], 'incident_revisions_incident_fk')
                ->references(['tenant_id', 'id'])->on('incidents')->restrictOnDelete();
        });

        Schema::create('review_actions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('incident_id');
            $table->foreignId('reviewer_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('from_stage_id');
            $table->unsignedBigInteger('to_stage_id');
            $table->string('action_code', 64);
            $table->text('notes')->nullable();
            $table->timestamp('recorded_at', 3)->useCurrent();

            $table->index(['tenant_id', 'incident_id', 'recorded_at']);
            $table->foreign(['tenant_id', 'incident_id'], 'review_actions_incident_fk')
                ->references(['tenant_id', 'id'])->on('incidents')->restrictOnDelete();
        });

        Schema::create('sync_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('idempotency_key', 128);
            $table->string('endpoint', 128);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_status');
            $table->json('response_body');
            $table->timestamp('created_at', 3)->useCurrent();

            $table->unique(['tenant_id', 'idempotency_key'], 'sync_idemp_tenant_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_idempotency_keys');
        Schema::dropIfExists('review_actions');
        Schema::dropIfExists('incident_revisions');
        Schema::dropIfExists('incident_locations');
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('workflow_transitions');
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('incident_categories');
    }
};
