<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_review_steps', function (Blueprint $table) {
            $table->foreignUuid('version_id')->constrained('sop_versions')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignUuid('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('initialed_at')->nullable();
            $table->primary(['version_id', 'position']);
            $table->unique(['version_id', 'reviewer_id']);
            $table->index('reviewer_id');
        });
        Schema::create('sop_review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('version_id')->constrained('sop_versions')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('recipient_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 32);
            $table->unsignedInteger('position');
            $table->text('note')->nullable();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_review_events');
        Schema::dropIfExists('sop_review_steps');
    }
};
