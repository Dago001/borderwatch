<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_policies', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('record_type', 64); // incident, evidence_item, community_submission, audit_event
            $table->enum('data_classification', ['public', 'internal', 'restricted', 'confidential'])->default('restricted');
            $table->string('lawful_purpose', 255);
            $table->unsignedInteger('retention_days');
            $table->boolean('archive_before_delete')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'record_type']);
        });

        Schema::create('legal_holds', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('target_type', 64); // incident, evidence_item
            $table->uuid('target_uuid');
            $table->string('reference_code', 64);
            $table->text('reason');
            $table->foreignId('placed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('placed_at', 3)->useCurrent();
            $table->timestamp('released_at', 3)->nullable();
            $table->foreignId('released_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'target_type', 'target_uuid', 'released_at'], 'legal_holds_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_holds');
        Schema::dropIfExists('retention_policies');
    }
};
