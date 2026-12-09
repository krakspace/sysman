<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sso_identities', function (Blueprint $table): void {
            $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('provider');
            $table->string('identifier');
            $table->primary(['provider', 'identifier']);
        });

        Schema::create('sop_workflow_states', function (Blueprint $table): void {
            $table->bigInteger('sop_id')->primary();
            $table->string('workflow_status', 32)->default('DRAFT');
            $table->string('document_status', 32)->nullable();
            $table->string('visibility', 20)->default('Private');
            $table->unsignedInteger('lock_version')->default(0);
            $table->date('effective_date')->nullable();
            $table->date('review_date')->nullable();
            $table->date('expired_date')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->foreign('sop_id')->references('id')->on('sops')->cascadeOnDelete();
        });

        Schema::create('sop_activities', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('sop_id');
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_name');
            $table->string('action', 32);
            $table->text('note')->nullable();
            $table->json('changes')->nullable();
            $table->json('recipient_user_ids')->nullable();
            $table->timestampTz('created_at');
            $table->foreign('sop_id')->references('id')->on('sops')->restrictOnDelete();
            $table->index(['sop_id', 'created_at', 'id']);
        });

        Schema::create('sop_unit_access', function (Blueprint $table): void {
            $table->bigInteger('sop_id');
            $table->integer('organization_id');
            $table->string('kind', 12);
            $table->timestampTz('approved_at')->nullable();
            $table->primary(['sop_id', 'organization_id', 'kind']);
            $table->index(['organization_id', 'sop_id']);
            $table->foreign('sop_id')->references('id')->on('sops')->cascadeOnDelete();
        });

        Schema::create('sop_notifications', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 160);
            $table->foreignUuid('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->bigInteger('sop_id');
            $table->string('title', 150);
            $table->integer('revision_number');
            $table->string('action', 32);
            $table->timestampTz('created_at');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('toast_claimed_at')->nullable();
            $table->foreign('sop_id')->references('id')->on('sops')->cascadeOnDelete();
            $table->unique(['event_id', 'recipient_id']);
            $table->index(['recipient_id', 'read_at', 'toast_claimed_at', 'id'], 'sop_notifications_unseen_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_notifications');
        Schema::dropIfExists('sop_unit_access');
        Schema::dropIfExists('sop_activities');
        Schema::dropIfExists('sop_workflow_states');
        Schema::dropIfExists('sso_identities');
    }
};
