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
        Schema::create('sops', function (Blueprint $table): void {
            $table->bigInteger('id')->primary();
            $table->integer('reference_id')->nullable();
            $table->integer('status')->nullable();
            $table->string('title', 150)->nullable();
            $table->string('type', 50)->nullable();
            $table->string('code', 100)->nullable();
            $table->integer('revision_number')->nullable();
            $table->string('revision_code', 10)->nullable();
            $table->timestamp('establish_at')->nullable();
            $table->string('establish_by', 50)->nullable();
            $table->integer('sign_id')->nullable();
            $table->uuid('sign_code')->nullable();
            $table->text('encrypted_code')->nullable();
            $table->text('public_url')->nullable();
            $table->string('sign_type', 20)->nullable();
            $table->string('signature_form', 20)->nullable();
            $table->string('summary', 255)->nullable();
            $table->string('goal', 255)->nullable();
            $table->text('policy')->nullable();
            $table->text('procedure')->nullable();
            $table->integer('organization_id')->nullable();
            $table->string('organization_code', 50)->nullable();
            $table->string('organization_name', 255)->nullable();
            $table->string('created_by', 100)->nullable();
            $table->string('updated_by', 100)->nullable();
            $table->string('deleted_by', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['code', 'revision_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sops');
    }
};
