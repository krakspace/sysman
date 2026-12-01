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
        Schema::create('sop_lifecycle_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('version_id')->constrained('sop_versions')->restrictOnDelete();
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 32);
            $table->text('note');
            $table->timestampTz('created_at');
            $table->unique(['version_id', 'action']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sop_lifecycle_actions');
    }
};
