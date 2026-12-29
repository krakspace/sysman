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
        Schema::create('establisher_settings', function (Blueprint $table): void {
            $table->id();
            $table->integer('position_id');
            $table->string('position_code', 50);
            $table->string('position_name', 255);
            $table->integer('organization_id');
            $table->string('organization_code', 50);
            $table->string('organization_name', 255);
            $table->string('created_by', 100);
            $table->string('updated_by', 100)->nullable()->default(null);
            $table->string('deleted_by', 100)->nullable()->default(null);
            $table->timestamps();
            $table->softDeletes();
            $table->index('organization_id');
            $table->index('position_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('establisher_settings');
    }
};
