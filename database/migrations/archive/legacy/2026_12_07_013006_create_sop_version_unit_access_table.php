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
        Schema::create('sop_version_unit_access', function (Blueprint $table): void {
            $table->foreignUuid('version_id')->constrained('sop_versions')->cascadeOnDelete();
            $table->string('organization_id');
            $table->string('kind', 12);
            $table->timestampTz('approved_at')->nullable();
            $table->primary(['version_id', 'organization_id', 'kind'], 'sop_unit_access_primary');
            $table->index(['organization_id', 'version_id'], 'sop_unit_access_organization');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sop_version_unit_access');
    }
};
