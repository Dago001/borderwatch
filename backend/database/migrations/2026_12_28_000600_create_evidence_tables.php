<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('evidence_reference', 64);
            $table->unsignedBigInteger('incident_id')->nullable();
            $table->unsignedBigInteger('community_submission_id')->nullable();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('original_filename', 255);
            $table->string('declared_mime_type', 120)->nullable();
            $table->string('detected_mime_type', 120);
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('storage_disk', 64)->default('evidence_private');
            $table->string('storage_path', 500);
            $table->string('source_declaration', 255)->default('officer_capture');
            $table->char('client_sha256', 64)->nullable();
            $table->char('server_sha256', 64);
            $table->json('capture_metadata')->nullable();
            $table->enum('review_status', ['received', 'verified', 'quarantined', 'legal_hold'])->default('received');
            $table->dateTime('received_at', 3);
            $table->timestamps();

            $table->unique(['tenant_id', 'evidence_reference']);
            $table->unique(['tenant_id', 'id'], 'evidence_items_tenant_id_id_unique');
            $table->index(['tenant_id', 'incident_id']);
            $table->foreign(['tenant_id', 'incident_id'], 'evidence_items_incident_fk')
                ->references(['tenant_id', 'id'])->on('incidents')->restrictOnDelete();
        });

        Schema::create('evidence_derivatives', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('evidence_item_id');
            $table->string('derivative_type', 64); // thumbnail, web_preview
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('storage_disk', 64)->default('evidence_private');
            $table->string('storage_path', 500);
            $table->char('sha256', 64);
            $table->timestamps();

            $table->foreign(['tenant_id', 'evidence_item_id'], 'evidence_deriv_item_fk')
                ->references(['tenant_id', 'id'])->on('evidence_items')->cascadeOnDelete();
        });

        Schema::create('evidence_hashes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('evidence_item_id');
            $table->string('algorithm', 32)->default('SHA-256');
            $table->char('hash_value', 64);
            $table->enum('verification_result', ['initial', 'match', 'mismatch']);
            $table->foreignId('calculated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('calculated_at', 3)->useCurrent();

            $table->index(['tenant_id', 'evidence_item_id', 'calculated_at'], 'ev_hash_item_idx');
            $table->foreign(['tenant_id', 'evidence_item_id'], 'evidence_hashes_item_fk')
                ->references(['tenant_id', 'id'])->on('evidence_items')->restrictOnDelete();
        });

        Schema::create('evidence_custody_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('evidence_item_id');
            $table->string('event_type', 64); // received, verified, accessed, downloaded, transferred, exported, legal_hold_applied, tamper_detected
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('recorded_at', 3)->useCurrent();

            $table->index(['tenant_id', 'evidence_item_id', 'recorded_at'], 'ev_custody_item_idx');
            $table->foreign(['tenant_id', 'evidence_item_id'], 'evidence_custody_item_fk')
                ->references(['tenant_id', 'id'])->on('evidence_items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_custody_events');
        Schema::dropIfExists('evidence_hashes');
        Schema::dropIfExists('evidence_derivatives');
        Schema::dropIfExists('evidence_items');
    }
};
