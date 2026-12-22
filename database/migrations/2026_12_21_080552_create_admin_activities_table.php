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
        Schema::create('admin_activities', function (Blueprint $table) {
            $table->id();
            $table->uuid('actor_id');
            $table->string('actor_name');
            $table->string('target_type', 20);
            $table->uuid('target_id');
            $table->string('target_name');
            $table->string('action', 20);
            $table->json('changes');
            $table->timestampTz('created_at');
            $table->index(['target_type', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_activities');
    }
};
