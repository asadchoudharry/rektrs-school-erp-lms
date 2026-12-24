<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AcademicOperations\AcademicOperationsQueryController;
use App\Http\Controllers\Api\V1\AcademicOperations\AcademicReportController;
use App\Http\Controllers\Api\V1\AcademicOperations\AssessmentExtensionEvidenceController;
use App\Http\Controllers\Api\V1\AcademicOperations\AssessmentMarksController;
use App\Http\Controllers\Api\V1\AcademicOperations\AttendanceCorrectionController;
use App\Http\Controllers\Api\V1\AcademicOperations\AttendanceRegisterController;
use App\Http\Controllers\Api\V1\AcademicOperations\ExamResultTransitionController;
use App\Http\Controllers\Api\V1\AcademicOperations\ExamSetupController;
use App\Http\Controllers\Api\V1\AcademicOperations\ResultAcknowledgementController;
use App\Http\Controllers\Api\V1\AcademicOperations\StaffAttendanceRegisterController;
use App\Http\Controllers\Api\V1\AcademicOperations\TimetableEntryController;
use App\Http\Controllers\Api\V1\AcademicOperations\TimetableSubstitutionController;
use App\Http\Controllers\Api\V1\Academics\AcademicSessionController;
use App\Http\Controllers\Api\V1\Academics\AcademicStructureController;
use App\Http\Controllers\Api\V1\Academics\CurriculumQualityCenterController;
use App\Http\Controllers\Api\V1\Academics\SubjectController;
use App\Http\Controllers\Api\V1\Academics\SubjectOfferingController;
use App\Http\Controllers\Api\V1\Admissions\AdmissionApplicationController;
use App\Http\Controllers\Api\V1\Authentication\AccessTokenController;
use App\Http\Controllers\Api\V1\Authentication\FreshOwnerAcademicSetupController;
use App\Http\Controllers\Api\V1\Authentication\FreshSchoolOwnerClaimController;
use App\Http\Controllers\Api\V1\Authentication\InvitedStaffRegistrationController;
use App\Http\Controllers\Api\V1\Cafeteria\CafeteriaCatalogController;
use App\Http\Controllers\Api\V1\Cafeteria\CafeteriaOrderController;
use App\Http\Controllers\Api\V1\CampusSafety\CampusSafetyCenterController;
use App\Http\Controllers\Api\V1\Career\CareerAlumniCenterController;
use App\Http\Controllers\Api\V1\Communication\CommunicationAdminController;
use App\Http\Controllers\Api\V1\Communication\CommunicationCampaignController;
use App\Http\Controllers\Api\V1\Communication\CommunicationDeliveryReceiptQueryController;
use App\Http\Controllers\Api\V1\Communication\SendqonDeliveryCallbackController;
use App\Http\Controllers\Api\V1\FamilyEngagement\FamilyEngagementCenterController;
use App\Http\Controllers\Api\V1\Finance\AdmissionsFinanceQueryController;
use App\Http\Controllers\Api\V1\Finance\FamilyFinanceController;
use App\Http\Controllers\Api\V1\Finance\FeePlanController;
use App\Http\Controllers\Api\V1\Finance\FinanceAdjustmentController;
use App\Http\Controllers\Api\V1\Finance\FinanceOperationsController;
use App\Http\Controllers\Api\V1\Finance\MerchantGatewayCallbackController;
use App\Http\Controllers\Api\V1\Finance\MerchantGatewayProfileController;
use App\Http\Controllers\Api\V1\Identity\IdentityAccessController;
use App\Http\Controllers\Api\V1\Intelligence\AiProviderCredentialController;
use App\Http\Controllers\Api\V1\Intelligence\IntelligenceOperationsController;
use App\Http\Controllers\Api\V1\Intelligence\IntelligenceQueryController;
use App\Http\Controllers\Api\V1\Learning\LearningExtensionsController;
use App\Http\Controllers\Api\V1\Learning\LiveClassController;
use App\Http\Controllers\Api\V1\Learning\LmsAssessmentController;
use App\Http\Controllers\Api\V1\Learning\LmsCommunicationsQueryController;
use App\Http\Controllers\Api\V1\Learning\LmsCourseController;
use App\Http\Controllers\Api\V1\Learning\QuestionBankController;
use App\Http\Controllers\Api\V1\Mobile\MobileOperationsController;
use App\Http\Controllers\Api\V1\Mobile\MobileQueryController;
use App\Http\Controllers\Api\V1\Operations\ExtendedOperationsController;
use App\Http\Controllers\Api\V1\Operations\FrontOfficeCallController;
use App\Http\Controllers\Api\V1\Operations\FrontOfficeOperationsController;
use App\Http\Controllers\Api\V1\Operations\GatePassController;
use App\Http\Controllers\Api\V1\Operations\HostelFeeController;
use App\Http\Controllers\Api\V1\Operations\HostelOperationsController;
use App\Http\Controllers\Api\V1\Operations\HostelVisitorController;
use App\Http\Controllers\Api\V1\Operations\InventoryOperationsController;
use App\Http\Controllers\Api\V1\Operations\LibraryCategoryController;
use App\Http\Controllers\Api\V1\Operations\LibraryCirculationRuleController;
use App\Http\Controllers\Api\V1\Operations\LibraryOperationsController;
use App\Http\Controllers\Api\V1\Operations\OperationsQueryController;
use App\Http\Controllers\Api\V1\Operations\PeopleOperationsController;
use App\Http\Controllers\Api\V1\Operations\StaffDigitalIdController;
use App\Http\Controllers\Api\V1\Operations\StaffSelfServiceController;
use App\Http\Controllers\Api\V1\Operations\TransportOperationsController;
use App\Http\Controllers\Api\V1\Platform\AcademicYearRolloverController;
use App\Http\Controllers\Api\V1\Platform\AddonCompatibilityCenterController;
use App\Http\Controllers\Api\V1\Platform\ConfigurationCenterController;
use App\Http\Controllers\Api\V1\Platform\DataLifecycleController;
use App\Http\Controllers\Api\V1\Platform\DataQualityCenterController;
use App\Http\Controllers\Api\V1\Platform\DocumentCenterController;
use App\Http\Controllers\Api\V1\Platform\ImportCenterController;
use App\Http\Controllers\Api\V1\Platform\IntegrationCenterController;
use App\Http\Controllers\Api\V1\Platform\PlatformBillingController;
use App\Http\Controllers\Api\V1\Platform\PlatformEntitlementController;
use App\Http\Controllers\Api\V1\Platform\PlatformOperationsController;
use App\Http\Controllers\Api\V1\Platform\PlatformSecurityController;
use App\Http\Controllers\Api\V1\Platform\TenantOnboardingController;
use App\Http\Controllers\Api\V1\Platform\TenantProvisioningController;
use App\Http\Controllers\Api\V1\Platform\WorkflowCenterController;
use App\Http\Controllers\Api\V1\PublicSite\SchoolSignupController;
use App\Http\Controllers\Api\V1\PublicSite\SelfServiceSignupController;
use App\Http\Controllers\Api\V1\Release\ReleaseOperationsController;
use App\Http\Controllers\Api\V1\Release\ReleaseReadinessQueryController;
use App\Http\Controllers\Api\V1\Rewards\AwardBadgeController;
use App\Http\Controllers\Api\V1\Rewards\AwardPointsController;
use App\Http\Controllers\Api\V1\Rewards\CreateBadgeDefinitionController;
use App\Http\Controllers\Api\V1\Rewards\RewardsQueryController;
use App\Http\Controllers\Api\V1\Sis\GuardianRecordsController;
use App\Http\Controllers\Api\V1\Sis\SisMigrationRehearsalController;
use App\Http\Controllers\Api\V1\Sis\SisPortalController;
use App\Http\Controllers\Api\V1\Sis\StudentDigitalIdController;
use App\Http\Controllers\Api\V1\Sis\StudentDirectoryController;
use App\Http\Controllers\Api\V1\Sis\StudentEnrollmentController;
use App\Http\Controllers\Api\V1\Sis\StudentGovernanceController;
use App\Http\Controllers\Api\V1\Sis\StudentLifecycleController;
use App\Http\Controllers\Api\V1\Sis\StudentProfileCorrectionController;
use App\Http\Controllers\Api\V1\Sis\StudentPromotionController;
use App\Http\Controllers\Api\V1\Sports\SportsRegisterController;
use App\Http\Controllers\Api\V1\StudentCare\StudentCareQueryController;
use App\Http\Controllers\Api\V1\Wellbeing\WellbeingCenterController;
use Illuminate\Support\Facades\Route;

// Public intake; self-service provisioning is separately feature-gated.
Route::get('v1/public/plans', [SelfServiceSignupController::class, 'plans'])->middleware('throttle:school-signup-status');
Route::post('v1/public/self-service-signup', [SelfServiceSignupController::class, 'store'])->middleware('throttle:self-service-signup');

Route::prefix('v1/public/school-applications')->group(function (): void {
    Route::post('/', [SchoolSignupController::class, 'store'])
        ->middleware('throttle:school-signup')->name('api.v1.public.school-applications.store');
    Route::get('{application}/status', [SchoolSignupController::class, 'status'])
        ->middleware('throttle:school-signup-status')->whereUuid('application')
        ->name('api.v1.public.school-applications.status');
});

Route::prefix('v1/auth')->group(function (): void {
    Route::post('staff-invitations/proof', [InvitedStaffRegistrationController::class, 'proof'])
        ->middleware('throttle:auth-token')->name('api.v1.auth.staff-invitations.proof');
    Route::post('staff-invitations/accept-existing', [InvitedStaffRegistrationController::class, 'acceptExisting'])
        ->middleware('throttle:auth-token')->name('api.v1.auth.staff-invitations.accept-existing');
    Route::post('staff-invitations/register', [InvitedStaffRegistrationController::class, 'register'])
        ->middleware('throttle:auth-token')->name('api.v1.auth.staff-invitations.register');
    Route::post('fresh-school-owner/claim', FreshSchoolOwnerClaimController::class)
        ->middleware('throttle:auth-token')
        ->name('api.v1.auth.fresh-school-owner.claim');
    Route::post('fresh-school-owner/setup-session', [FreshOwnerAcademicSetupController::class, 'session'])
        ->middleware('throttle:owner-setup-auth')->name('api.v1.auth.fresh-school-owner.setup-session');
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('fresh-school-owner/setup-status', [FreshOwnerAcademicSetupController::class, 'status'])
            ->middleware('throttle:owner-setup-data')->name('api.v1.auth.fresh-school-owner.setup-status');
        Route::post('fresh-school-owner/academic-setup', [FreshOwnerAcademicSetupController::class, 'configure'])
            ->middleware('throttle:owner-setup-data')->name('api.v1.auth.fresh-school-owner.academic-setup');
    });

    Route::post('tokens', [AccessTokenController::class, 'store'])
        ->middleware('throttle:auth-token')
        ->name('api.v1.auth.tokens.store');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('me', [AccessTokenController::class, 'show'])
            ->name('api.v1.auth.me.show');
        Route::delete('token', [AccessTokenController::class, 'destroyCurrent'])
            ->name('api.v1.auth.token.destroy');
        Route::delete('tokens', [AccessTokenController::class, 'destroyAll'])
            ->name('api.v1.auth.tokens.destroy');
    });
});

Route::prefix('v1/platform')
    ->middleware(['auth:sanctum', 'platform.operator'])
    ->group(function (): void {
        Route::post('tenants', TenantProvisioningController::class)
            ->name('api.v1.platform.tenants.store');
        Route::get('school-applications', [SchoolSignupController::class, 'index'])
            ->name('api.v1.platform.school-applications.index');
        Route::patch('school-applications/{application}/review', [SchoolSignupController::class, 'review'])
            ->whereUuid('application')->name('api.v1.platform.school-applications.review');
        Route::post('school-applications/{application}/provision', [SchoolSignupController::class, 'provision'])
            ->whereUuid('application')->name('api.v1.platform.school-applications.provision');
        Route::post('billing/plans/{plan}/versions', [PlatformBillingController::class, 'stagePlan'])
            ->whereUuid('plan')
            ->name('api.v1.platform.billing.plan-versions.store');
        Route::post('billing/plan-versions/{version}/approval', [PlatformBillingController::class, 'approvePlan'])
            ->whereUuid('version')
            ->name('api.v1.platform.billing.plan-versions.approve');
        Route::post('entitlements/plans/{plan}/policies', [PlatformEntitlementController::class, 'stagePolicy'])
            ->whereUuid('plan')
            ->name('api.v1.platform.entitlements.policies.store');
        Route::post('entitlements/policy-versions/{version}/approval', [PlatformEntitlementController::class, 'approvePolicy'])
            ->whereUuid('version')
            ->name('api.v1.platform.entitlements.policies.approve');
    });

Route::prefix('v1/platform/billing')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('subscriptions/{subscription}/change-requests', [PlatformBillingController::class, 'requestSubscriptionChange'])
            ->whereUuid('subscription')
            ->name('api.v1.platform.billing.subscription-changes.store');
        Route::post('subscription-change-requests/{change}/approval', [PlatformBillingController::class, 'approveSubscriptionChange'])
            ->whereUuid('change')
            ->name('api.v1.platform.billing.subscription-changes.approve');
        Route::post('subscriptions/{subscription}/invoices', [PlatformBillingController::class, 'issueInvoice'])
            ->whereUuid('subscription')
            ->name('api.v1.platform.billing.invoices.store');
        Route::post('gateway-events', [PlatformBillingController::class, 'gatewayEvent'])
            ->name('api.v1.platform.billing.gateway-events.store');
        Route::post('reconciliations', [PlatformBillingController::class, 'reconcile'])
            ->name('api.v1.platform.billing.reconciliations.store');
    });

Route::prefix('v1/platform/onboarding')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('tenants/{tenant}/steps', [TenantOnboardingController::class, 'step'])
            ->whereUuid('tenant')
            ->name('api.v1.platform.onboarding.steps.store');
        Route::post('tenants/{tenant}/import-plans', [TenantOnboardingController::class, 'importPlan'])
            ->whereUuid('tenant')
            ->name('api.v1.platform.onboarding.import-plans.store');
        Route::post('import-plans/{importPlan}/review', [TenantOnboardingController::class, 'reviewImport'])
            ->whereUuid('importPlan')
            ->name('api.v1.platform.onboarding.import-plans.review');
        Route::post('tenants/{tenant}/activation-requests', [TenantOnboardingController::class, 'requestActivation'])
            ->whereUuid('tenant')
            ->name('api.v1.platform.onboarding.activation-requests.store');
        Route::post('activation-requests/{activationRequest}/approval', [TenantOnboardingController::class, 'approveActivation'])
            ->whereUuid('activationRequest')
            ->name('api.v1.platform.onboarding.activation-requests.approve');
        Route::post('reconciliations', [TenantOnboardingController::class, 'reconcile'])
            ->name('api.v1.platform.onboarding.reconciliations.store');
    });

Route::prefix('v1/platform/imports')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('templates', [ImportCenterController::class, 'stageTemplate'])
            ->name('api.v1.platform.imports.templates.store');
        Route::post('templates/{template}/approval', [ImportCenterController::class, 'approveTemplate'])
            ->whereUuid('template')
            ->name('api.v1.platform.imports.templates.approve');
        Route::post('batches', [ImportCenterController::class, 'createBatch'])
            ->name('api.v1.platform.imports.batches.store');
        Route::post('batches/{batch}/validations', [ImportCenterController::class, 'validateBatch'])
            ->whereUuid('batch')
            ->name('api.v1.platform.imports.validations.store');
        Route::post('batches/{batch}/approval', [ImportCenterController::class, 'approveBatch'])
            ->whereUuid('batch')
            ->name('api.v1.platform.imports.batches.approve');
        Route::post('batches/{batch}/chunks', [ImportCenterController::class, 'recordChunk'])
            ->whereUuid('batch')
            ->name('api.v1.platform.imports.chunks.store');
        Route::post('batches/{batch}/rollback', [ImportCenterController::class, 'rollback'])
            ->whereUuid('batch')
            ->name('api.v1.platform.imports.rollback.store');
        Route::post('batches/{batch}/reconciliations', [ImportCenterController::class, 'reconcile'])
            ->whereUuid('batch')
            ->name('api.v1.platform.imports.reconciliations.store');
    });

Route::prefix('v1/platform/documents')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('templates', [DocumentCenterController::class, 'stageTemplate'])
            ->name('api.v1.platform.documents.templates.store');
        Route::post('templates/{template}/approval', [DocumentCenterController::class, 'approveTemplate'])
            ->whereUuid('template')
            ->name('api.v1.platform.documents.templates.approve');
        Route::post('snapshots', [DocumentCenterController::class, 'snapshot'])
            ->name('api.v1.platform.documents.snapshots.store');
        Route::post('renders', [DocumentCenterController::class, 'queueRender'])
            ->name('api.v1.platform.documents.renders.store');
        Route::post('renders/{render}/artifacts', [DocumentCenterController::class, 'artifact'])
            ->whereUuid('render')
            ->name('api.v1.platform.documents.artifacts.store');
        Route::post('artifacts/{artifact}/release', [DocumentCenterController::class, 'approveRelease'])
            ->whereUuid('artifact')
            ->name('api.v1.platform.documents.artifacts.release');
        Route::post('artifacts/{artifact}/deliveries', [DocumentCenterController::class, 'delivery'])
            ->whereUuid('artifact')
            ->name('api.v1.platform.documents.deliveries.store');
        Route::post('artifacts/{artifact}/revocations', [DocumentCenterController::class, 'revoke'])
            ->whereUuid('artifact')
            ->name('api.v1.platform.documents.revocations.store');
        Route::post('reconciliations', [DocumentCenterController::class, 'reconcile'])
            ->name('api.v1.platform.documents.reconciliations.store');
    });

Route::prefix('v1/platform/academic-year-rollovers')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('plans', [AcademicYearRolloverController::class, 'plan'])
            ->name('api.v1.platform.academic-year-rollovers.plans.store');
        Route::post('plans/{plan}/readiness', [AcademicYearRolloverController::class, 'readiness'])
            ->whereUuid('plan')
            ->name('api.v1.platform.academic-year-rollovers.readiness.store');
        Route::post('plans/{plan}/decisions', [AcademicYearRolloverController::class, 'decision'])
            ->whereUuid('plan')
            ->name('api.v1.platform.academic-year-rollovers.decisions.store');
        Route::post('plans/{plan}/approval', [AcademicYearRolloverController::class, 'approve'])
            ->whereUuid('plan')
            ->name('api.v1.platform.academic-year-rollovers.approve');
        Route::post('plans/{plan}/chunks', [AcademicYearRolloverController::class, 'chunk'])
            ->whereUuid('plan')
            ->name('api.v1.platform.academic-year-rollovers.chunks.store');
        Route::post('plans/{plan}/reconciliations', [AcademicYearRolloverController::class, 'reconcile'])
            ->whereUuid('plan')
            ->name('api.v1.platform.academic-year-rollovers.reconciliations.store');
        Route::post('plans/{plan}/completion', [AcademicYearRolloverController::class, 'complete'])
            ->whereUuid('plan')
            ->name('api.v1.platform.academic-year-rollovers.complete');
        Route::post('plans/{plan}/rollback', [AcademicYearRolloverController::class, 'rollback'])
            ->whereUuid('plan')
            ->name('api.v1.platform.academic-year-rollovers.rollback');
    });

Route::prefix('v1/platform/workflows')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('inbox', [WorkflowCenterController::class, 'inbox'])
            ->name('api.v1.platform.workflows.inbox');
        Route::post('definitions', [WorkflowCenterController::class, 'stageDefinition'])
            ->name('api.v1.platform.workflows.definitions.store');
        Route::post('definitions/{definition}/approval', [WorkflowCenterController::class, 'approveDefinition'])
            ->whereUuid('definition')
            ->name('api.v1.platform.workflows.definitions.approve');
        Route::post('tasks', [WorkflowCenterController::class, 'openTask'])
            ->name('api.v1.platform.workflows.tasks.store');
        Route::post('tasks/{task}/delegations', [WorkflowCenterController::class, 'delegateTask'])
            ->whereUuid('task')
            ->name('api.v1.platform.workflows.tasks.delegate');
        Route::post('tasks/{task}/decisions', [WorkflowCenterController::class, 'decideTask'])
            ->whereUuid('task')
            ->name('api.v1.platform.workflows.tasks.decide');
        Route::post('tasks/{task}/escalations', [WorkflowCenterController::class, 'escalateTask'])
            ->whereUuid('task')
            ->name('api.v1.platform.workflows.tasks.escalate');
        Route::post('tasks/{task}/completion', [WorkflowCenterController::class, 'completeTask'])
            ->whereUuid('task')
            ->name('api.v1.platform.workflows.tasks.complete');
        Route::post('reconciliations', [WorkflowCenterController::class, 'reconcile'])
            ->name('api.v1.platform.workflows.reconciliations.store');
    });

Route::prefix('v1/platform/integrations')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('catalog', [IntegrationCenterController::class, 'catalog'])
            ->name('api.v1.platform.integrations.catalog');
        Route::post('profiles', [IntegrationCenterController::class, 'stageProfile'])
            ->name('api.v1.platform.integrations.profiles.store');
        Route::post('profiles/{profile}/approval', [IntegrationCenterController::class, 'approveProfile'])
            ->whereUuid('profile')
            ->name('api.v1.platform.integrations.profiles.approve');
        Route::post('profiles/{profile}/secret-rotations', [IntegrationCenterController::class, 'rotateSecret'])
            ->whereUuid('profile')
            ->name('api.v1.platform.integrations.secrets.rotate');
        Route::post('service-accounts', [IntegrationCenterController::class, 'issueServiceAccount'])
            ->name('api.v1.platform.integrations.service-accounts.store');
        Route::post('webhook-events', [IntegrationCenterController::class, 'webhook'])
            ->name('api.v1.platform.integrations.webhook-events.store');
        Route::post('webhook-events/{event}/release', [IntegrationCenterController::class, 'releaseWebhook'])
            ->whereUuid('event')
            ->name('api.v1.platform.integrations.webhook-events.release');
        Route::post('delivery-attempts', [IntegrationCenterController::class, 'delivery'])
            ->name('api.v1.platform.integrations.delivery-attempts.store');
        Route::post('health-checks', [IntegrationCenterController::class, 'health'])
            ->name('api.v1.platform.integrations.health-checks.store');
        Route::post('reconciliations', [IntegrationCenterController::class, 'reconcile'])
            ->name('api.v1.platform.integrations.reconciliations.store');
    });

Route::prefix('v1/platform/configuration')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('catalog', [ConfigurationCenterController::class, 'catalog'])
            ->name('api.v1.platform.configuration.catalog');
        Route::post('sets', [ConfigurationCenterController::class, 'createSet'])
            ->name('api.v1.platform.configuration.sets.store');
        Route::post('sets/{set}/versions', [ConfigurationCenterController::class, 'stageVersion'])
            ->whereUuid('set')
            ->name('api.v1.platform.configuration.versions.store');
        Route::post('versions/{version}/impact-previews', [ConfigurationCenterController::class, 'previewImpact'])
            ->whereUuid('version')
            ->name('api.v1.platform.configuration.impact-previews.store');
        Route::post('versions/{version}/approval', [ConfigurationCenterController::class, 'approveVersion'])
            ->whereUuid('version')
            ->name('api.v1.platform.configuration.versions.approve');
        Route::post('versions/{version}/publication', [ConfigurationCenterController::class, 'publishVersion'])
            ->whereUuid('version')
            ->name('api.v1.platform.configuration.versions.publish');
        Route::post('reference-catalogs/{catalog}/values', [ConfigurationCenterController::class, 'referenceValue'])
            ->whereUuid('catalog')
            ->name('api.v1.platform.configuration.reference-values.store');
        Route::post('number-sequences/{sequence}/allocations', [ConfigurationCenterController::class, 'allocateNumber'])
            ->whereUuid('sequence')
            ->name('api.v1.platform.configuration.number-allocations.store');
        Route::post('drift-receipts', [ConfigurationCenterController::class, 'drift'])
            ->name('api.v1.platform.configuration.drift-receipts.store');
        Route::post('reconciliations', [ConfigurationCenterController::class, 'reconcile'])
            ->name('api.v1.platform.configuration.reconciliations.store');
    });

Route::prefix('v1/platform/data-quality')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('catalog', [DataQualityCenterController::class, 'catalog'])
            ->name('api.v1.platform.data-quality.catalog');
        Route::post('contracts', [DataQualityCenterController::class, 'createContract'])
            ->name('api.v1.platform.data-quality.contracts.store');
        Route::post('contracts/{contract}/approval', [DataQualityCenterController::class, 'approveContract'])
            ->whereUuid('contract')
            ->name('api.v1.platform.data-quality.contracts.approve');
        Route::post('contracts/{contract}/rules', [DataQualityCenterController::class, 'createRule'])
            ->whereUuid('contract')
            ->name('api.v1.platform.data-quality.rules.store');
        Route::post('runs', [DataQualityCenterController::class, 'startRun'])
            ->name('api.v1.platform.data-quality.runs.store');
        Route::post('runs/{run}/results', [DataQualityCenterController::class, 'recordResult'])
            ->whereUuid('run')
            ->name('api.v1.platform.data-quality.results.store');
        Route::post('exceptions/{exception}/triage', [DataQualityCenterController::class, 'triageException'])
            ->whereUuid('exception')
            ->name('api.v1.platform.data-quality.exceptions.triage');
        Route::post('duplicate-clusters/{cluster}/decision', [DataQualityCenterController::class, 'decideDuplicate'])
            ->whereUuid('cluster')
            ->name('api.v1.platform.data-quality.duplicates.decide');
        Route::post('remediation-plans', [DataQualityCenterController::class, 'createRemediation'])
            ->name('api.v1.platform.data-quality.remediations.store');
        Route::post('remediation-plans/{plan}/approval', [DataQualityCenterController::class, 'approveRemediation'])
            ->whereUuid('plan')
            ->name('api.v1.platform.data-quality.remediations.approve');
        Route::post('remediation-plans/{plan}/actions', [DataQualityCenterController::class, 'recordRemediationAction'])
            ->whereUuid('plan')
            ->name('api.v1.platform.data-quality.remediation-actions.store');
        Route::post('reconciliations', [DataQualityCenterController::class, 'reconcile'])
            ->name('api.v1.platform.data-quality.reconciliations.store');
    });

Route::prefix('v1/wellbeing')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('overview', [StudentCareQueryController::class, 'overview'])
            ->name('api.v1.student-care.overview');
        Route::get('support', [StudentCareQueryController::class, 'wellbeingSupport'])
            ->name('api.v1.wellbeing.support');
        Route::get('restricted-casework', [StudentCareQueryController::class, 'wellbeingRestricted'])
            ->name('api.v1.wellbeing.restricted-casework');
        Route::get('catalog', [WellbeingCenterController::class, 'catalog'])
            ->name('api.v1.wellbeing.catalog');
        Route::post('policies', [WellbeingCenterController::class, 'stagePolicy'])
            ->name('api.v1.wellbeing.policies.store');
        Route::post('policies/{policy}/approval', [WellbeingCenterController::class, 'approvePolicy'])
            ->whereUuid('policy')
            ->name('api.v1.wellbeing.policies.approve');
        Route::post('medical-profiles', [WellbeingCenterController::class, 'medicalProfile'])
            ->name('api.v1.wellbeing.medical-profiles.store');
        Route::post('consent-receipts', [WellbeingCenterController::class, 'consent'])
            ->name('api.v1.wellbeing.consent-receipts.store');
        Route::post('clinic-encounters', [WellbeingCenterController::class, 'clinicEncounter'])
            ->name('api.v1.wellbeing.clinic-encounters.store');
        Route::post('safeguarding-cases', [WellbeingCenterController::class, 'openSafeguardingCase'])
            ->name('api.v1.wellbeing.safeguarding-cases.store');
        Route::post('safeguarding-cases/{case}/transitions', [WellbeingCenterController::class, 'transitionSafeguardingCase'])
            ->whereUuid('case')
            ->name('api.v1.wellbeing.safeguarding-cases.transitions.store');
        Route::post('behaviour-incidents', [WellbeingCenterController::class, 'behaviourIncident'])
            ->name('api.v1.wellbeing.behaviour-incidents.store');
        Route::post('intervention-plans', [WellbeingCenterController::class, 'interventionPlan'])
            ->name('api.v1.wellbeing.intervention-plans.store');
        Route::post('intervention-plans/{plan}/approval', [WellbeingCenterController::class, 'approveInterventionPlan'])
            ->whereUuid('plan')
            ->name('api.v1.wellbeing.intervention-plans.approve');
        Route::post('intervention-plans/{plan}/reviews', [WellbeingCenterController::class, 'reviewInterventionPlan'])
            ->whereUuid('plan')
            ->name('api.v1.wellbeing.intervention-plans.reviews.store');
        Route::post('disclosure-receipts', [WellbeingCenterController::class, 'disclosure'])
            ->name('api.v1.wellbeing.disclosure-receipts.store');
        Route::post('reconciliations', [WellbeingCenterController::class, 'reconciliation'])
            ->name('api.v1.wellbeing.reconciliations.store');
    });

Route::prefix('v1/family-engagement')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('services', [StudentCareQueryController::class, 'familyServices'])
            ->name('api.v1.family-engagement.services');
        Route::get('consents', [StudentCareQueryController::class, 'familyConsents'])
            ->name('api.v1.family-engagement.consents');
        Route::get('catalog', [FamilyEngagementCenterController::class, 'catalog'])
            ->name('api.v1.family-engagement.catalog');
        Route::post('policies', [FamilyEngagementCenterController::class, 'stagePolicy'])
            ->name('api.v1.family-engagement.policies.store');
        Route::post('policies/{policy}/approval', [FamilyEngagementCenterController::class, 'approvePolicy'])
            ->whereUuid('policy')->name('api.v1.family-engagement.policies.approve');
        Route::post('guardian-authorities', [FamilyEngagementCenterController::class, 'guardianAuthority'])
            ->name('api.v1.family-engagement.guardian-authorities.store');
        Route::post('requests', [FamilyEngagementCenterController::class, 'submitRequest'])
            ->name('api.v1.family-engagement.requests.store');
        Route::post('requests/{familyRequest}/transitions', [FamilyEngagementCenterController::class, 'transitionRequest'])
            ->whereUuid('familyRequest')->name('api.v1.family-engagement.requests.transitions.store');
        Route::post('appointments', [FamilyEngagementCenterController::class, 'appointment'])
            ->name('api.v1.family-engagement.appointments.store');
        Route::post('appointments/{appointment}/confirmation', [FamilyEngagementCenterController::class, 'confirmAppointment'])
            ->whereUuid('appointment')->name('api.v1.family-engagement.appointments.confirm');
        Route::post('consent-campaigns', [FamilyEngagementCenterController::class, 'consentCampaign'])
            ->name('api.v1.family-engagement.consent-campaigns.store');
        Route::post('consent-campaigns/{campaign}/receipts', [FamilyEngagementCenterController::class, 'consentDecision'])
            ->whereUuid('campaign')->name('api.v1.family-engagement.consent-receipts.store');
        Route::post('complaints', [FamilyEngagementCenterController::class, 'complaint'])
            ->name('api.v1.family-engagement.complaints.store');
        Route::post('complaints/{complaint}/appeals', [FamilyEngagementCenterController::class, 'appeal'])
            ->whereUuid('complaint')->name('api.v1.family-engagement.appeals.store');
        Route::post('resolutions', [FamilyEngagementCenterController::class, 'resolution'])
            ->name('api.v1.family-engagement.resolutions.store');
        Route::post('reconciliations', [FamilyEngagementCenterController::class, 'reconciliation'])
            ->name('api.v1.family-engagement.reconciliations.store');
    });

Route::prefix('v1/campus-safety')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('readiness', [StudentCareQueryController::class, 'safetyReadiness'])
            ->name('api.v1.campus-safety.readiness');
        Route::get('command-view', [StudentCareQueryController::class, 'safetyCommand'])
            ->name('api.v1.campus-safety.command-view');
        Route::get('catalog', [CampusSafetyCenterController::class, 'catalog'])
            ->name('api.v1.campus-safety.catalog');
        Route::post('policies', [CampusSafetyCenterController::class, 'stagePolicy'])
            ->name('api.v1.campus-safety.policies.store');
        Route::post('policies/{policy}/approval', [CampusSafetyCenterController::class, 'approvePolicy'])
            ->whereUuid('policy')->name('api.v1.campus-safety.policies.approve');
        Route::post('risk-plans', [CampusSafetyCenterController::class, 'riskPlan'])
            ->name('api.v1.campus-safety.risk-plans.store');
        Route::post('drills', [CampusSafetyCenterController::class, 'drill'])
            ->name('api.v1.campus-safety.drills.store');
        Route::post('drills/{drill}/completion', [CampusSafetyCenterController::class, 'completeDrill'])
            ->whereUuid('drill')->name('api.v1.campus-safety.drills.complete');
        Route::post('incidents', [CampusSafetyCenterController::class, 'incident'])
            ->name('api.v1.campus-safety.incidents.store');
        Route::post('incidents/{incident}/transitions', [CampusSafetyCenterController::class, 'transitionIncident'])
            ->whereUuid('incident')->name('api.v1.campus-safety.incidents.transitions.store');
        Route::post('incidents/{incident}/accountability-snapshots', [CampusSafetyCenterController::class, 'accountability'])
            ->whereUuid('incident')->name('api.v1.campus-safety.accountability.store');
        Route::post('incidents/{incident}/missing-persons', [CampusSafetyCenterController::class, 'missingPerson'])
            ->whereUuid('incident')->name('api.v1.campus-safety.missing-persons.store');
        Route::post('incidents/{incident}/reunification-sessions', [CampusSafetyCenterController::class, 'reunification'])
            ->whereUuid('incident')->name('api.v1.campus-safety.reunification-sessions.store');
        Route::post('reunification-sessions/{session}/receipts', [CampusSafetyCenterController::class, 'release'])
            ->whereUuid('session')->name('api.v1.campus-safety.reunification-receipts.store');
        Route::post('incidents/{incident}/public-updates', [CampusSafetyCenterController::class, 'publicUpdate'])
            ->whereUuid('incident')->name('api.v1.campus-safety.public-updates.store');
        Route::post('incidents/{incident}/after-action', [CampusSafetyCenterController::class, 'afterAction'])
            ->whereUuid('incident')->name('api.v1.campus-safety.after-action.store');
        Route::post('reconciliations', [CampusSafetyCenterController::class, 'reconciliation'])
            ->name('api.v1.campus-safety.reconciliations.store');
    });

Route::prefix('v1/career-alumni')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('catalog', [CareerAlumniCenterController::class, 'catalog'])
            ->name('api.v1.career-alumni.catalog');
        Route::post('policies', [CareerAlumniCenterController::class, 'stagePolicy'])
            ->name('api.v1.career-alumni.policies.store');
        Route::post('policies/{policy}/approval', [CareerAlumniCenterController::class, 'approvePolicy'])
            ->whereUuid('policy')->name('api.v1.career-alumni.policies.approve');
        Route::post('portfolios', [CareerAlumniCenterController::class, 'portfolio'])
            ->name('api.v1.career-alumni.portfolios.store');
        Route::post('portfolios/{portfolio}/evidence', [CareerAlumniCenterController::class, 'evidence'])
            ->whereUuid('portfolio')->name('api.v1.career-alumni.portfolio-evidence.store');
        Route::post('portfolios/{portfolio}/publication', [CareerAlumniCenterController::class, 'publication'])
            ->whereUuid('portfolio')->name('api.v1.career-alumni.portfolio-publications.store');
        Route::post('opportunities', [CareerAlumniCenterController::class, 'opportunity'])
            ->name('api.v1.career-alumni.opportunities.store');
        Route::post('opportunities/{opportunity}/approval', [CareerAlumniCenterController::class, 'approveOpportunity'])
            ->whereUuid('opportunity')->name('api.v1.career-alumni.opportunities.approve');
        Route::post('opportunities/{opportunity}/applications', [CareerAlumniCenterController::class, 'application'])
            ->whereUuid('opportunity')->name('api.v1.career-alumni.applications.store');
        Route::post('applications/{application}/transitions', [CareerAlumniCenterController::class, 'transitionApplication'])
            ->whereUuid('application')->name('api.v1.career-alumni.application-transitions.store');
        Route::post('placements', [CareerAlumniCenterController::class, 'placement'])
            ->name('api.v1.career-alumni.placements.store');
        Route::post('alumni/transitions', [CareerAlumniCenterController::class, 'alumniTransition'])
            ->name('api.v1.career-alumni.alumni-transitions.store');
        Route::post('mentorships', [CareerAlumniCenterController::class, 'mentorship'])
            ->name('api.v1.career-alumni.mentorships.store');
        Route::post('engagements', [CareerAlumniCenterController::class, 'engagement'])
            ->name('api.v1.career-alumni.engagements.store');
        Route::post('reconciliations', [CareerAlumniCenterController::class, 'reconciliation'])
            ->name('api.v1.career-alumni.reconciliations.store');
    });

Route::prefix('v1/curriculum-quality')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('catalog', [CurriculumQualityCenterController::class, 'catalog'])
            ->name('api.v1.curriculum-quality.catalog');
        Route::post('policies', [CurriculumQualityCenterController::class, 'stagePolicy'])
            ->name('api.v1.curriculum-quality.policies.store');
        Route::post('policies/{policy}/approval', [CurriculumQualityCenterController::class, 'approvePolicy'])
            ->whereUuid('policy')->name('api.v1.curriculum-quality.policies.approve');
        Route::post('frameworks', [CurriculumQualityCenterController::class, 'framework'])
            ->name('api.v1.curriculum-quality.frameworks.store');
        Route::post('frameworks/{framework}/outcomes', [CurriculumQualityCenterController::class, 'outcome'])
            ->whereUuid('framework')->name('api.v1.curriculum-quality.outcomes.store');
        Route::post('maps', [CurriculumQualityCenterController::class, 'map'])
            ->name('api.v1.curriculum-quality.maps.store');
        Route::post('maps/{map}/approval', [CurriculumQualityCenterController::class, 'approveMap'])
            ->whereUuid('map')->name('api.v1.curriculum-quality.maps.approve');
        Route::post('maps/{map}/units', [CurriculumQualityCenterController::class, 'unit'])
            ->whereUuid('map')->name('api.v1.curriculum-quality.units.store');
        Route::post('units/{unit}/lesson-plans', [CurriculumQualityCenterController::class, 'lesson'])
            ->whereUuid('unit')->name('api.v1.curriculum-quality.lesson-plans.store');
        Route::post('lesson-plans/{lesson}/approval', [CurriculumQualityCenterController::class, 'approveLesson'])
            ->whereUuid('lesson')->name('api.v1.curriculum-quality.lesson-plans.approve');
        Route::post('lesson-plans/{lesson}/teaching-evidence', [CurriculumQualityCenterController::class, 'evidence'])
            ->whereUuid('lesson')->name('api.v1.curriculum-quality.teaching-evidence.store');
        Route::post('lesson-plans/{lesson}/homework-links', [CurriculumQualityCenterController::class, 'homework'])
            ->whereUuid('lesson')->name('api.v1.curriculum-quality.homework-links.store');
        Route::post('lesson-plans/{lesson}/observations', [CurriculumQualityCenterController::class, 'observation'])
            ->whereUuid('lesson')->name('api.v1.curriculum-quality.observations.store');
        Route::post('maps/{map}/recovery-plans', [CurriculumQualityCenterController::class, 'recovery'])
            ->whereUuid('map')->name('api.v1.curriculum-quality.recovery-plans.store');
        Route::post('calendar-events', [CurriculumQualityCenterController::class, 'calendar'])
            ->name('api.v1.curriculum-quality.calendar-events.store');
        Route::post('reconciliations', [CurriculumQualityCenterController::class, 'reconciliation'])
            ->name('api.v1.curriculum-quality.reconciliations.store');
    });

Route::prefix('v1/platform/addons')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('catalog', [AddonCompatibilityCenterController::class, 'catalog'])
            ->name('api.v1.platform.addons.catalog');
        Route::post('sources', [AddonCompatibilityCenterController::class, 'source'])
            ->name('api.v1.platform.addons.sources.store');
        Route::post('sources/{source}/versions', [AddonCompatibilityCenterController::class, 'version'])
            ->whereUuid('source')->name('api.v1.platform.addons.versions.store');
        Route::post('versions/{version}/compatibility-profiles', [AddonCompatibilityCenterController::class, 'compatibility'])
            ->whereUuid('version')->name('api.v1.platform.addons.compatibility.store');
        Route::post('versions/{version}/capability-mappings', [AddonCompatibilityCenterController::class, 'mapping'])
            ->whereUuid('version')->name('api.v1.platform.addons.mappings.store');
        Route::post('versions/{version}/conflict-findings', [AddonCompatibilityCenterController::class, 'finding'])
            ->whereUuid('version')->name('api.v1.platform.addons.findings.store');
        Route::post('compatibility-profiles/{profile}/activation-requests', [AddonCompatibilityCenterController::class, 'activation'])
            ->whereUuid('profile')->name('api.v1.platform.addons.activations.store');
        Route::post('activation-requests/{activation}/approval', [AddonCompatibilityCenterController::class, 'approval'])
            ->whereUuid('activation')->name('api.v1.platform.addons.activations.approve');
        Route::post('activation-requests/{activation}/upgrade-rehearsals', [AddonCompatibilityCenterController::class, 'rehearsal'])
            ->whereUuid('activation')->name('api.v1.platform.addons.rehearsals.store');
        Route::post('activation-requests/{activation}/installations', [AddonCompatibilityCenterController::class, 'installation'])
            ->whereUuid('activation')->name('api.v1.platform.addons.installations.store');
        Route::post('installations/{installation}/runtime-evidence', [AddonCompatibilityCenterController::class, 'runtimeEvidence'])
            ->whereUuid('installation')->name('api.v1.platform.addons.runtime-evidence.store');
        Route::post('installations/{installation}/rollback', [AddonCompatibilityCenterController::class, 'rollback'])
            ->whereUuid('installation')->name('api.v1.platform.addons.rollback.store');
        Route::post('reconciliations', [AddonCompatibilityCenterController::class, 'reconciliation'])
            ->name('api.v1.platform.addons.reconciliations.store');
    });

Route::prefix('v1/platform/entitlements')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('tenants/{tenant}/overrides', [PlatformEntitlementController::class, 'requestOverride'])
            ->whereUuid('tenant')
            ->name('api.v1.platform.entitlements.overrides.store');
        Route::post('overrides/{override}/approval', [PlatformEntitlementController::class, 'approveOverride'])
            ->whereUuid('override')
            ->name('api.v1.platform.entitlements.overrides.approve');
        Route::post('usage-events', [PlatformEntitlementController::class, 'usage'])
            ->name('api.v1.platform.entitlements.usage-events.store');
        Route::post('controls', [PlatformEntitlementController::class, 'requestControl'])
            ->name('api.v1.platform.entitlements.controls.store');
        Route::post('controls/{control}/approval', [PlatformEntitlementController::class, 'approveControl'])
            ->whereUuid('control')
            ->name('api.v1.platform.entitlements.controls.approve');
        Route::post('reconciliations', [PlatformEntitlementController::class, 'reconcile'])
            ->name('api.v1.platform.entitlements.reconciliations.store');
    });

Route::prefix('v1/platform/operations')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('service-health', [PlatformOperationsController::class, 'serviceHealth'])
            ->name('api.v1.platform.operations.service-health.store');
        Route::post('queue-health', [PlatformOperationsController::class, 'queueHealth'])
            ->name('api.v1.platform.operations.queue-health.store');
        Route::post('incidents', [PlatformOperationsController::class, 'openIncident'])
            ->name('api.v1.platform.operations.incidents.store');
        Route::post('incidents/{incident}/transitions', [PlatformOperationsController::class, 'transitionIncident'])
            ->whereUuid('incident')
            ->name('api.v1.platform.operations.incidents.transitions.store');
        Route::post('runbook-requests', [PlatformOperationsController::class, 'requestRunbook'])
            ->name('api.v1.platform.operations.runbooks.store');
        Route::post('runbook-requests/{runbookRequest}/approval', [PlatformOperationsController::class, 'approveRunbook'])
            ->whereUuid('runbookRequest')
            ->name('api.v1.platform.operations.runbooks.approve');
        Route::post('restore-verifications', [PlatformOperationsController::class, 'restoreVerification'])
            ->name('api.v1.platform.operations.restore-verifications.store');
        Route::post('reconciliations', [PlatformOperationsController::class, 'reconcile'])
            ->name('api.v1.platform.operations.reconciliations.store');
    });

Route::prefix('v1/platform/data-lifecycle')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('retention-policies', [DataLifecycleController::class, 'stageRetention'])
            ->name('api.v1.platform.data-lifecycle.retention-policies.store');
        Route::post('retention-policies/{policy}/approval', [DataLifecycleController::class, 'approveRetention'])
            ->whereUuid('policy')
            ->name('api.v1.platform.data-lifecycle.retention-policies.approve');
        Route::post('legal-holds', [DataLifecycleController::class, 'placeLegalHold'])
            ->name('api.v1.platform.data-lifecycle.legal-holds.store');
        Route::post('legal-holds/{hold}/release', [DataLifecycleController::class, 'releaseLegalHold'])
            ->whereUuid('hold')
            ->name('api.v1.platform.data-lifecycle.legal-holds.release');
        Route::post('subject-requests', [DataLifecycleController::class, 'subjectRequest'])
            ->name('api.v1.platform.data-lifecycle.subject-requests.store');
        Route::post('exports', [DataLifecycleController::class, 'requestExport'])
            ->name('api.v1.platform.data-lifecycle.exports.store');
        Route::post('exports/{export}/approval', [DataLifecycleController::class, 'approveExport'])
            ->whereUuid('export')
            ->name('api.v1.platform.data-lifecycle.exports.approve');
        Route::post('offboarding-requests', [DataLifecycleController::class, 'requestOffboarding'])
            ->name('api.v1.platform.data-lifecycle.offboarding-requests.store');
        Route::post('offboarding-requests/{offboardingRequest}/approval', [DataLifecycleController::class, 'approveOffboarding'])
            ->whereUuid('offboardingRequest')
            ->name('api.v1.platform.data-lifecycle.offboarding-requests.approve');
        Route::post('destruction-receipts', [DataLifecycleController::class, 'destructionReceipt'])
            ->name('api.v1.platform.data-lifecycle.destruction-receipts.store');
        Route::post('reconciliations', [DataLifecycleController::class, 'reconcile'])
            ->name('api.v1.platform.data-lifecycle.reconciliations.store');
    });

Route::prefix('v1/platform/security')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('policy-versions', [PlatformSecurityController::class, 'stagePolicy'])
            ->name('api.v1.platform.security.policy-versions.store');
        Route::post('policy-versions/{policyVersion}/approval', [PlatformSecurityController::class, 'approvePolicy'])
            ->whereUuid('policyVersion')
            ->name('api.v1.platform.security.policy-versions.approve');
        Route::post('privacy-rights-requests', [PlatformSecurityController::class, 'registerRightsRequest'])
            ->name('api.v1.platform.security.privacy-rights-requests.store');
        Route::post('privacy-rights-requests/{rightsRequest}/decision', [PlatformSecurityController::class, 'decideRightsRequest'])
            ->whereUuid('rightsRequest')
            ->name('api.v1.platform.security.privacy-rights-requests.decide');
        Route::post('key-rotations', [PlatformSecurityController::class, 'requestKeyRotation'])
            ->name('api.v1.platform.security.key-rotations.store');
        Route::post('key-rotations/{keyRotation}/approval', [PlatformSecurityController::class, 'approveKeyRotation'])
            ->whereUuid('keyRotation')
            ->name('api.v1.platform.security.key-rotations.approve');
        Route::post('vendor-assessments', [PlatformSecurityController::class, 'recordVendorAssessment'])
            ->name('api.v1.platform.security.vendor-assessments.store');
        Route::post('findings', [PlatformSecurityController::class, 'openFinding'])
            ->name('api.v1.platform.security.findings.store');
        Route::post('findings/{finding}/transitions', [PlatformSecurityController::class, 'transitionFinding'])
            ->whereUuid('finding')
            ->name('api.v1.platform.security.findings.transitions.store');
        Route::post('attestations', [PlatformSecurityController::class, 'recordAttestation'])
            ->name('api.v1.platform.security.attestations.store');
        Route::post('reconciliations', [PlatformSecurityController::class, 'reconcile'])
            ->name('api.v1.platform.security.reconciliations.store');
    });

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.invitation'])
    ->group(function (): void {
        Route::post('identity/invitations/{invitation}/accept', [IdentityAccessController::class, 'accept'])
            ->whereUuid('invitation')
            ->name('api.v1.identity.invitations.accept');
    });

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.membership'])
    ->group(function (): void {
        Route::post('identity/mfa/enrollments', [IdentityAccessController::class, 'beginMfa'])
            ->name('api.v1.identity.mfa.enrollments.store');
        Route::post('identity/mfa/enrollments/{enrollment}/verify', [IdentityAccessController::class, 'verifyMfa'])
            ->whereUuid('enrollment')
            ->name('api.v1.identity.mfa.enrollments.verify');
        Route::post('identity/mfa/enrollments/{enrollment}/recover', [IdentityAccessController::class, 'recoverMfa'])
            ->whereUuid('enrollment')
            ->name('api.v1.identity.mfa.enrollments.recover');
    });

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('identity/support-sessions/{session}/approval', [IdentityAccessController::class, 'approveSupport'])
            ->whereUuid('session')
            ->name('api.v1.identity.support-sessions.approve');
        Route::post('identity/support-sessions/{session}/revocation', [IdentityAccessController::class, 'revokeSupport'])
            ->whereUuid('session')
            ->name('api.v1.identity.support-sessions.revoke');
    });

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::post('identity/invitations', [IdentityAccessController::class, 'invite'])
            ->name('api.v1.identity.invitations.store');
        Route::get('identity/roles/operations-profiles/review', [IdentityAccessController::class, 'reviewOperationsRoles'])
            ->name('api.v1.identity.roles.operations-profiles.review');
        Route::post('identity/roles/operations-profiles', [IdentityAccessController::class, 'provisionOperationsRoles'])
            ->name('api.v1.identity.roles.operations-profiles');
        Route::put('identity/roles', [IdentityAccessController::class, 'role'])
            ->name('api.v1.identity.roles.upsert');
        Route::post('identity/memberships/{membership}/role-assignments', [IdentityAccessController::class, 'assignRole'])
            ->whereUuid('membership')
            ->name('api.v1.identity.memberships.role-assignments.store');
        Route::post('identity/domains', [IdentityAccessController::class, 'domain'])
            ->name('api.v1.identity.domains.store');
        Route::post('identity/domains/{domain}/verification', [IdentityAccessController::class, 'verifyDomain'])
            ->whereUuid('domain')
            ->name('api.v1.identity.domains.verify');
        Route::post('identity/support-sessions', [IdentityAccessController::class, 'requestSupport'])
            ->name('api.v1.identity.support-sessions.store');
        Route::post('academics/sessions', [AcademicSessionController::class, 'store'])
            ->name('api.v1.academics.sessions.store');
        Route::get('academics/structure', AcademicStructureController::class)
            ->name('api.v1.academics.structure.show');
        Route::get('academics/subjects', [SubjectController::class, 'index'])
            ->name('api.v1.academics.subjects.index');
        Route::post('academics/subjects', [SubjectController::class, 'store'])
            ->name('api.v1.academics.subjects.store');
        Route::get('academics/subject-offerings', [SubjectOfferingController::class, 'index'])
            ->name('api.v1.academics.subject-offerings.index');
        Route::post('academics/subject-offerings', [SubjectOfferingController::class, 'store'])
            ->name('api.v1.academics.subject-offerings.store');
        Route::patch('academics/subject-offerings/{subjectOffering}', [SubjectOfferingController::class, 'update'])
            ->whereUuid('subjectOffering')
            ->name('api.v1.academics.subject-offerings.update');
        Route::delete('academics/subject-offerings/{subjectOffering}', [SubjectOfferingController::class, 'destroy'])
            ->whereUuid('subjectOffering')
            ->name('api.v1.academics.subject-offerings.destroy');
        Route::get('sis/digital-id-cards', [StudentDigitalIdController::class, 'index'])->name('api.v1.sis.digital-id-cards.index');
        Route::get('sis/digital-id-card-templates', [StudentDigitalIdController::class, 'templates'])->name('api.v1.sis.digital-id-card-templates.index');
        Route::post('sis/digital-id-cards', [StudentDigitalIdController::class, 'store'])->name('api.v1.sis.digital-id-cards.store');
        Route::post('sis/digital-id-cards/qr-verify', [StudentDigitalIdController::class, 'verifyQr'])->name('api.v1.sis.digital-id-cards.qr-verify');
        Route::post('sis/digital-id-cards/bulk-print', [StudentDigitalIdController::class, 'bulkPrint'])->name('api.v1.sis.digital-id-cards.bulk-print');
        Route::get('sis/digital-id-cards/{card}/renders/{render}/print', [StudentDigitalIdController::class, 'printView'])->whereUuid(['card', 'render'])->name('api.v1.sis.digital-id-cards.print-view');
        Route::get('sis/digital-id-cards/{card}/renders/{render}/download', [StudentDigitalIdController::class, 'download'])->whereUuid(['card', 'render'])->name('api.v1.sis.digital-id-cards.download');
        Route::post('sis/digital-id-cards/{card}/print', [StudentDigitalIdController::class, 'print'])->whereUuid('card')->name('api.v1.sis.digital-id-cards.print');
        Route::post('sis/digital-id-cards/{card}/qr-release', [StudentDigitalIdController::class, 'releaseQr'])
            ->whereUuid('card')
            ->name('api.v1.sis.digital-id-cards.qr-release');
        Route::post('sis/students', StudentEnrollmentController::class)
            ->name('api.v1.sis.students.store');
        Route::get('sis/students', [StudentDirectoryController::class, 'index'])
            ->name('api.v1.sis.students.index');
        Route::get('sis/students/{student}', [StudentDirectoryController::class, 'show'])
            ->whereUuid('student')
            ->name('api.v1.sis.students.show');
        Route::get('sis/portal', [SisPortalController::class, 'show'])
            ->name('api.v1.sis.portal.show');
        Route::get('sis/portal/students/{student}/records', GuardianRecordsController::class)
            ->whereUuid('student')->name('api.v1.sis.portal.records');
        Route::post('sis/portal-identities', [SisPortalController::class, 'store'])
            ->name('api.v1.sis.portal-identities.store');
        Route::get('sis/households', [StudentGovernanceController::class, 'households'])
            ->name('api.v1.sis.households.index');
        Route::get('sis/household-transfers', [StudentGovernanceController::class, 'householdTransfers'])
            ->name('api.v1.sis.household-transfers.index');
        Route::post('sis/students/{student}/household-transfers', [StudentGovernanceController::class, 'requestHouseholdTransfer'])
            ->whereUuid('student')
            ->name('api.v1.sis.household-transfers.store');
        Route::post('sis/household-transfers/{transfer}/decision', [StudentGovernanceController::class, 'decideHouseholdTransfer'])
            ->whereUuid('transfer')
            ->name('api.v1.sis.household-transfers.decide');
        Route::get('sis/duplicate-cases', [StudentGovernanceController::class, 'duplicateCases'])
            ->name('api.v1.sis.duplicate-cases.index');
        Route::post('sis/duplicate-cases', [StudentGovernanceController::class, 'requestDuplicateReview'])
            ->name('api.v1.sis.duplicate-cases.store');
        Route::post('sis/duplicate-cases/{case}/decision', [StudentGovernanceController::class, 'decideDuplicateReview'])
            ->whereUuid('case')
            ->name('api.v1.sis.duplicate-cases.decide');
        Route::post('sis/students/{student}/profile-corrections', [StudentProfileCorrectionController::class, 'store'])
            ->whereUuid('student')
            ->name('api.v1.sis.students.profile-corrections.store');
        Route::post('sis/profile-corrections/{correction}/decision', [StudentProfileCorrectionController::class, 'decide'])
            ->whereUuid('correction')
            ->name('api.v1.sis.students.profile-corrections.decide');
        Route::post('sis/students/{student}/promotions', StudentPromotionController::class)
            ->whereUuid('student')
            ->name('api.v1.sis.students.promotions.store');
        Route::post('sis/students/{student}/transfers', [StudentLifecycleController::class, 'transfer'])
            ->whereUuid('student')
            ->name('api.v1.sis.students.transfers.store');
        Route::post('sis/students/{student}/withdrawals', [StudentLifecycleController::class, 'withdraw'])
            ->whereUuid('student')
            ->name('api.v1.sis.students.withdrawals.store');
        Route::post('sis/students/{student}/graduations', [StudentLifecycleController::class, 'graduate'])
            ->whereUuid('student')
            ->name('api.v1.sis.students.graduations.store');
        Route::post('sis/students/{student}/readmissions', [StudentLifecycleController::class, 'readmit'])
            ->whereUuid('student')
            ->name('api.v1.sis.students.readmissions.store');
        Route::post('sis/migration-rehearsals', SisMigrationRehearsalController::class)
            ->name('api.v1.sis.migration-rehearsals.store');
        Route::get('academic-operations/overview', [AcademicOperationsQueryController::class, 'overview'])
            ->name('api.v1.academic-operations.overview.show');
        Route::get('academic-operations/attendance', [AcademicOperationsQueryController::class, 'attendance'])
            ->name('api.v1.academic-operations.attendance.index');
        Route::get('academic-operations/timetable', [AcademicOperationsQueryController::class, 'timetable'])
            ->name('api.v1.academic-operations.timetable.index');
        Route::get('academic-operations/exam-workspace', [AcademicOperationsQueryController::class, 'exams'])
            ->name('api.v1.academic-operations.exams.index');
        Route::get('academic-operations/report-jobs', [AcademicOperationsQueryController::class, 'reports'])
            ->name('api.v1.academic-operations.report-jobs.index');
        Route::post('academic-operations/timetable-entries', TimetableEntryController::class)
            ->name('api.v1.academic-operations.timetable-entries.store');
        Route::post('academic-operations/attendance-registers', AttendanceRegisterController::class)
            ->name('api.v1.academic-operations.attendance-registers.store');
        Route::post('academic-operations/staff-attendance-registers', StaffAttendanceRegisterController::class)
            ->name('api.v1.academic-operations.staff-attendance-registers.store');
        Route::post(
            'academic-operations/attendance-entries/{entry}/corrections',
            [AttendanceCorrectionController::class, 'store'],
        )
            ->whereUuid('entry')
            ->name('api.v1.academic-operations.attendance-corrections.store');
        Route::post(
            'academic-operations/attendance-corrections/{correction}/decision',
            [AttendanceCorrectionController::class, 'decide'],
        )
            ->whereUuid('correction')
            ->name('api.v1.academic-operations.attendance-corrections.decide');
        Route::post(
            'academic-operations/timetable-entries/{entry}/substitutions',
            [TimetableSubstitutionController::class, 'store'],
        )
            ->whereUuid('entry')
            ->name('api.v1.academic-operations.timetable-substitutions.store');
        Route::post(
            'academic-operations/timetable-substitutions/{substitution}/decision',
            [TimetableSubstitutionController::class, 'decide'],
        )
            ->whereUuid('substitution')
            ->name('api.v1.academic-operations.timetable-substitutions.decide');
        Route::post('academic-operations/exams', ExamSetupController::class)
            ->name('api.v1.academic-operations.exams.store');
        Route::post(
            'academic-operations/assessment-extensions/{extension}/evidence',
            AssessmentExtensionEvidenceController::class,
        )
            ->whereUuid('extension')
            ->name('api.v1.academic-operations.assessment-extensions.evidence.store');
        Route::put(
            'academic-operations/assessments/{assessment}/marks',
            [AssessmentMarksController::class, 'store'],
        )
            ->whereUuid('assessment')
            ->name('api.v1.academic-operations.assessments.marks.store');
        Route::post(
            'academic-operations/exams/{exam}/result-lock',
            [ExamResultTransitionController::class, 'lock'],
        )
            ->whereUuid('exam')
            ->name('api.v1.academic-operations.exams.result-lock.store');
        Route::post(
            'academic-operations/exams/{exam}/result-approval',
            [ExamResultTransitionController::class, 'approve'],
        )
            ->whereUuid('exam')
            ->name('api.v1.academic-operations.exams.result-approval.store');
        Route::post(
            'academic-operations/exams/{exam}/result-publication',
            [ExamResultTransitionController::class, 'publish'],
        )
            ->whereUuid('exam')
            ->name('api.v1.academic-operations.exams.result-publication.store');
        Route::post('academic-operations/report-jobs', AcademicReportController::class)
            ->name('api.v1.academic-operations.report-jobs.store');
        Route::post(
            'academic-operations/result-publications/{publication}/acknowledgements',
            ResultAcknowledgementController::class,
        )
            ->whereUuid('publication')
            ->name('api.v1.academic-operations.result-acknowledgements.store');
        Route::post(
            'admissions/applications',
            [AdmissionApplicationController::class, 'store'],
        )->name('api.v1.admissions.applications.store');
        Route::get('admissions/overview', [AdmissionsFinanceQueryController::class, 'admissionsOverview'])
            ->name('api.v1.admissions.overview.show');
        Route::get('admissions/applications', [AdmissionsFinanceQueryController::class, 'applications'])
            ->name('api.v1.admissions.applications.index');
        Route::post(
            'admissions/applications/{application}/transitions',
            [AdmissionApplicationController::class, 'transition'],
        )
            ->whereUuid('application')
            ->name('api.v1.admissions.applications.transitions.store');
        Route::post(
            'admissions/applications/{application}/enrollment-conversions',
            [AdmissionApplicationController::class, 'convert'],
        )
            ->whereUuid('application')
            ->name('api.v1.admissions.applications.enrollment-conversions.store');
        Route::post('finance/fee-plans', FeePlanController::class)
            ->name('api.v1.finance.fee-plans.store');
        Route::get('finance/gateway-profiles', [MerchantGatewayProfileController::class, 'index'])
            ->name('api.v1.finance.gateway-profiles.index');
        Route::post('finance/gateway-profiles/{profile}/service-actors', [MerchantGatewayProfileController::class, 'serviceActor'])->whereUuid('profile')->name('api.v1.finance.gateway-profiles.service-actors.store');
        Route::post('finance/gateway-profiles/{profile}/callbacks', MerchantGatewayCallbackController::class)
            ->middleware('throttle:60,1')->whereUuid('profile')->name('api.v1.finance.gateway-profiles.callbacks.store');
        Route::post('finance/gateway-profiles/{profile}/credentials', [MerchantGatewayProfileController::class, 'credentials'])
            ->whereUuid('profile')->name('api.v1.finance.gateway-profiles.credentials.store');
        Route::post('finance/gateway-profiles/{profile}/transitions', [MerchantGatewayProfileController::class, 'transition'])
            ->whereUuid('profile')->name('api.v1.finance.gateway-profiles.transitions.store');
        Route::post('finance/gateway-profiles', [MerchantGatewayProfileController::class, 'store'])
            ->name('api.v1.finance.gateway-profiles.store');
        Route::get('finance/overview', [AdmissionsFinanceQueryController::class, 'financeOverview'])
            ->name('api.v1.finance.overview.show');
        Route::get('finance/fee-plans', [AdmissionsFinanceQueryController::class, 'feePlans'])
            ->name('api.v1.finance.fee-plans.index');
        Route::get('finance/family-accounts', [AdmissionsFinanceQueryController::class, 'familyAccounts'])
            ->name('api.v1.finance.family-accounts.index');
        Route::get('finance/family-accounts/{account}', [AdmissionsFinanceQueryController::class, 'familyAccount'])
            ->whereUuid('account')
            ->name('api.v1.finance.family-accounts.show');
        Route::get('finance/adjustments', [AdmissionsFinanceQueryController::class, 'adjustments'])
            ->name('api.v1.finance.adjustments.index');
        Route::get('finance/operations', [AdmissionsFinanceQueryController::class, 'operations'])
            ->name('api.v1.finance.operations.index');
        Route::post(
            'finance/family-accounts/{account}/invoices',
            [FamilyFinanceController::class, 'invoice'],
        )
            ->whereUuid('account')
            ->name('api.v1.finance.family-accounts.invoices.store');
        Route::post(
            'finance/family-accounts/{account}/payments',
            [FamilyFinanceController::class, 'payment'],
        )
            ->whereUuid('account')
            ->name('api.v1.finance.family-accounts.payments.store');
        Route::post(
            'finance/concessions/{concession}/decision',
            [FinanceAdjustmentController::class, 'concession'],
        )
            ->whereUuid('concession')
            ->name('api.v1.finance.concessions.decide');
        Route::post(
            'finance/refunds/{refund}/decision',
            [FinanceAdjustmentController::class, 'refund'],
        )
            ->whereUuid('refund')
            ->name('api.v1.finance.refunds.decide');
        Route::post(
            'finance/fee-plans/{plan}/assignments',
            [FinanceOperationsController::class, 'assign'],
        )
            ->whereUuid('plan')
            ->name('api.v1.finance.fee-plans.assignments.store');
        Route::post(
            'finance/fee-plans/{plan}/bulk-assignments',
            [FinanceOperationsController::class, 'bulkAssign'],
        )
            ->whereUuid('plan')
            ->name('api.v1.finance.fee-plans.bulk-assignments.store');
        Route::post(
            'finance/payments/{payment}/receipt-jobs',
            [FinanceOperationsController::class, 'receipt'],
        )
            ->whereUuid('payment')
            ->name('api.v1.finance.payments.receipt-jobs.store');
        Route::get(
            'finance/receipt-jobs/{receipt}/artifact',
            [FinanceOperationsController::class, 'receiptArtifact'],
        )
            ->whereUuid('receipt')
            ->name('api.v1.finance.receipt-jobs.artifact');
        Route::post(
            'finance/reminder-campaigns',
            [FinanceOperationsController::class, 'createReminder'],
        )->name('api.v1.finance.reminder-campaigns.store');
        Route::post(
            'finance/reminder-campaigns/{campaign}/decision',
            [FinanceOperationsController::class, 'decideReminder'],
        )
            ->whereUuid('campaign')
            ->name('api.v1.finance.reminder-campaigns.decide');
        Route::post(
            'finance/accounting-periods/{period}/close-request',
            [FinanceOperationsController::class, 'requestPeriodClose'],
        )
            ->whereUuid('period')
            ->name('api.v1.finance.accounting-periods.close-request');
        Route::post(
            'finance/accounting-periods/{period}/close-decision',
            [FinanceOperationsController::class, 'decidePeriodClose'],
        )
            ->whereUuid('period')
            ->name('api.v1.finance.accounting-periods.close-decision');
        Route::post(
            'finance/export-jobs',
            [FinanceOperationsController::class, 'export'],
        )->name('api.v1.finance.export-jobs.store');
        Route::get('lms/overview', [LmsCommunicationsQueryController::class, 'overview'])
            ->name('api.v1.lms.overview.show');
        Route::get('lms/courses', [LmsCommunicationsQueryController::class, 'courses'])
            ->name('api.v1.lms.courses.index');
        Route::get('lms/assessments', [LmsCommunicationsQueryController::class, 'assessments'])
            ->name('api.v1.lms.assessments.index');
        Route::get('lms/gradebook', [LmsCommunicationsQueryController::class, 'gradebook'])
            ->name('api.v1.lms.gradebook.index');
        Route::get('live-classes/sessions', [LmsCommunicationsQueryController::class, 'liveClasses'])
            ->name('api.v1.live-classes.sessions.index');
        Route::get('communications/campaigns', [LmsCommunicationsQueryController::class, 'communications'])
            ->name('api.v1.communications.campaigns.index');
        Route::get('communications/delivery-receipts', [CommunicationDeliveryReceiptQueryController::class, 'index'])
            ->name('api.v1.communications.delivery-receipts.index');
        Route::post('lms/courses', [LmsCourseController::class, 'store'])
            ->name('api.v1.lms.courses.store');
        Route::post(
            'lms/courses/{course}/publication',
            [LmsCourseController::class, 'publish'],
        )
            ->whereUuid('course')
            ->name('api.v1.lms.courses.publish');
        Route::post(
            'lms/courses/{course}/enrollments',
            [LmsCourseController::class, 'enroll'],
        )
            ->whereUuid('course')
            ->name('api.v1.lms.courses.enrollments.store');
        Route::post(
            'lms/assignments/{assignment}/submissions',
            [LmsAssessmentController::class, 'submitAssignment'],
        )
            ->whereUuid('assignment')
            ->name('api.v1.lms.assignments.submissions.store');
        Route::put(
            'lms/submissions/{submission}/grade',
            [LmsAssessmentController::class, 'gradeSubmission'],
        )
            ->whereUuid('submission')
            ->name('api.v1.lms.submissions.grade');
        Route::post(
            'lms/quizzes/{quiz}/attempts',
            [LmsAssessmentController::class, 'submitQuiz'],
        )
            ->whereUuid('quiz')
            ->name('api.v1.lms.quizzes.attempts.store');
        Route::post('live-classes/sessions', [LiveClassController::class, 'store'])
            ->name('api.v1.live-classes.sessions.store');
        Route::post(
            'live-classes/sessions/{session}/attendance-events',
            [LiveClassController::class, 'attendance'],
        )
            ->whereUuid('session')
            ->name('api.v1.live-classes.sessions.attendance-events.store');
        Route::get(
            'communications/templates',
            [CommunicationAdminController::class, 'templates'],
        )->name('api.v1.communications.templates.index');
        Route::post(
            'communications/templates',
            [CommunicationAdminController::class, 'createTemplate'],
        )->name('api.v1.communications.templates.store');
        Route::put(
            'communications/templates/{template}',
            [CommunicationAdminController::class, 'updateTemplate'],
        )->whereUuid('template')->name('api.v1.communications.templates.update');
        Route::post(
            'communications/templates/{template}/publish',
            [CommunicationAdminController::class, 'publishTemplate'],
        )->whereUuid('template')->name('api.v1.communications.templates.publish');
        Route::get(
            'communications/providers/sendqon/sandbox',
            [CommunicationAdminController::class, 'sendqonProfile'],
        )->name('api.v1.communications.providers.sendqon.sandbox.show');
        Route::put(
            'communications/providers/sendqon/sandbox',
            [CommunicationAdminController::class, 'provisionSendqon'],
        )->name('api.v1.communications.providers.sendqon.sandbox.update');
        Route::post(
            'communications/providers/sendqon/{profile}/delivery-callbacks',
            SendqonDeliveryCallbackController::class,
        )->middleware('throttle:60,1')->whereUuid('profile')->name('api.v1.communications.providers.sendqon.delivery-callbacks.store');
        Route::post(
            'communications/campaigns',
            [CommunicationCampaignController::class, 'store'],
        )->name('api.v1.communications.campaigns.store');
        Route::post(
            'communications/campaigns/{campaign}/decision',
            [CommunicationCampaignController::class, 'decide'],
        )
            ->whereUuid('campaign')
            ->name('api.v1.communications.campaigns.decide');
        Route::post(
            'lms/courses/{course}/interoperability-packages',
            [LearningExtensionsController::class, 'importPackage'],
        )
            ->whereUuid('course')
            ->name('api.v1.lms.interoperability-packages.store');
        Route::post(
            'lms/interoperability-packages/{package}/decision',
            [LearningExtensionsController::class, 'decidePackage'],
        )
            ->whereUuid('package')
            ->name('api.v1.lms.interoperability-packages.decide');
        Route::post(
            'lms/xapi/statements',
            [LearningExtensionsController::class, 'ingestXapi'],
        )->name('api.v1.lms.xapi.statements.store');
        Route::post(
            'lms/lti/tools/{tool}/courses/{course}/launches',
            [LearningExtensionsController::class, 'launchLti'],
        )
            ->whereUuid('tool')
            ->whereUuid('course')
            ->name('api.v1.lms.lti.launches.store');
        Route::post(
            'lms/discussion-posts/{post}/moderation',
            [LearningExtensionsController::class, 'moderateDiscussion'],
        )
            ->whereUuid('post')
            ->name('api.v1.lms.discussions.moderate');
        Route::post(
            'lms/certificate-templates/{template}/courses/{course}/issuances',
            [LearningExtensionsController::class, 'issueCertificate'],
        )
            ->whereUuid('template')
            ->whereUuid('course')
            ->name('api.v1.lms.certificates.issue');
        Route::post(
            'lms/realtime-events',
            [LearningExtensionsController::class, 'realtime'],
        )->name('api.v1.lms.realtime-events.store');
        Route::get('operations/overview', [OperationsQueryController::class, 'overview'])
            ->name('api.v1.operations.overview.show');
        Route::get('operations/me', StaffSelfServiceController::class)->name('api.v1.operations.me.show');
        Route::get('operations/people', [OperationsQueryController::class, 'people'])
            ->name('api.v1.operations.people.index');
        Route::get('operations/library-circulation-rules', [LibraryCirculationRuleController::class, 'index'])->name('api.v1.operations.library-circulation-rules.index');
        Route::put('operations/library-circulation-rules', [LibraryCirculationRuleController::class, 'store'])->name('api.v1.operations.library-circulation-rules.store');
        Route::get('operations/library-categories', [LibraryCategoryController::class, 'index'])->name('api.v1.operations.library-categories.index');
        Route::post('operations/library-categories', [LibraryCategoryController::class, 'store'])->name('api.v1.operations.library-categories.store');
        Route::get('operations/library-categories/{category}', [LibraryCategoryController::class, 'show'])->whereUuid('category')->name('api.v1.operations.library-categories.show');
        Route::patch('operations/library-categories/{category}', [LibraryCategoryController::class, 'update'])->whereUuid('category')->name('api.v1.operations.library-categories.update');
        Route::delete('operations/library-categories/{category}', [LibraryCategoryController::class, 'destroy'])->whereUuid('category')->name('api.v1.operations.library-categories.destroy');
        Route::put('operations/library-items/{item}/category', [LibraryCategoryController::class, 'assign'])->whereUuid('item')->name('api.v1.operations.library-items.category');
        Route::get('operations/library', [OperationsQueryController::class, 'library'])
            ->name('api.v1.operations.library.index');
        Route::get('operations/transport', [OperationsQueryController::class, 'transport'])
            ->name('api.v1.operations.transport.index');
        Route::get('operations/hostel/visitors', [HostelVisitorController::class, 'index'])
            ->name('api.v1.operations.hostel.visitors.index');
        Route::post('operations/hostel/visitors', [HostelVisitorController::class, 'store'])
            ->name('api.v1.operations.hostel.visitors.store');
        Route::get('operations/hostel/visitors/{visitor}', [HostelVisitorController::class, 'show'])
            ->whereUuid('visitor')->name('api.v1.operations.hostel.visitors.show');
        Route::post('operations/hostel/visitors/{visitor}/transitions', [HostelVisitorController::class, 'transition'])
            ->whereUuid('visitor')->name('api.v1.operations.hostel.visitors.transition');
        Route::get(
            'operations/hostel/fee-schedules',
            [HostelFeeController::class, 'index'],
        )->name('api.v1.operations.hostel.fee-schedules.index');
        Route::post(
            'operations/hostel/fee-schedules',
            [HostelFeeController::class, 'configure'],
        )->name('api.v1.operations.hostel.fee-schedules.store');
        Route::post(
            'operations/hostel/allocations/{allocation}/fee-invoices',
            [HostelFeeController::class, 'bill'],
        )
            ->whereUuid('allocation')
            ->name('api.v1.operations.hostel.fee-invoices.store');
        Route::post(
            'operations/hostel/fee-charges/{charge}/payments',
            [HostelFeeController::class, 'collect'],
        )
            ->whereUuid('charge')
            ->name('api.v1.operations.hostel.fee-charges.payments.store');
        Route::get('operations/hostel', [OperationsQueryController::class, 'hostel'])
            ->name('api.v1.operations.hostel.index');
        Route::get('operations/inventory', [OperationsQueryController::class, 'inventory'])
            ->name('api.v1.operations.inventory.index');
        Route::get('operations/front-office/calls', [FrontOfficeCallController::class, 'index'])
            ->name('api.v1.operations.front-office.calls.index');
        Route::post('operations/front-office/calls', [FrontOfficeCallController::class, 'store'])
            ->name('api.v1.operations.front-office.calls.store');
        Route::get('operations/front-office/calls/{call}', [FrontOfficeCallController::class, 'show'])
            ->whereUuid('call')->name('api.v1.operations.front-office.calls.show');
        Route::get('operations/front-office/gate-passes', [GatePassController::class, 'index'])
            ->name('api.v1.operations.front-office.gate-passes.index');
        Route::get('operations/front-office/gate-passes/{visit}', [GatePassController::class, 'show'])
            ->whereUuid('visit')->name('api.v1.operations.front-office.gate-passes.show');
        Route::post('operations/front-office/gate-passes/{visit}/transitions', [GatePassController::class, 'transition'])
            ->whereUuid('visit')->name('api.v1.operations.front-office.gate-passes.transition');
        Route::get('operations/front-office', [OperationsQueryController::class, 'frontOffice'])
            ->name('api.v1.operations.front-office.index');
        Route::get('operations/staff-digital-id-cards', [StaffDigitalIdController::class, 'index'])->name('api.v1.operations.staff-digital-id-cards.index');
        Route::get('operations/staff-digital-id-card-templates', [StaffDigitalIdController::class, 'templates'])->name('api.v1.operations.staff-digital-id-card-templates.index');
        Route::post('operations/staff-digital-id-cards', [StaffDigitalIdController::class, 'store'])->name('api.v1.operations.staff-digital-id-cards.store');
        Route::post('operations/staff-digital-id-cards/qr-verify', [StaffDigitalIdController::class, 'verifyQr'])->name('api.v1.operations.staff-digital-id-cards.qr-verify');
        Route::post('operations/staff-digital-id-cards/bulk-print', [StaffDigitalIdController::class, 'bulkPrint'])->name('api.v1.operations.staff-digital-id-cards.bulk-print');
        Route::get('operations/staff-digital-id-cards/{card}/renders/{render}/print', [StaffDigitalIdController::class, 'printView'])->whereUuid(['card', 'render'])->name('api.v1.operations.staff-digital-id-cards.print-view');
        Route::get('operations/staff-digital-id-cards/{card}/renders/{render}/download', [StaffDigitalIdController::class, 'download'])->whereUuid(['card', 'render'])->name('api.v1.operations.staff-digital-id-cards.download');
        Route::post('operations/staff-digital-id-cards/{card}/print', [StaffDigitalIdController::class, 'print'])->whereUuid('card')->name('api.v1.operations.staff-digital-id-cards.print');
        Route::post('operations/staff-digital-id-cards/{card}/qr-release', [StaffDigitalIdController::class, 'releaseQr'])->whereUuid('card')->name('api.v1.operations.staff-digital-id-cards.qr-release');
        Route::post('operations/employees', [PeopleOperationsController::class, 'employee'])
            ->name('api.v1.operations.employees.store');
        Route::post(
            'operations/employees/{employee}/transitions',
            [PeopleOperationsController::class, 'transitionEmployee'],
        )
            ->whereUuid('employee')
            ->name('api.v1.operations.employees.transitions.store');
        Route::post(
            'operations/payroll-periods/{period}/runs',
            [PeopleOperationsController::class, 'preparePayroll'],
        )
            ->whereUuid('period')
            ->name('api.v1.operations.payroll-runs.store');
        Route::post(
            'operations/payroll-runs/{run}/decision',
            [PeopleOperationsController::class, 'decidePayroll'],
        )
            ->whereUuid('run')
            ->name('api.v1.operations.payroll-runs.decide');
        Route::post(
            'operations/library-items/{item}/loans',
            [LibraryOperationsController::class, 'issue'],
        )
            ->whereUuid('item')
            ->name('api.v1.operations.library-loans.store');
        Route::post(
            'operations/library-loans/{loan}/return',
            [LibraryOperationsController::class, 'return'],
        )
            ->whereUuid('loan')
            ->name('api.v1.operations.library-loans.return');
        Route::post(
            'operations/transport-assignments/{assignment}/events',
            [TransportOperationsController::class, 'event'],
        )
            ->whereUuid('assignment')
            ->name('api.v1.operations.transport-events.store');
        Route::post(
            'operations/hostel-rooms/{room}/allocations',
            [HostelOperationsController::class, 'allocate'],
        )
            ->whereUuid('room')
            ->name('api.v1.operations.hostel-allocations.store');
        Route::post(
            'operations/inventory-items/{item}/movements',
            [InventoryOperationsController::class, 'movement'],
        )
            ->whereUuid('item')
            ->name('api.v1.operations.inventory-movements.store');
        Route::post(
            'operations/front-office/visits',
            [FrontOfficeOperationsController::class, 'visit'],
        )->name('api.v1.operations.front-office-visits.store');
        Route::post(
            'operations/front-office/visits/{visit}/transitions',
            [FrontOfficeOperationsController::class, 'transition'],
        )
            ->whereUuid('visit')
            ->name('api.v1.operations.front-office-visits.transitions.store');
        Route::post('operations/recruitment-applications', [ExtendedOperationsController::class, 'recruitment'])
            ->name('api.v1.operations.recruitment-applications.store');
        Route::post('operations/leave-requests/{leave}/decision', [ExtendedOperationsController::class, 'decideLeave'])
            ->whereUuid('leave')
            ->name('api.v1.operations.leave-requests.decide');
        Route::post('operations/payroll-runs/{run}/bank-exports', [ExtendedOperationsController::class, 'payrollExport'])
            ->whereUuid('run')
            ->name('api.v1.operations.payroll-bank-exports.store');
        Route::post('operations/library-items/{item}/reservations', [ExtendedOperationsController::class, 'reservation'])
            ->whereUuid('item')
            ->name('api.v1.operations.library-reservations.store');
        Route::post('operations/library-loans/{loan}/fine-entries', [ExtendedOperationsController::class, 'fine'])
            ->whereUuid('loan')
            ->name('api.v1.operations.library-fine-entries.store');
        Route::post('operations/transport-vehicles/{vehicle}/location-events', [ExtendedOperationsController::class, 'location'])
            ->whereUuid('vehicle')
            ->name('api.v1.operations.transport-location-events.store');
        Route::post('operations/hostel-leave-requests/{leave}/decision', [ExtendedOperationsController::class, 'decideHostelLeave'])
            ->whereUuid('leave')
            ->name('api.v1.operations.hostel-leave-requests.decide');
        Route::post('operations/procurement-requisitions', [ExtendedOperationsController::class, 'requisition'])
            ->name('api.v1.operations.procurement-requisitions.store');
        Route::post('operations/procurement-requisitions/{requisition}/decision', [ExtendedOperationsController::class, 'decideRequisition'])
            ->whereUuid('requisition')
            ->name('api.v1.operations.procurement-requisitions.decide');
        Route::post('operations/service-desk/tickets', [ExtendedOperationsController::class, 'ticket'])
            ->name('api.v1.operations.service-desk-tickets.store');
        Route::get('intelligence/provider-credentials', [AiProviderCredentialController::class, 'show'])->name('api.v1.intelligence.provider-credentials.show');
        Route::post('intelligence/provider-credentials', [AiProviderCredentialController::class, 'store'])->name('api.v1.intelligence.provider-credentials.store');
        Route::get('intelligence/overview', [IntelligenceQueryController::class, 'overview'])
            ->name('api.v1.intelligence.overview');
        Route::get('intelligence/analytics', [IntelligenceQueryController::class, 'analytics'])
            ->name('api.v1.intelligence.analytics');
        Route::get('intelligence/risk-signals', [IntelligenceQueryController::class, 'riskSignals'])
            ->name('api.v1.intelligence.risk-signals.index');
        Route::get('intelligence/ai-governance', [IntelligenceQueryController::class, 'aiGovernance'])
            ->name('api.v1.intelligence.ai-governance');
        Route::get('extensions/catalog', [IntelligenceQueryController::class, 'extensionCatalog'])
            ->name('api.v1.extensions.catalog');
        Route::get('extensions/installations', [IntelligenceQueryController::class, 'extensionInstallations'])
            ->name('api.v1.extensions.installations.index');
        Route::get('credentials/status', [IntelligenceQueryController::class, 'credentials'])
            ->name('api.v1.credentials.status');
        Route::post('intelligence/metrics/{metric}/snapshots', [IntelligenceOperationsController::class, 'snapshot'])
            ->whereUuid('metric')
            ->name('api.v1.intelligence.analytics-snapshots.store');
        Route::post('intelligence/students/{student}/risk-signals', [IntelligenceOperationsController::class, 'signal'])
            ->whereUuid('student')
            ->name('api.v1.intelligence.risk-signals.store');
        Route::post('intelligence/risk-signals/{signal}/review', [IntelligenceOperationsController::class, 'reviewSignal'])
            ->whereUuid('signal')
            ->name('api.v1.intelligence.risk-signals.review');
        Route::post('intelligence/assistant-profiles/{profile}/runs', [IntelligenceOperationsController::class, 'assistant'])
            ->whereUuid('profile')
            ->name('api.v1.intelligence.assistant-runs.store');
        Route::post('intelligence/assistant-profiles/{profile}/evaluations', [IntelligenceOperationsController::class, 'evaluation'])
            ->whereUuid('profile')
            ->name('api.v1.intelligence.evaluations.store');
        Route::post('intelligence/retrieval-receipts', [IntelligenceOperationsController::class, 'retrieval'])
            ->name('api.v1.intelligence.retrieval-receipts.store');
        Route::post('intelligence/assistant-profiles/{profile}/runtime-policies', [IntelligenceOperationsController::class, 'runtimePolicy'])
            ->whereUuid('profile')
            ->name('api.v1.intelligence.runtime-policies.store');
        Route::post('intelligence/assistant-profiles/{profile}/promotion-suites', [IntelligenceOperationsController::class, 'promotionSuite'])
            ->whereUuid('profile')
            ->name('api.v1.intelligence.promotion-suites.store');
        Route::post('extensions/packages', [IntelligenceOperationsController::class, 'package'])
            ->name('api.v1.extensions.packages.store');
        Route::post('extensions/packages/{package}/security-scans', [IntelligenceOperationsController::class, 'securityScan'])
            ->whereUuid('package')
            ->name('api.v1.extensions.security-scans.store');
        Route::post('extensions/packages/{package}/decision', [IntelligenceOperationsController::class, 'decidePackage'])
            ->whereUuid('package')
            ->name('api.v1.extensions.packages.decide');
        Route::post('extensions/packages/{package}/installations', [IntelligenceOperationsController::class, 'installation'])
            ->whereUuid('package')
            ->name('api.v1.extensions.installations.store');
        Route::post('extensions/installations/{installation}/decision', [IntelligenceOperationsController::class, 'decideInstallation'])
            ->whereUuid('installation')
            ->name('api.v1.extensions.installations.decide');
        Route::post('credentials', [IntelligenceOperationsController::class, 'credential'])
            ->name('api.v1.credentials.store');
        Route::post('extensions/packages/{package}/pack-activations', [IntelligenceOperationsController::class, 'packActivation'])
            ->whereUuid('package')
            ->name('api.v1.extensions.pack-activations.store');
        Route::get('mobile/overview', [MobileQueryController::class, 'overview'])
            ->name('api.v1.mobile.overview.index');
        Route::get('mobile/installations', [MobileQueryController::class, 'installations'])
            ->name('api.v1.mobile.installations.index');
        Route::get('mobile/installations/{installation}/sync-state', [MobileQueryController::class, 'syncState'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.sync-state.index');
        Route::get('mobile/installations/{installation}/push-state', [MobileQueryController::class, 'pushState'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.push-state.index');
        Route::get('mobile/installations/{installation}/handoffs-media', [MobileQueryController::class, 'handoffsMedia'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.handoffs-media.index');
        Route::get('mobile/journeys', [MobileQueryController::class, 'journeys'])
            ->name('api.v1.mobile.journeys.index');
        Route::get('mobile/release-readiness', [MobileQueryController::class, 'releaseReadiness'])
            ->name('api.v1.mobile.release-readiness.index');
        Route::post('mobile/installations', [MobileOperationsController::class, 'register'])
            ->name('api.v1.mobile.installations.store');
        Route::post('mobile/installations/{installation}/bootstrap', [MobileOperationsController::class, 'bootstrap'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.bootstrap.store');
        Route::post('mobile/installations/{installation}/sync/pull', [MobileOperationsController::class, 'pull'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.sync.pull');
        Route::post('mobile/installations/{installation}/sync/commands', [MobileOperationsController::class, 'commands'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.sync.commands');
        Route::post('mobile/installations/{installation}/push-subscriptions', [MobileOperationsController::class, 'push'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.push-subscriptions.store');
        Route::post('mobile/installations/{installation}/deep-link-handoffs', [MobileOperationsController::class, 'deepLink'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.deep-link-handoffs.store');
        Route::post('mobile/installations/{installation}/media-uploads', [MobileOperationsController::class, 'media'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.media-uploads.store');
        Route::post('mobile/installations/{installation}/background-jobs', [MobileOperationsController::class, 'backgroundJob'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.background-jobs.store');
        Route::post('mobile/release-artifacts', [MobileOperationsController::class, 'releaseArtifact'])
            ->name('api.v1.mobile.release-artifacts.store');
        Route::delete('mobile/installations/{installation}', [MobileOperationsController::class, 'revoke'])
            ->whereUuid('installation')
            ->name('api.v1.mobile.installations.destroy');
        Route::post('release/migration-rehearsals', [ReleaseOperationsController::class, 'rehearsal'])
            ->name('api.v1.release.migration-rehearsals.store');
        Route::get('release/overview', [ReleaseReadinessQueryController::class, 'overview'])
            ->name('api.v1.release.overview.index');
        Route::get('release/migration-rehearsals', [ReleaseReadinessQueryController::class, 'migrations'])
            ->name('api.v1.release.migration-rehearsals.index');
        Route::post('release/evidence-runs', [ReleaseOperationsController::class, 'evidence'])
            ->name('api.v1.release.evidence-runs.store');
        Route::get('release/evidence-runs', [ReleaseReadinessQueryController::class, 'evidence'])
            ->name('api.v1.release.evidence-runs.index');
        Route::post('release/restore-drills', [ReleaseOperationsController::class, 'restore'])
            ->name('api.v1.release.restore-drills.store');
        Route::get('release/restore-drills', [ReleaseReadinessQueryController::class, 'restores'])
            ->name('api.v1.release.restore-drills.index');
        Route::post('release/uat-signoffs', [ReleaseOperationsController::class, 'uat'])
            ->name('api.v1.release.uat-signoffs.store');
        Route::get('release/uat-signoffs', [ReleaseReadinessQueryController::class, 'uat'])
            ->name('api.v1.release.uat-signoffs.index');
        Route::get('release/candidates', [ReleaseReadinessQueryController::class, 'candidates'])
            ->name('api.v1.release.candidates.index');
        Route::get('release/cutover-plans', [ReleaseReadinessQueryController::class, 'cutovers'])
            ->name('api.v1.release.cutover-plans.index');
        Route::post('release/migration-rehearsals/{rehearsal}/candidates', [ReleaseOperationsController::class, 'candidate'])
            ->whereUuid('rehearsal')
            ->name('api.v1.release.candidates.store');
        Route::post('release/candidates/{candidate}/cutover-plans', [ReleaseOperationsController::class, 'cutover'])
            ->whereUuid('candidate')
            ->name('api.v1.release.cutover-plans.store');
        Route::post('release/candidates/{candidate}/cutover-plans/{plan}/decision', [ReleaseOperationsController::class, 'decision'])
            ->whereUuid('candidate')
            ->whereUuid('plan')
            ->name('api.v1.release.decisions.store');
    });

Route::prefix('v1/rewards')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('students', [RewardsQueryController::class, 'students'])->name('api.v1.rewards.students.index');
        Route::get('point-entries', [RewardsQueryController::class, 'points'])
            ->name('api.v1.rewards.point-entries.index');
        Route::get('point-entries/{entry}', [RewardsQueryController::class, 'point'])
            ->whereUuid('entry')
            ->name('api.v1.rewards.point-entries.show');
        Route::get('leaderboard', [RewardsQueryController::class, 'leaderboard'])->name('api.v1.rewards.leaderboard.index');
        Route::get('badge-awards', [RewardsQueryController::class, 'badgeAwards'])->name('api.v1.rewards.badge-awards.index');
        Route::post('badge-awards', AwardBadgeController::class)->name('api.v1.rewards.badge-awards.store');
        Route::post('badge-definitions', CreateBadgeDefinitionController::class)
            ->name('api.v1.rewards.badge-definitions.store');
        Route::get('badge-definitions', [RewardsQueryController::class, 'badges'])
            ->name('api.v1.rewards.badge-definitions.index');
        Route::get('badge-definitions/{badge}', [RewardsQueryController::class, 'badge'])
            ->whereUuid('badge')
            ->name('api.v1.rewards.badge-definitions.show');
        Route::post('point-entries', AwardPointsController::class)
            ->name('api.v1.rewards.point-entries.store');
    });

Route::prefix('v1/cafeteria')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('{resource}', [CafeteriaCatalogController::class, 'index'])
            ->whereIn('resource', ['menus', 'menu-items', 'meal-plans'])
            ->name('api.v1.cafeteria.index');
        Route::post('{resource}', [CafeteriaCatalogController::class, 'store'])
            ->whereIn('resource', ['menus', 'menu-items', 'meal-plans'])
            ->name('api.v1.cafeteria.store');
        Route::get('{resource}/{record}', [CafeteriaCatalogController::class, 'show'])
            ->whereIn('resource', ['menus', 'menu-items', 'meal-plans'])
            ->whereUuid('record')->name('api.v1.cafeteria.show');
    });

Route::prefix('v1/sports')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('selection/{kind}', [SportsRegisterController::class, 'selection'])->whereIn('kind', ['students', 'employees']);
        Route::get('{register}', [SportsRegisterController::class, 'index'])
            ->whereIn('register', ['sports', 'teams', 'team-memberships', 'sporting-events', 'competitions', 'practice-schedules', 'team-coaches', 'achievements', 'venues']);
        Route::post('{register}', [SportsRegisterController::class, 'store'])
            ->whereIn('register', ['sports', 'teams', 'team-memberships', 'sporting-events', 'competitions', 'practice-schedules', 'team-coaches', 'achievements', 'venues']);
        Route::patch('sports/{record}', [SportsRegisterController::class, 'update'])->whereUuid('record');
        Route::delete('{register}/{record}', [SportsRegisterController::class, 'destroy'])
            ->whereIn('register', ['sports', 'teams', 'team-memberships', 'sporting-events', 'competitions', 'practice-schedules', 'team-coaches', 'achievements', 'venues'])->whereUuid('record');
        Route::get('{register}/{record}', [SportsRegisterController::class, 'show'])
            ->whereIn('register', ['sports', 'teams', 'team-memberships', 'sporting-events', 'competitions', 'practice-schedules', 'team-coaches', 'achievements', 'venues'])->whereUuid('record');
    });

Route::prefix('v1/question-bank')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('items/{item}/review', [QuestionBankController::class, 'review'])->whereUuid('item');
        Route::get('quiz-options', [QuestionBankController::class, 'quizOptions']);
        Route::get('{register}', [QuestionBankController::class, 'index'])
            ->whereIn('register', ['items', 'blueprints', 'assemblies']);
        Route::post('{register}', [QuestionBankController::class, 'store'])
            ->whereIn('register', ['items', 'blueprints', 'assemblies', 'item-results']);
        Route::post('items/{item}/transitions', [QuestionBankController::class, 'transition'])->whereUuid('item');
        Route::get('assemblies/{assembly}/analysis', [QuestionBankController::class, 'analysis'])->whereUuid('assembly');
    });

Route::prefix('v1/cafeteria/orders')
    ->middleware(['auth:sanctum', 'tenant.context', 'tenant.access'])
    ->group(function (): void {
        Route::get('options', [CafeteriaOrderController::class, 'options'])
            ->name('api.v1.cafeteria.orders.options');
        Route::get('/', [CafeteriaOrderController::class, 'index'])
            ->name('api.v1.cafeteria.orders.index');
        Route::post('/', [CafeteriaOrderController::class, 'store'])
            ->name('api.v1.cafeteria.orders.store');
        Route::get('{order}', [CafeteriaOrderController::class, 'show'])
            ->whereUuid('order')->name('api.v1.cafeteria.orders.show');
        Route::post('{order}/serve', [CafeteriaOrderController::class, 'serve'])
            ->whereUuid('order')->name('api.v1.cafeteria.orders.serve');
    });
