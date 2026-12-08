<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number')->nullable()->unique();
            $table->string('organization_id')->index();
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('sop_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sop_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('title', 180);
            $table->jsonb('content');
            $table->string('visibility', 16);
            $table->string('workflow_status', 32)->default('DRAFT');
            $table->string('document_status', 16)->nullable();
            $table->timestampTz('established_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->date('effective_date')->nullable();
            $table->date('review_date')->nullable();
            $table->date('expired_date')->nullable();
            $table->timestamps();
            $table->unique(['sop_id', 'revision']);
        });

        DB::statement("CREATE UNIQUE INDEX sop_versions_one_active ON sop_versions (sop_id) WHERE document_status = 'ACTIVE'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sop_versions');
        Schema::dropIfExists('sops');
    }
};
