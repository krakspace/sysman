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
        Schema::create('attachments', function (Blueprint $table): void {
            $table->bigInteger('id')->primary();
            $table->string('module', 255)->nullable();
            $table->integer('module_id')->nullable();
            $table->text('original_name')->nullable();
            $table->text('storage_name')->nullable();
            $table->string('disk')->nullable()->default('rustfs');
            $table->text('path')->nullable();
            $table->text('url')->nullable();
            $table->string('bucket', 100)->nullable();
            $table->text('etag')->nullable();
            $table->string('version_id', 100)->nullable();
            $table->string('visibility', 20)->nullable()->default('private');
            $table->json('meta_data')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->string('extension', 20)->nullable();
            $table->integer('file_size')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->string('version', 20)->nullable();
            $table->string('created_by', 100)->nullable();
            $table->string('updated_by', 100)->nullable();
            $table->string('deleted_by', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
