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
        Schema::create('sop_approval_settings', function (Blueprint $table) {
            $table->string('organization_code')->primary();
            $table->json('configuration');
            $table->timestamp('updated_at');
        });

        Schema::create('sop_submissions', function (Blueprint $table) {
            $table->id();
            $table->uuid('drafter_id');
            $table->string('draft_key', 80);
            $table->json('snapshot');
            $table->timestamp('created_at');
            $table->unique(['drafter_id', 'draft_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sop_submissions');
        Schema::dropIfExists('sop_approval_settings');
    }
};
