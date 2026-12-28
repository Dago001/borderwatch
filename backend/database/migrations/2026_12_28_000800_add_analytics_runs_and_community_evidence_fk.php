<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_configs', function (Blueprint $table): void {
            $table->boolean('enforce_org_node_scoping')->default(false)->after('is_official_government_deployment');
        });

        Schema::table('community_submissions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'community_submissions_tenant_id_id_unique');
        });

        Schema::table('evidence_items', function (Blueprint $table): void {
            $table->index(['tenant_id', 'community_submission_id'], 'evidence_items_comm_sub_idx');
            $table->foreign(['tenant_id', 'community_submission_id'], 'evidence_items_comm_sub_fk')
                ->references(['tenant_id', 'id'])
                ->on('community_submissions')
                ->restrictOnDelete();
        });

        Schema::create('analytical_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['queued', 'running', 'completed', 'failed'])->default('queued');
            $table->unsignedSmallInteger('days_window')->default(30);
            $table->decimal('duplicate_radius_km', 6, 2)->default(5.00);
            $table->json('result_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at', 3)->nullable();
            $table->timestamp('completed_at', 3)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'created_at'], 'analytical_runs_tenant_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytical_runs');

        Schema::table('evidence_items', function (Blueprint $table): void {
            $table->dropForeign('evidence_items_comm_sub_fk');
            $table->dropIndex('evidence_items_comm_sub_idx');
        });

        Schema::table('community_submissions', function (Blueprint $table): void {
            $table->dropUnique('community_submissions_tenant_id_id_unique');
        });

        Schema::table('tenant_configs', function (Blueprint $table): void {
            $table->dropColumn('enforce_org_node_scoping');
        });
    }
};
