-- SQLite schema from the legacy SOP migrations before the SIMSOP consolidation.
-- Loaded only by tests that exercise the UUID-based SOP workflow.
CREATE TABLE IF NOT EXISTS "users"(
  "id" varchar not null,
  "username" varchar not null,
  "name" varchar not null,
  "email" varchar not null,
  "phone_number" varchar,
  "employee_code" varchar,
  "organization_id" varchar,
  "organization_code" varchar,
  "password" varchar not null,
  "is_active" tinyint(1) not null default '1',
  "failed_login_attempts" integer not null default '0',
  "locked_until" datetime,
  "remember_token" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  "job_title" varchar,
  primary key("id")
);
CREATE UNIQUE INDEX "users_username_unique" on "users"("username");
CREATE UNIQUE INDEX "users_email_unique" on "users"("email");
CREATE INDEX "users_employee_code_index" on "users"("employee_code");
CREATE TABLE IF NOT EXISTS "password_reset_tokens"(
  "email" varchar not null,
  "token" varchar not null,
  "created_at" datetime,
  primary key("email")
);
CREATE TABLE IF NOT EXISTS "sessions"(
  "id" varchar not null,
  "user_id" varchar,
  "ip_address" varchar,
  "user_agent" text,
  "payload" text not null,
  "last_activity" integer not null,
  primary key("id")
);
CREATE INDEX "sessions_user_id_index" on "sessions"("user_id");
CREATE INDEX "sessions_last_activity_index" on "sessions"("last_activity");
CREATE TABLE IF NOT EXISTS "cache"(
  "key" varchar not null,
  "value" text not null,
  "expiration" integer not null,
  primary key("key")
);
CREATE INDEX "cache_expiration_index" on "cache"("expiration");
CREATE TABLE IF NOT EXISTS "cache_locks"(
  "key" varchar not null,
  "owner" varchar not null,
  "expiration" integer not null,
  primary key("key")
);
CREATE INDEX "cache_locks_expiration_index" on "cache_locks"("expiration");
CREATE TABLE IF NOT EXISTS "jobs"(
  "id" integer primary key autoincrement not null,
  "queue" varchar not null,
  "payload" text not null,
  "attempts" integer not null,
  "reserved_at" integer,
  "available_at" integer not null,
  "created_at" integer not null
);
CREATE INDEX "jobs_queue_index" on "jobs"("queue");
CREATE TABLE IF NOT EXISTS "job_batches"(
  "id" varchar not null,
  "name" varchar not null,
  "total_jobs" integer not null,
  "pending_jobs" integer not null,
  "failed_jobs" integer not null,
  "failed_job_ids" text not null,
  "options" text,
  "cancelled_at" integer,
  "created_at" integer not null,
  "finished_at" integer,
  primary key("id")
);
CREATE TABLE IF NOT EXISTS "failed_jobs"(
  "id" integer primary key autoincrement not null,
  "uuid" varchar not null,
  "connection" varchar not null,
  "queue" varchar not null,
  "payload" text not null,
  "exception" text not null,
  "failed_at" datetime not null default CURRENT_TIMESTAMP
);
CREATE INDEX "failed_jobs_connection_queue_failed_at_index" on "failed_jobs"(
  "connection",
  "queue",
  "failed_at"
);
CREATE UNIQUE INDEX "failed_jobs_uuid_unique" on "failed_jobs"("uuid");
CREATE TABLE IF NOT EXISTS "draft_backups"(
  "session_key" varchar not null,
  "draft_key" varchar not null,
  "version" integer not null,
  "title" varchar not null,
  "content" text not null,
  "updated_at" datetime not null,
  primary key("session_key", "draft_key")
);
CREATE TABLE IF NOT EXISTS "permissions"(
  "uuid" varchar not null,
  "name" varchar not null,
  "guard_name" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  primary key("uuid")
);
CREATE UNIQUE INDEX "permissions_name_guard_name_unique" on "permissions"(
  "name",
  "guard_name"
);
CREATE TABLE IF NOT EXISTS "roles"(
  "uuid" varchar not null,
  "name" varchar not null,
  "guard_name" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  primary key("uuid")
);
CREATE UNIQUE INDEX "roles_name_guard_name_unique" on "roles"(
  "name",
  "guard_name"
);
CREATE TABLE IF NOT EXISTS "model_has_permissions"(
  "permission_id" varchar not null,
  "model_type" varchar not null,
  "model_id" varchar not null,
  foreign key("permission_id") references "permissions"("uuid") on delete cascade,
  primary key("permission_id", "model_id", "model_type")
);
CREATE INDEX "model_has_permissions_model_id_model_type_index" on "model_has_permissions"(
  "model_id",
  "model_type"
);
CREATE TABLE IF NOT EXISTS "model_has_roles"(
  "role_id" varchar not null,
  "model_type" varchar not null,
  "model_id" varchar not null,
  foreign key("role_id") references "roles"("uuid") on delete cascade,
  primary key("role_id", "model_id", "model_type")
);
CREATE INDEX "model_has_roles_model_id_model_type_index" on "model_has_roles"(
  "model_id",
  "model_type"
);
CREATE TABLE IF NOT EXISTS "role_has_permissions"(
  "permission_id" varchar not null,
  "role_id" varchar not null,
  foreign key("permission_id") references "permissions"("uuid") on delete cascade,
  foreign key("role_id") references "roles"("uuid") on delete cascade,
  primary key("permission_id", "role_id")
);
CREATE TABLE IF NOT EXISTS "sops"(
  "id" varchar not null,
  "number" varchar,
  "organization_id" varchar not null,
  "created_by" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  "submission_key" varchar,
  foreign key("created_by") references "users"("id") on delete restrict,
  primary key("id")
);
CREATE UNIQUE INDEX "sops_number_unique" on "sops"("number");
CREATE INDEX "sops_organization_id_index" on "sops"("organization_id");
CREATE TABLE IF NOT EXISTS "sop_master_entries"(
  "id" integer primary key autoincrement not null,
  "organization_id" varchar not null,
  "title" varchar not null,
  "sop_id" varchar,
  foreign key("sop_id") references "sops"("id") on delete set null
);
CREATE UNIQUE INDEX "sop_master_entries_organization_id_title_unique" on "sop_master_entries"(
  "organization_id",
  "title"
);
CREATE UNIQUE INDEX "sop_master_entries_sop_id_unique" on "sop_master_entries"(
  "sop_id"
);
CREATE TABLE IF NOT EXISTS "sop_review_steps"(
  "version_id" varchar not null,
  "position" integer not null,
  "reviewer_id" varchar not null,
  "initialed_at" datetime,
  "approval_method" varchar,
  "signed_name" varchar,
  "signed_job_title" varchar,
  "verification_token" varchar,
  foreign key("version_id") references "sop_versions"("id") on delete cascade,
  foreign key("reviewer_id") references "users"("id") on delete restrict,
  primary key("version_id", "position")
);
CREATE UNIQUE INDEX "sop_review_steps_version_id_reviewer_id_unique" on "sop_review_steps"(
  "version_id",
  "reviewer_id"
);
CREATE INDEX "sop_review_steps_reviewer_id_index" on "sop_review_steps"(
  "reviewer_id"
);
CREATE TABLE IF NOT EXISTS "sop_review_events"(
  "id" integer primary key autoincrement not null,
  "version_id" varchar not null,
  "actor_id" varchar not null,
  "recipient_id" varchar,
  "action" varchar not null,
  "position" integer not null,
  "note" text,
  "created_at" datetime not null,
  foreign key("version_id") references "sop_versions"("id") on delete cascade,
  foreign key("actor_id") references "users"("id") on delete restrict,
  foreign key("recipient_id") references "users"("id") on delete restrict
);
CREATE TABLE IF NOT EXISTS "sop_approval_settings"(
  "organization_code" varchar not null,
  "configuration" text not null,
  "updated_at" datetime not null,
  primary key("organization_code")
);
CREATE TABLE IF NOT EXISTS "sop_submissions"(
  "id" integer primary key autoincrement not null,
  "drafter_id" varchar not null,
  "draft_key" varchar not null,
  "snapshot" text not null,
  "created_at" datetime not null
);
CREATE UNIQUE INDEX "sop_submissions_drafter_id_draft_key_unique" on "sop_submissions"(
  "drafter_id",
  "draft_key"
);
CREATE UNIQUE INDEX "sops_created_by_submission_key_unique" on "sops"(
  "created_by",
  "submission_key"
);
CREATE TABLE IF NOT EXISTS "sop_establishment_steps"(
  "version_id" varchar not null,
  "position" integer not null,
  "establisher_id" varchar not null,
  "approved_at" datetime,
  "approval_method" varchar,
  "signed_name" varchar,
  "signed_job_title" varchar,
  "verification_token" varchar,
  foreign key("version_id") references "sop_versions"("id") on delete cascade,
  foreign key("establisher_id") references "users"("id") on delete restrict,
  primary key("version_id", "position")
);
CREATE UNIQUE INDEX "sop_establishment_steps_version_id_establisher_id_unique" on "sop_establishment_steps"(
  "version_id",
  "establisher_id"
);
CREATE INDEX "sop_establishment_steps_establisher_id_index" on "sop_establishment_steps"(
  "establisher_id"
);
CREATE TABLE IF NOT EXISTS "sop_lifecycle_actions"(
  "id" integer primary key autoincrement not null,
  "version_id" varchar not null,
  "actor_id" varchar not null,
  "action" varchar not null,
  "note" text not null,
  "created_at" datetime not null,
  foreign key("version_id") references "sop_versions"("id") on delete restrict,
  foreign key("actor_id") references "users"("id") on delete restrict
);
CREATE UNIQUE INDEX "sop_lifecycle_actions_version_id_action_unique" on "sop_lifecycle_actions"(
  "version_id",
  "action"
);
CREATE TABLE IF NOT EXISTS "sop_number_sequences"(
  "prefix" varchar not null,
  "last_number" integer not null default '0',
  primary key("prefix")
);
CREATE TABLE IF NOT EXISTS "sop_versions"(
  "id" varchar not null,
  "sop_id" varchar not null,
  "revision" integer not null,
  "title" varchar not null,
  "content" text not null,
  "visibility" varchar not null,
  "workflow_status" varchar not null default('DRAFT'),
  "document_status" varchar,
  "established_at" datetime,
  "published_at" datetime,
  "effective_date" date,
  "review_date" date,
  "expired_date" date,
  "created_at" datetime,
  "updated_at" datetime,
  "previous_version_id" varchar,
  "lock_version" integer not null default '0',
  "shared_access_approved_at" datetime,
  foreign key("sop_id") references "sops"("id") on delete restrict on update no action,
  foreign key("previous_version_id") references "sop_versions"("id") on delete restrict,
  primary key("id")
);
CREATE UNIQUE INDEX "sop_versions_sop_id_revision_unique" on "sop_versions"(
  "sop_id",
  "revision"
);
CREATE UNIQUE INDEX "sop_versions_previous_version_id_unique" on "sop_versions"(
  "previous_version_id"
);
CREATE UNIQUE INDEX sop_versions_one_active ON sop_versions(
  sop_id
) WHERE document_status = 'ACTIVE';
CREATE TABLE IF NOT EXISTS "sop_version_shared_units"(
  "version_id" varchar not null,
  "organization_id" varchar not null,
  foreign key("version_id") references "sop_versions"("id") on delete cascade,
  primary key("version_id", "organization_id")
);
CREATE INDEX "sop_version_shared_units_organization_id_version_id_index" on "sop_version_shared_units"(
  "organization_id",
  "version_id"
);
CREATE UNIQUE INDEX "sop_review_steps_verification_token_unique" on "sop_review_steps"(
  "verification_token"
);
CREATE UNIQUE INDEX "sop_establishment_steps_verification_token_unique" on "sop_establishment_steps"(
  "verification_token"
);
CREATE TABLE IF NOT EXISTS "sop_activities"(
  "id" integer primary key autoincrement not null,
  "version_id" varchar not null,
  "actor_id" varchar not null,
  "actor_name" varchar not null,
  "action" varchar not null,
  "note" text,
  "changes" text,
  "recipient_user_ids" text,
  "created_at" datetime not null,
  foreign key("version_id") references "sop_versions"("id") on delete restrict,
  foreign key("actor_id") references "users"("id") on delete restrict
);
CREATE INDEX "sop_activities_version_id_id_index" on "sop_activities"(
  "version_id",
  "id"
);
CREATE TABLE IF NOT EXISTS "sop_notifications"(
  "id" integer primary key autoincrement not null,
  "event_id" varchar not null,
  "recipient_id" varchar not null,
  "version_id" varchar not null,
  "title" varchar not null,
  "revision" integer not null,
  "action" varchar not null,
  "created_at" datetime not null,
  "read_at" datetime,
  "toast_claimed_at" datetime,
  foreign key("recipient_id") references "users"("id") on delete cascade,
  foreign key("version_id") references "sop_versions"("id") on delete cascade
);
CREATE UNIQUE INDEX "sop_notifications_event_id_recipient_id_unique" on "sop_notifications"(
  "event_id",
  "recipient_id"
);
CREATE INDEX "sop_notifications_recipient_id_id_index" on "sop_notifications"(
  "recipient_id",
  "id"
);
CREATE INDEX "sop_notifications_unseen_index" on "sop_notifications"(
  "recipient_id",
  "read_at",
  "toast_claimed_at",
  "id"
);
CREATE TABLE IF NOT EXISTS "sop_version_unit_access"(
  "version_id" varchar not null,
  "organization_id" varchar not null,
  "kind" varchar not null,
  "approved_at" datetime,
  foreign key("version_id") references "sop_versions"("id") on delete cascade,
  primary key("version_id", "organization_id", "kind")
);
CREATE INDEX "sop_unit_access_organization" on "sop_version_unit_access"(
  "organization_id",
  "version_id"
);
