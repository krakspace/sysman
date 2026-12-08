<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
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
            $this->signatureColumns($table);
            $table->string('summary', 255)->nullable();
            $table->string('goal', 255)->nullable();
            $table->text('policy')->nullable();
            $table->text('procedure')->nullable();
            $this->organizationColumns($table);
            $this->auditColumns($table);
            $table->unique(['code', 'revision_number']);
        });

        $this->createSignatoryTable('sop_drafters');
        $this->createSignatoryTable('sop_reviewers');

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
            $this->auditColumns($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('sop_reviewers');
        Schema::dropIfExists('sop_drafters');
        Schema::dropIfExists('sops');
    }

    private function createSignatoryTable(string $name): void
    {
        Schema::create($name, function (Blueprint $table): void {
            $table->bigInteger('id')->primary();
            $table->integer('sop_id')->nullable();
            $table->integer('employee_id')->nullable();
            $table->string('employee_code', 50)->nullable();
            $table->string('employee_name', 255)->nullable();
            $table->integer('position_id')->nullable();
            $table->string('position_code', 50)->nullable();
            $table->string('position_name', 255)->nullable();
            $this->organizationColumns($table);
            $table->integer('sort')->nullable();
            $this->signatureColumns($table);
            $table->integer('status')->nullable();
            $this->auditColumns($table);
            $table->foreign('sop_id')->references('id')->on('sops');
        });
    }

    private function signatureColumns(Blueprint $table): void
    {
        $table->integer('sign_id')->nullable();
        $table->uuid('sign_code')->nullable();
        $table->text('encrypted_code')->nullable();
        $table->text('public_url')->nullable();
        $table->string('sign_type', 20)->nullable();
        $table->string('signature_form', 20)->nullable();
    }

    private function organizationColumns(Blueprint $table): void
    {
        $table->integer('organization_id')->nullable();
        $table->string('organization_code', 50)->nullable();
        $table->string('organization_name', 255)->nullable();
    }

    private function auditColumns(Blueprint $table): void
    {
        $table->string('created_by', 100)->nullable();
        $table->string('updated_by', 100)->nullable();
        $table->string('deleted_by', 100)->nullable();
        $table->timestamps();
        $table->softDeletes();
    }
};
