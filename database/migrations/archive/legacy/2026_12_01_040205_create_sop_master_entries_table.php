<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_master_entries', function (Blueprint $table) {
            $table->id();
            $table->string('organization_id');
            $table->string('title', 180);
            $table->foreignUuid('sop_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->unique(['organization_id', 'title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_master_entries');
    }
};
