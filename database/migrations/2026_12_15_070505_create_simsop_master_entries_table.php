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
        Schema::create('simsop_master_entries', function (Blueprint $table) {
            $table->id();
            $table->string('organization_id');
            $table->string('title', 180);
            $table->bigInteger('sop_id')->nullable()->unique();
            $table->foreign('sop_id')->references('id')->on('sops')->nullOnDelete();
            $table->unique(['organization_id', 'title']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('simsop_master_entries');
    }
};
