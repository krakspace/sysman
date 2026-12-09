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
        Schema::create('sop_reviewers', function (Blueprint $table): void {
            $table->bigInteger('id')->primary();
            $table->integer('sop_id')->nullable();
            $table->integer('employee_id')->nullable();
            $table->string('employee_code', 50)->nullable();
            $table->string('employee_name', 255)->nullable();
            $table->integer('position_id')->nullable();
            $table->string('position_code', 50)->nullable();
            $table->string('position_name', 255)->nullable();
            $table->integer('organization_id')->nullable();
            $table->string('organization_code', 50)->nullable();
            $table->string('organization_name', 255)->nullable();
            $table->integer('sort')->nullable();
            $table->integer('sign_id')->nullable();
            $table->uuid('sign_code')->nullable();
            $table->text('encrypted_code')->nullable();
            $table->text('public_url')->nullable();
            $table->string('sign_type', 20)->nullable();
            $table->string('signature_form', 20)->nullable();
            $table->integer('status')->nullable();
            $table->string('created_by', 100)->nullable();
            $table->string('updated_by', 100)->nullable();
            $table->string('deleted_by', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('sop_id')->references('id')->on('sops');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sop_reviewers');
    }
};
