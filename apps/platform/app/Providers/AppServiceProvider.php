<?php

namespace App\Providers;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Contracts\SendqonSendMaterial;
use App\Domain\Communication\Providers\DatabaseSendqonSendMaterial;
use App\Domain\Finance\Contracts\FinanceReceiptRenderer;
use App\Domain\Finance\Support\PrivateFinanceReceiptRenderer;
use App\Domain\Identity\Contracts\MfaChallengeBroker;
use App\Domain\Identity\Support\EncryptedTotpChallengeBroker;
use App\Domain\Intelligence\Contracts\EducationalAiProvider;
use App\Domain\Intelligence\Providers\OpenAiEducationalAssistant;
use App\Domain\Onboarding\Support\SystemActor;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use App\Support\Tenancy\RequestTenantContext;
use App\Support\Tenancy\TenantSupportAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, RequestTenantContext::class);
        $this->app->scoped(PostgresTenantScope::class);
        $this->app->scoped(TenantSupportAccess::class);
        $this->app->singleton(EducationalAiProvider::class, OpenAiEducationalAssistant::class);
        $this->app->bind(MfaChallengeBroker::class, EncryptedTotpChallengeBroker::class);
        $this->app->bind(SendqonSendMaterial::class, DatabaseSendqonSendMaterial::class);
        $this->app->bind(FinanceReceiptRenderer::class, PrivateFinanceReceiptRenderer::class);
    }

    public function boot(): void
    {
        Gate::before(
            fn (User $user, string $ability): ?bool => $user->platform_role === 'platform_system'
                ? SystemActor::allows($user, $ability)
                : ($user->isPlatformIdentity()
                    && ! $user->isPlatformOperatorReady()
                        ? false
                        : null),
        );

        RateLimiter::for('auth-token', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email')));
            $ipAddress = (string) $request->ip();

            return [
                Limit::perMinute((int) config('auth.login_attempts_per_minute', 5))
                    ->by(hash('sha256', $email.'|'.$ipAddress)),
                Limit::perMinute((int) config('auth.login_ip_attempts_per_minute', 30))
                    ->by(hash('sha256', $ipAddress)),
            ];
        });
        RateLimiter::for('owner-setup-auth', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email')));
            $ipAddress = (string) $request->ip();

            return [
                Limit::perMinute(5)->by('owner-setup-email:'.hash('sha256', $email.'|'.$ipAddress)),
                Limit::perMinute(30)->by('owner-setup-ip:'.hash('sha256', $ipAddress)),
            ];
        });
        RateLimiter::for('owner-setup-data', function (Request $request): Limit {
            return Limit::perMinute(30)->by('owner-setup-data:'.hash('sha256', (string) $request->ip().'|'.(string) $request->user()?->getAuthIdentifier()));
        });
        RateLimiter::for('school-signup', function (Request $request): array {
            $ip = hash('sha256', (string) $request->ip());

            return [
                Limit::perHour(10)->by('signup-hour:'.$ip),
                Limit::perDay(15)->by('signup-day:'.$ip),
            ];
        });
        RateLimiter::for('self-service-signup', function (Request $request): array {
            $ip = hash('sha256', (string) $request->ip());
            $email = $request->input('owner_email');
            $recipient = hash_hmac('sha256', is_string($email) ? Str::lower(trim($email)) : '', (string) config('app.key'));

            return [
                Limit::perHour(10)->by('self-service-ip:'.$ip),
                Limit::perDay(15)->by('self-service-day:'.$ip),
                Limit::perHour(5)->by('self-service-recipient:'.$recipient),
            ];
        });
        RateLimiter::for('school-signup-status', function (Request $request): Limit {
            return Limit::perMinute(30)->by('signup-status:'.hash('sha256', (string) $request->ip()));
        });
        RateLimiter::for(
            'platform-mfa',
            fn (Request $request): Limit => Limit::perMinute(5)->by(
                hash('sha256', (string) ($request->user()?->getAuthIdentifier()).'|'.(string) $request->ip()),
            ),
        );

        Gate::define(
            'platform.tenants.create',
            fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                && $user->email_verified_at !== null,
        );
        foreach ([
            'platform.onboarding.manage',
            'platform.onboarding.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_onboarding_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'platform.onboarding.approve',
            fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                && $user->email_verified_at !== null,
        );
        foreach ([
            'platform.imports.manage',
            'platform.imports.validate',
            'platform.imports.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_migration_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.imports.approve',
            'platform.imports.rollback',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                    && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'platform.imports.execute',
            fn (User $user): bool => in_array(
                $user->platform_role,
                ['platform_super_admin', 'platform_import_worker'],
                true,
            ),
        );
        foreach ([
            'platform.documents.templates.manage',
            'platform.documents.snapshots.capture',
            'platform.documents.renders.queue',
            'platform.documents.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_document_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.documents.release.approve',
            'platform.documents.release.revoke',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                    && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'platform.documents.renders.complete',
            fn (User $user): bool => in_array(
                $user->platform_role,
                ['platform_super_admin', 'platform_document_worker'],
                true,
            ),
        );
        Gate::define(
            'platform.documents.deliveries.record',
            fn (User $user): bool => in_array(
                $user->platform_role,
                ['platform_super_admin', 'platform_document_delivery_worker'],
                true,
            ),
        );
        foreach ([
            'academic_year.rollover.manage',
            'academic_year.rollover.assess',
            'academic_year.rollover.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_admin', 'academic_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'academic_year.rollover.approve',
            'academic_year.rollover.rollback',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_owner'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'academic_year.rollover.execute',
            fn (User $user): bool => in_array(
                $user->platform_role,
                ['platform_super_admin', 'academic_year_worker'],
                true,
            ),
        );
        foreach ([
            'workflows.definitions.manage',
            'workflows.tasks.read',
            'workflows.tasks.create',
            'workflows.tasks.delegate',
            'workflows.tasks.decide',
            'workflows.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_owner', 'institution_admin', 'workflow_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'workflows.definitions.approve',
            fn (User $user): bool => in_array(
                $user->platform_role,
                ['platform_super_admin', 'institution_owner'],
                true,
            ) && $user->email_verified_at !== null,
        );
        foreach ([
            'workflows.tasks.escalate',
            'workflows.tasks.complete',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'workflow_worker'],
                    true,
                ),
            );
        }
        foreach ([
            'platform.integrations.read',
            'platform.integrations.manage',
            'platform.integrations.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_integration_admin', 'institution_owner'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.integrations.approve',
            'platform.integrations.secrets.rotate',
            'platform.integrations.service_accounts.issue',
            'platform.integrations.webhooks.release',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_owner'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.integrations.webhooks.ingest',
            'platform.integrations.deliveries.record',
            'platform.integrations.health.record',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'integration_worker'],
                    true,
                ),
            );
        }
        foreach ([
            'platform.configuration.read',
            'platform.configuration.manage',
            'platform.configuration.reference.manage',
            'platform.configuration.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_owner', 'institution_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.configuration.approve',
            'platform.configuration.publish',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_owner'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.configuration.number.allocate',
            'platform.configuration.drift.record',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'configuration_worker', 'document_worker'],
                    true,
                ),
            );
        }
        foreach ([
            'platform.addons.read',
            'platform.addons.manage',
            'platform.addons.review',
            'platform.addons.activate',
            'platform.addons.rehearse',
            'platform.addons.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_owner', 'institution_admin', 'platform_extension_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.addons.approve',
            'platform.addons.rollback',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_owner'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.addons.install',
            'platform.addons.verify',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_extension_worker'],
                    true,
                ),
            );
        }
        foreach ([
            'platform.data_quality.read',
            'platform.data_quality.manage',
            'platform.data_quality.triage',
            'platform.data_quality.remediate',
            'platform.data_quality.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'institution_owner', 'institution_admin', 'data_steward'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'platform.data_quality.approve',
            fn (User $user): bool => in_array(
                $user->platform_role,
                ['platform_super_admin', 'institution_owner', 'data_owner'],
                true,
            ) && $user->email_verified_at !== null,
        );
        foreach ([
            'platform.data_quality.run',
            'platform.data_quality.execute',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'data_quality_worker'],
                    true,
                ),
            );
        }
        foreach ([
            'cafeteria.catalog.read',
            'cafeteria.catalog.manage',
            'cafeteria.orders.read',
            'cafeteria.orders.create',
            'cafeteria.orders.serve',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }

        foreach ([
            'wellbeing.read',
            'student_care.overview.read',
            'wellbeing.support.read',
            'wellbeing.manage',
            'wellbeing.behaviour',
            'wellbeing.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }

        foreach ([
            'intelligence.overview.read',
            'analytics.metrics.read',
            'intelligence.risk_signals.read',
            'intelligence.ai_governance.read',
            'extensions.catalog.read',
            'extensions.installations.read',
            'credentials.status.read',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
        Gate::define(
            'wellbeing.clinical',
            fn (User $user): bool => $user->hasTenantPermission('wellbeing.clinical'),
        );
        Gate::define(
            'wellbeing.safeguarding',
            fn (User $user): bool => $user->hasTenantPermission('wellbeing.safeguarding'),
        );
        foreach ([
            'wellbeing.approve',
            'wellbeing.disclose',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
        foreach ([
            'family_engagement.read',
            'family_engagement.services.read',
            'family_engagement.consents.read',
            'family_engagement.manage',
            'family_engagement.authority',
            'family_engagement.request',
            'family_engagement.appointment',
            'family_engagement.consent',
            'family_engagement.complaint',
            'family_engagement.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
        foreach ([
            'family_engagement.approve',
            'family_engagement.resolve',
            'family_engagement.appeal',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
        foreach ([
            'campus_safety.read',
            'campus_safety.readiness.read',
            'campus_safety.command.read',
            'campus_safety.manage',
            'campus_safety.plan',
            'campus_safety.drill',
            'campus_safety.command',
            'campus_safety.accountability',
            'campus_safety.reunification',
            'campus_safety.communicate',
            'campus_safety.review',
            'campus_safety.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
        Gate::define(
            'campus_safety.approve',
            fn (User $user): bool => $user->hasTenantPermission('campus_safety.approve'),
        );
        foreach ([
            'career.read',
            'career.manage',
            'career.portfolio',
            'career.publish',
            'career.opportunity',
            'career.apply',
            'career.review',
            'career.placement',
            'career.alumni',
            'career.mentor',
            'career.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
        Gate::define(
            'career.approve',
            fn (User $user): bool => $user->hasTenantPermission('career.approve'),
        );
        foreach ([
            'curriculum.read',
            'curriculum.manage',
            'curriculum.map',
            'curriculum.lesson.prepare',
            'curriculum.lesson.deliver',
            'curriculum.observe',
            'curriculum.recovery',
            'curriculum.calendar',
            'curriculum.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
        foreach ([
            'curriculum.approve',
            'curriculum.lesson.approve',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
        Gate::define(
            'platform.support.approve',
            fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                && $user->email_verified_at !== null,
        );
        foreach ([
            'platform.billing.plans.request',
            'platform.billing.subscriptions.request',
            'platform.billing.invoices.issue',
            'platform.billing.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_finance_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.billing.plans.approve',
            'platform.billing.subscriptions.approve',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                    && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'platform.billing.gateway.process',
            fn (User $user): bool => in_array(
                $user->platform_role,
                ['platform_super_admin', 'platform_billing_worker'],
                true,
            ),
        );
        foreach ([
            'platform.entitlements.policies.request',
            'platform.entitlements.overrides.request',
            'platform.entitlements.controls.request',
            'platform.entitlements.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_product_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.entitlements.policies.approve',
            'platform.entitlements.overrides.approve',
            'platform.entitlements.controls.approve',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                    && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'platform.entitlements.usage.record',
            fn (User $user): bool => in_array(
                $user->platform_role,
                ['platform_super_admin', 'platform_meter_worker'],
                true,
            ),
        );
        foreach ([
            'platform.operations.observe',
            'platform.operations.incidents.manage',
            'platform.operations.actions.request',
            'platform.operations.restore.verify',
            'platform.operations.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_operations_admin', 'platform_observability_worker'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        Gate::define(
            'platform.operations.actions.approve',
            fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                && $user->email_verified_at !== null,
        );
        foreach ([
            'platform.data_lifecycle.manage',
            'platform.data_lifecycle.export',
            'platform.data_lifecycle.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_privacy_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.data_lifecycle.approve',
            'platform.data_lifecycle.destruction.verify',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                    && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.security.policies.request',
            'platform.security.privacy.manage',
            'platform.security.keys.request',
            'platform.security.vendors.assess',
            'platform.security.findings.manage',
            'platform.security.attestations.record',
            'platform.security.reconcile',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => in_array(
                    $user->platform_role,
                    ['platform_super_admin', 'platform_security_admin', 'platform_privacy_admin'],
                    true,
                ) && $user->email_verified_at !== null,
            );
        }
        foreach ([
            'platform.security.policies.approve',
            'platform.security.privacy.approve',
            'platform.security.keys.approve',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->platform_role === 'platform_super_admin'
                    && $user->email_verified_at !== null,
            );
        }

        foreach ([
            'academics.sessions.manage',
            'academics.structure.read',
            'sis.students.enroll',
            'sis.students.promote',
            'sis.students.transfer',
            'sis.students.withdraw',
            'sis.students.graduate',
            'sis.students.readmit',
            'sis.students.read',
            'sis.student_id.issue',
            'sis.student_id.print',
            'sis.student_id.qr.release',
            'sis.student_id.qr.verify',
            'operations.staff_id.issue',
            'operations.staff_id.print',
            'operations.staff_id.qr.release',
            'operations.staff_id.qr.verify',
            'sis.students.profile.correct',
            'sis.students.profile.approve',
            'sis.households.transfer.request',
            'sis.households.transfer.approve',
            'sis.duplicates.reconcile',
            'sis.duplicates.approve',
            'sis.portals.manage',
            'sis.portal.self',
            'sis.migrations.rehearse',
            'academic_operations.overview.read',
            'attendance.registers.read',
            'timetable.entries.manage',
            'timetable.entries.read',
            'timetable.substitutions.request',
            'timetable.substitutions.approve',
            'attendance.registers.submit',
            'rewards.points.award',
            'rewards.points.read',
            'rewards.badges.read',
            'rewards.badges.manage',
            'rewards.badges.award',
            'rewards.leaderboard.read',
            'attendance.corrections.request',
            'attendance.corrections.approve',
            'staff_attendance.registers.submit',
            'exams.setup.manage',
            'exams.read',
            'exams.assessment_extensions.record',
            'exams.marks.enter',
            'exams.marks.lock',
            'exams.results.approve',
            'exams.results.publish',
            'exams.results.acknowledge',
            'academic_reports.export',
            'academic_reports.read',
            'admissions.applications.create',
            'admissions.applications.decide',
            'admissions.applications.read',
            'finance.fee_plans.publish',
            'finance.fee_plans.read',
            'finance.family_accounts.manage',
            'finance.family_accounts.read',
            'finance.adjustments.read',
            'finance.operations.read',
            'finance.fee_assignments.manage',
            'finance.invoices.post',
            'finance.payments.collect',
            'finance.gateways.manage',
            'finance.concessions.decide',
            'finance.refunds.decide',
            'finance.receipts.generate',
            'finance.reminders.manage',
            'finance.reminders.approve',
            'finance.accounting_periods.request_close',
            'finance.accounting_periods.close',
            'finance.exports.generate',
            'lms.overview.read',
            'lms.courses.read',
            'lms.assessments.read',
            'lms.gradebook.read',
            'live_classes.sessions.read',
            'communications.campaigns.read',
            'lms.courses.create',
            'lms.courses.publish',
            'lms.enrollments.manage',
            'lms.submissions.create',
            'lms.gradebook.manage',
            'lms.quiz_attempts.create',
            'question_bank.read',
            'question_bank.author',
            'question_bank.review',
            'question_bank.assemble',
            'question_bank.results.record',
            'question_bank.analysis.read',
            'live_classes.sessions.manage',
            'live_classes.attendance.ingest',
            'communications.campaigns.create',
            'communications.campaigns.approve',
            'communications.templates.manage',
            'communications.templates.publish',
            'communications.providers.manage',
            'communications.delivery_receipts.read',
            'cafeteria.catalog.read',
            'cafeteria.catalog.manage',
            'cafeteria.orders.serve',
            'cafeteria.orders.create',
            'cafeteria.orders.read',
            'sports.registers.read',
            'sports.registers.create',
            'sports.registers.update',
            'sports.registers.delete',
            'operations.overview.read',
            'operations.people.read',
            'operations.library.read',
            'operations.library.categories.manage',
            'operations.transport.read',
            'operations.hostel.read',
            'operations.hostel.fees.read',
            'operations.hostel.fees.manage',
            'operations.hostel.fees.bill',
            'operations.hostel.fees.collect',
            'operations.hostel.visitors.read',
            'operations.hostel.visitors.register',
            'operations.hostel.visitors.transition',
            'operations.inventory.read',
            'operations.front_office.read',
            'operations.front_office.calls.read',
            'operations.front_office.calls.register',
            'operations.front_office.visits.register',
            'operations.front_office.visits.transition',
            'operations.inventory.movements.post',
            'operations.library.issue',
            'operations.transport.events.record',
            'operations.payroll.approve',
            'operations.employees.create',
            'operations.employees.transition',
            'operations.front_office.visits.register',
            'operations.front_office.visits.transition',
            'operations.hostel.allocate',
            'operations.hostel.leave.decide',
            'operations.leave.decide',
            'operations.library.fines.post',
            'operations.library.reservations.create',
            'operations.library.return',
            'operations.payroll.exports.generate',
            'operations.payroll.prepare',
            'operations.procurement.requisitions.create',
            'operations.procurement.requisitions.decide',
            'operations.recruitment.manage',
            'operations.service_desk.tickets.create',
            'operations.transport.location.record',
            'lms.interoperability.import',
            'lms.interoperability.approve',
            'lms.xapi.ingest',
            'lms.lti.launch',
            'lms.discussions.moderate',
            'lms.certificates.issue',
            'lms.realtime.publish',
            'analytics.snapshots.record',
            'intelligence.risk_signals.create',
            'intelligence.risk_signals.review',
            'intelligence.assistants.run',
            'intelligence.retrieval.approve',
            'intelligence.runtime_policies.manage',
            'intelligence.evaluations.record',
            'extensions.packages.submit',
            'extensions.packages.verify',
            'extensions.security_scans.record',
            'extensions.installations.request',
            'extensions.installations.approve',
            'extensions.pack_activations.approve',
            'credentials.issue',
            'mobile.overview.read',
            'mobile.installations.read',
            'mobile.sync.read',
            'mobile.push.read',
            'mobile.handoffs.read',
            'mobile.journeys.read',
            'mobile.releases.read',
            'mobile.devices.register',
            'mobile.devices.revoke',
            'mobile.bootstrap.read',
            'mobile.sync.pull',
            'mobile.sync.commands',
            'mobile.push.manage',
            'mobile.deep-links.create',
            'mobile.deep-links.verify-server-event',
            'mobile.media.create',
            'mobile.media.release',
            'mobile.background-jobs.create',
            'mobile.releases.prepare',
            'mobile.releases.approve',
            'release.overview.read',
            'release.migrations.read',
            'release.evidence.read',
            'release.restores.read',
            'release.uat.read',
            'release.candidates.read',
            'release.cutovers.read',
            'release.migrations.record',
            'release.evidence.record',
            'release.restore.verify',
            'release.uat.sign',
            'release.candidates.prepare',
            'release.cutovers.prepare',
            'release.decisions.make',
            'identity.invitations.manage',
            'identity.roles.manage',
            'identity.roles.assign',
            'identity.domains.manage',
            'identity.support.request',
        ] as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->hasTenantPermission($permission),
            );
        }
    }
}
