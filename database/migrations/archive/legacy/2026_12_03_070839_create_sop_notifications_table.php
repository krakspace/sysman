<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sop_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 160);
            $table->foreignUuid('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('version_id')->constrained('sop_versions')->cascadeOnDelete();
            $table->string('title', 180);
            $table->unsignedInteger('revision');
            $table->string('action', 32);
            $table->timestampTz('created_at');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('toast_claimed_at')->nullable();

            $table->unique(['event_id', 'recipient_id']);
            $table->index(['recipient_id', 'id']);
            $table->index(['recipient_id', 'read_at', 'toast_claimed_at', 'id'], 'sop_notifications_unseen_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sop_notifications');
    }
};
