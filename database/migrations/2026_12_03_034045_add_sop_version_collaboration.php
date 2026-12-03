<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('job_title', 180)->nullable();
        });
        $this->dropSqlitePartialIndex();
        Schema::table('sop_versions', function (Blueprint $table) {
            $table->foreignUuid('previous_version_id')->nullable()->unique()->constrained('sop_versions')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestampTz('shared_access_approved_at')->nullable();
        });
        $this->restoreSqlitePartialIndex();
        Schema::create('sop_version_shared_units', function (Blueprint $table) {
            $table->foreignUuid('version_id')->constrained('sop_versions')->cascadeOnDelete();
            $table->string('organization_id');
            $table->primary(['version_id', 'organization_id']);
            $table->index(['organization_id', 'version_id']);
        });

        foreach (['sop_review_steps', 'sop_establishment_steps'] as $steps) {
            Schema::table($steps, function (Blueprint $table) {
                $table->string('approval_method', 16)->nullable();
                $table->string('signed_name', 255)->nullable();
                $table->string('signed_job_title', 180)->nullable();
                $table->uuid('verification_token')->nullable()->unique();
            });
        }

        Schema::create('sop_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('version_id')->constrained('sop_versions')->restrictOnDelete();
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('actor_name', 255);
            $table->string('action', 32);
            $table->text('note')->nullable();
            $table->json('changes')->nullable();
            $table->json('recipient_user_ids')->nullable();
            $table->timestampTz('created_at');
            $table->index(['version_id', 'id']);
        });

        foreach (['sop_review_events', 'sop_lifecycle_actions'] as $source) {
            DB::table($source.' as event')->join('users as actor', 'actor.id', '=', 'event.actor_id')
                ->select('event.id', 'event.version_id', 'event.actor_id', 'event.action', 'event.note', 'event.created_at', 'actor.name')
                ->orderBy('event.id')->chunkById(500, function ($events): void {
                    DB::table('sop_activities')->insert($events->map(fn ($event) => [
                        'version_id' => $event->version_id, 'actor_id' => $event->actor_id, 'actor_name' => $event->name,
                        'action' => match ($event->action) {
                            'initial' => 'review_approved',
                            'return', 'return_establishment' => 'returned',
                            'edit' => 'draft_edited',
                            'resubmit' => 'resubmitted',
                            default => $event->action,
                        },
                        'note' => $event->note, 'created_at' => $event->created_at,
                    ])->all());
                }, 'event.id', 'id');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_activities');
        foreach (['sop_review_steps', 'sop_establishment_steps'] as $steps) {
            Schema::table($steps, function (Blueprint $table) {
                $table->dropUnique(['verification_token']);
                $table->dropColumn(['approval_method', 'signed_name', 'signed_job_title', 'verification_token']);
            });
        }
        Schema::dropIfExists('sop_version_shared_units');
        $this->dropSqlitePartialIndex();
        Schema::table('sop_versions', function (Blueprint $table) {
            $table->dropForeign(['previous_version_id']);
            $table->dropUnique(['previous_version_id']);
            $table->dropColumn(['previous_version_id', 'lock_version', 'shared_access_approved_at']);
        });
        $this->restoreSqlitePartialIndex();
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('job_title'));
    }

    private function dropSqlitePartialIndex(): void
    {
        // SQLite rebuilds the table to add a foreign key and loses the index predicate.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX sop_versions_one_active');
        }
    }

    private function restoreSqlitePartialIndex(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX sop_versions_one_active ON sop_versions (sop_id) WHERE document_status = 'ACTIVE'");
        }
    }
};
