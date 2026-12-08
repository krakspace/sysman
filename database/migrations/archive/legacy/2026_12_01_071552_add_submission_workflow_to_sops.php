<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sops', function (Blueprint $table) {
            $table->string('submission_key', 80)->nullable();
            $table->unique(['created_by', 'submission_key']);
        });

        Schema::create('sop_establishment_steps', function (Blueprint $table) {
            $table->foreignUuid('version_id')->constrained('sop_versions')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignUuid('establisher_id')->constrained('users')->restrictOnDelete();
            $table->primary(['version_id', 'position']);
            $table->unique(['version_id', 'establisher_id']);
            $table->index('establisher_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_establishment_steps');
        Schema::table('sops', function (Blueprint $table) {
            $table->dropUnique(['created_by', 'submission_key']);
            $table->dropColumn('submission_key');
        });
    }
};
