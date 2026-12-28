<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_reporters', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('reporting_mode', ['identified', 'confidential', 'anonymous'])->default('confidential');
            $table->text('contact_name_encrypted')->nullable();
            $table->text('contact_phone_encrypted')->nullable();
            $table->text('contact_email_encrypted')->nullable();
            $table->string('preferred_language', 16)->default('en');
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'community_reporters_tenant_id_id_unique');
            $table->index(['tenant_id', 'reporting_mode']);
        });

        Schema::create('community_submissions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference_number', 64);
            $table->unsignedBigInteger('reporter_id')->nullable();
            $table->unsignedBigInteger('category_id');
            $table->enum('verification_status', [
                'UNVERIFIED',
                'ACKNOWLEDGED',
                'CLARIFICATION_REQUESTED',
                'REFERRED',
                'LINKED',
                'ACCEPTED',
                'CLOSED',
            ])->default('UNVERIFIED');
            $table->text('description');
            $table->string('country_code', 2)->nullable();
            $table->string('administrative_area', 120)->nullable();
            $table->string('community_name', 160)->nullable();
            $table->string('location_description', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('preferred_language', 16)->default('en');
            $table->dateTime('approximate_occurred_at', 3)->nullable();
            $table->dateTime('received_at', 3);
            $table->unsignedBigInteger('linked_incident_id')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closure_reason')->nullable();
            $table->text('public_status_message')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'reference_number']);
            $table->index(['tenant_id', 'verification_status', 'received_at'], 'comm_sub_queue_idx');
            $table->foreign(['tenant_id', 'reporter_id'], 'comm_sub_reporter_fk')
                ->references(['tenant_id', 'id'])->on('community_reporters')->restrictOnDelete();
            $table->foreign(['tenant_id', 'category_id'], 'comm_sub_category_fk')
                ->references(['tenant_id', 'id'])->on('incident_categories')->restrictOnDelete();
            $table->foreign(['tenant_id', 'linked_incident_id'], 'comm_sub_incident_fk')
                ->references(['tenant_id', 'id'])->on('incidents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_submissions');
        Schema::dropIfExists('community_reporters');
    }
};
