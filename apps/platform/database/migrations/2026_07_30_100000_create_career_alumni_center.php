<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('career_policy_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->unsignedInteger('version');
            $table->string('policy_key_hash', 64);
            $table->string('portfolio_rules_checksum', 64);
            $table->string('opportunity_rules_checksum', 64);
            $table->string('alumni_rules_checksum', 64);
            $table->unsignedInteger('publication_expiry_days');
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 32)->default('pending_approval');
            $table->timestampTz('effective_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'version']);
            $table->unique(['tenant_id', 'policy_key_hash']);
        });

        Schema::create('learner_portfolios', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('portfolio_key_hash', 64);
            $table->string('learner_reference_hash', 64);
            $table->unsignedInteger('version');
            $table->string('headline_checksum', 64);
            $table->string('skills_checksum', 64);
            $table->string('visibility', 24)->default('private');
            $table->string('owner_hash', 64);
            $table->string('status', 24)->default('draft');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'portfolio_key_hash']);
            $table->unique(['tenant_id', 'learner_reference_hash', 'version']);
        });

        Schema::create('portfolio_evidence_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('portfolio_id');
            $table->string('evidence_key_hash', 64);
            $table->string('evidence_type', 48);
            $table->string('source_reference_hash', 64);
            $table->string('artifact_checksum', 64);
            $table->string('verification_status', 24)->default('pending');
            $table->string('verified_by_hash', 64)->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'evidence_key_hash']);
            $table->foreign('portfolio_id')->references('id')->on('learner_portfolios')->cascadeOnDelete();
        });

        Schema::create('portfolio_publication_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('portfolio_id');
            $table->string('publication_key_hash', 64);
            $table->string('audience_code', 48);
            $table->string('field_set_checksum', 64);
            $table->string('consent_checksum', 64);
            $table->string('approved_by_hash', 64);
            $table->timestampTz('published_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'publication_key_hash']);
            $table->foreign('portfolio_id')->references('id')->on('learner_portfolios')->restrictOnDelete();
        });

        Schema::create('career_opportunities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('opportunity_key_hash', 64);
            $table->string('provider_reference_hash', 64);
            $table->string('opportunity_type', 32);
            $table->string('title_checksum', 64);
            $table->string('criteria_checksum', 64);
            $table->string('fairness_review_checksum', 64);
            $table->string('requested_by_hash', 64);
            $table->string('approved_by_hash', 64)->nullable();
            $table->string('status', 24)->default('pending_approval');
            $table->timestampTz('opens_at');
            $table->timestampTz('closes_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'opportunity_key_hash']);
            $table->index(['tenant_id', 'opportunity_type', 'status', 'closes_at']);
        });

        Schema::create('career_applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('opportunity_id');
            $table->string('application_key_hash', 64);
            $table->string('learner_reference_hash', 64);
            $table->uuid('portfolio_id');
            $table->string('consent_checksum', 64);
            $table->string('submission_checksum', 64);
            $table->string('state', 24)->default('submitted');
            $table->timestampTz('submitted_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'application_key_hash']);
            $table->unique(['tenant_id', 'opportunity_id', 'learner_reference_hash']);
            $table->foreign('opportunity_id')->references('id')->on('career_opportunities')->restrictOnDelete();
            $table->foreign('portfolio_id')->references('id')->on('learner_portfolios')->restrictOnDelete();
        });

        Schema::create('career_application_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('application_id');
            $table->unsignedInteger('sequence');
            $table->string('transition_code', 32);
            $table->string('actor_hash', 64);
            $table->string('decision_checksum', 64);
            $table->timestampTz('occurred_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'application_id', 'sequence']);
            $table->foreign('application_id')->references('id')->on('career_applications')->cascadeOnDelete();
        });

        Schema::create('career_placements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('placement_key_hash', 64);
            $table->uuid('application_id');
            $table->string('provider_reference_hash', 64);
            $table->string('outcome_code', 32);
            $table->string('evidence_checksum', 64);
            $table->string('verified_by_hash', 64);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'placement_key_hash']);
            $table->unique(['tenant_id', 'application_id']);
            $table->foreign('application_id')->references('id')->on('career_applications')->restrictOnDelete();
        });

        Schema::create('alumni_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('transition_key_hash', 64);
            $table->string('learner_reference_hash', 64);
            $table->string('alumni_reference_hash', 64);
            $table->string('graduation_evidence_checksum', 64);
            $table->string('contact_consent_checksum', 64);
            $table->string('status', 24)->default('active');
            $table->timestampTz('transitioned_at');
            $table->timestampTz('consent_expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'transition_key_hash']);
            $table->unique(['tenant_id', 'alumni_reference_hash']);
        });

        Schema::create('alumni_mentorship_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('match_key_hash', 64);
            $table->uuid('alumni_profile_id');
            $table->string('learner_reference_hash', 64);
            $table->string('purpose_code', 48);
            $table->string('safeguarding_checksum', 64);
            $table->string('consent_checksum', 64);
            $table->string('approved_by_hash', 64);
            $table->string('status', 24)->default('active');
            $table->timestampTz('starts_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'match_key_hash']);
            $table->foreign('alumni_profile_id')->references('id')->on('alumni_profiles')->restrictOnDelete();
        });

        Schema::create('alumni_engagements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('engagement_key_hash', 64);
            $table->uuid('alumni_profile_id');
            $table->string('engagement_type', 48);
            $table->string('purpose_checksum', 64);
            $table->string('consent_checksum', 64);
            $table->string('outcome_checksum', 64)->nullable();
            $table->timestampTz('scheduled_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'engagement_key_hash']);
            $table->foreign('alumni_profile_id')->references('id')->on('alumni_profiles')->restrictOnDelete();
        });

        Schema::create('career_reconciliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('reconciliation_key_hash', 64);
            $table->string('snapshot_checksum', 64);
            $table->unsignedInteger('portfolio_count');
            $table->unsignedInteger('evidence_item_count');
            $table->unsignedInteger('publication_count');
            $table->unsignedInteger('opportunity_count');
            $table->unsignedInteger('application_count');
            $table->unsignedInteger('placement_count');
            $table->unsignedInteger('alumni_count');
            $table->unsignedInteger('mentorship_count');
            $table->unsignedInteger('engagement_count');
            $table->unsignedInteger('control_count');
            $table->unsignedInteger('passed_control_count');
            $table->unsignedInteger('blocking_item_count');
            $table->string('verified_by_hash', 64);
            $table->timestampTz('verified_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'reconciliation_key_hash']);
        });

        Schema::create('career_audit_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('event_code', 96);
            $table->string('aggregate_type', 48);
            $table->uuid('aggregate_id');
            $table->string('actor_hash', 64);
            $table->string('evidence_checksum', 64);
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->index(['tenant_id', 'aggregate_type', 'aggregate_id']);
        });

        foreach ([
            'career_policy_versions',
            'learner_portfolios',
            'portfolio_evidence_items',
            'portfolio_publication_receipts',
            'career_opportunities',
            'career_applications',
            'career_application_events',
            'career_placements',
            'alumni_profiles',
            'alumni_mentorship_matches',
            'alumni_engagements',
            'career_reconciliations',
            'career_audit_receipts',
        ] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY {$table}_tenant_isolation ON {$table}
                USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)
                WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::uuid)",
            );
        }
    }

    public function down(): void
    {
        foreach ([
            'career_audit_receipts',
            'career_reconciliations',
            'alumni_engagements',
            'alumni_mentorship_matches',
            'alumni_profiles',
            'career_placements',
            'career_application_events',
            'career_applications',
            'career_opportunities',
            'portfolio_publication_receipts',
            'portfolio_evidence_items',
            'learner_portfolios',
            'career_policy_versions',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
