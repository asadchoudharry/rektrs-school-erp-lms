<?php

namespace App\Http\Controllers\Api\V1\Communication;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Actions\ManageCommunicationMessageTemplates;
use App\Domain\Communication\Models\CommunicationMessageTemplate;
use App\Domain\Finance\Actions\IssueGatewayCredentialToken;
use App\Domain\Finance\Actions\ProvisionMerchantCredentials;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class CommunicationAdminController extends Controller
{
    public function templates(): JsonResponse
    {
        abort_unless(
            Gate::any([
                'communications.templates.manage',
                'communications.templates.publish',
            ]),
            403,
        );

        $rows = CommunicationMessageTemplate::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->orderBy('template_key')
            ->orderBy('channel')
            ->get();

        return response()->json([
            'data' => $rows->map(
                fn (CommunicationMessageTemplate $row): array => $this->templateData($row),
            )->values(),
        ]);
    }

    public function createTemplate(
        Request $request,
        ManageCommunicationMessageTemplates $action,
    ): JsonResponse {
        Gate::authorize('communications.templates.manage');

        $input = $request->validate([
            'template_key' => ['required', 'string', 'max:120', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D'],
            'channel' => ['required', Rule::in(['sms'])],
            'body' => ['required', 'string', 'min:1', 'max:1000'],
        ]);

        return response()->json([
            'data' => $this->templateData($action->create($request->user(), $input)),
        ], 201);
    }

    public function updateTemplate(
        Request $request,
        string $template,
        ManageCommunicationMessageTemplates $action,
    ): JsonResponse {
        Gate::authorize('communications.templates.manage');

        $input = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1000'],
        ]);
        $row = CommunicationMessageTemplate::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->findOrFail($template);

        return response()->json([
            'data' => $this->templateData($action->update($request->user(), $row, $input)),
        ]);
    }

    public function publishTemplate(
        Request $request,
        string $template,
        ManageCommunicationMessageTemplates $action,
    ): JsonResponse {
        Gate::authorize('communications.templates.publish');

        $row = CommunicationMessageTemplate::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->findOrFail($template);

        return response()->json([
            'data' => $this->templateData($action->publish($request->user(), $row)),
        ]);
    }

    public function sendqonProfile(): JsonResponse
    {
        Gate::authorize('communications.providers.manage');

        $context = app(TenantContext::class);
        $row = PaymentGatewayProfile::query()
            ->where('tenant_id', $context->tenantId())
            ->where('institution_id', $context->institutionId())
            ->where('provider', 'sendqon')
            ->where('mode', 'sandbox')
            ->where(fn ($query) => $query->whereNull('campus_id')->orWhere('campus_id', $context->campusId()))
            ->first();

        /** @var Collection<int, array{id: string, label: string}> $workers */
        $workers = DB::table('tenant_memberships as gateway_memberships')
            ->join('users as gateway_users', 'gateway_users.id', '=', 'gateway_memberships.user_id')
            ->where('gateway_memberships.tenant_id', $context->tenantId())
            ->where('gateway_memberships.role_key', 'finance_gateway_worker')
            ->where('gateway_memberships.status', 'active')
            ->whereJsonContains('gateway_memberships.permissions', 'finance.gateway_events.ingest')
            ->whereJsonLength('gateway_memberships.permissions', 1)
            ->where('gateway_users.status', 'active')
            ->whereNull('gateway_users.platform_role')
            ->orderBy('gateway_users.name')
            ->get(['gateway_users.id', 'gateway_users.name'])
            ->map(static fn (object $user): array => [
                'id' => (string) $user->id,
                'label' => (string) $user->name,
            ])
            ->values();

        return response()->json([
            'data' => [
                'profile' => $row ? [
                    'id' => $row->getKey(),
                    'mode' => 'sandbox',
                    'status' => $row->status,
                    'verified_at' => $row->verified_at,
                    'has_credentials' => $row->decryptedCredentials() !== null,
                    'configuration_version' => (int) $row->configuration_version,
                ] : null,
                'service_actors' => $workers,
            ],
        ]);
    }

    public function provisionSendqon(
        Request $request,
        IssueGatewayCredentialToken $issue,
        ProvisionMerchantCredentials $provision,
    ): JsonResponse {
        Gate::authorize('communications.providers.manage');
        Gate::authorize('finance.gateways.manage');

        $input = $request->validate([
            'api_token' => ['required', 'string', 'min:16', 'max:4096'],
            'merchant_reference' => ['required', 'string', 'max:160'],
            'service_actor_id' => ['required', 'uuid'],
        ]);
        $context = app(TenantContext::class);
        $actor = $request->user();

        $profile = DB::transaction(function () use ($context, $actor, $input, $issue, $provision): PaymentGatewayProfile {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                'sendqon-sandbox-profile:'.$context->tenantId().':'.$context->institutionId().':'.$context->campusId(),
            ]);

            $row = PaymentGatewayProfile::query()
                ->where('tenant_id', $context->tenantId())
                ->where('institution_id', $context->institutionId())
                ->where('provider', 'sendqon')
                ->where('mode', 'sandbox')
                ->where(fn ($query) => $query->whereNull('campus_id')->orWhere('campus_id', $context->campusId()))
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                $row = PaymentGatewayProfile::query()->create([
                    'institution_id' => $context->institutionId(),
                    'campus_id' => $context->campusId(),
                    'provider' => 'sendqon',
                    'mode' => 'sandbox',
                    'status' => 'disabled',
                    'merchant_reference_hash' => hash('sha256', 'unprovisioned:'.$context->tenantId()),
                    'secret_reference' => 'unprovisioned',
                    'allowed_currencies' => [],
                    'capabilities' => ['sms.send'],
                    'configuration_version' => 1,
                    'system_actor_id' => $actor->getKey(),
                    'verified_at' => null,
                ]);
            }

            // Preserve Sendqon's sandbox replacement behavior while binding a
            // one-time reference atomically through the payment credential vault.
            if ($row->status !== 'disabled') {
                $row->forceFill(['status' => 'disabled', 'verified_at' => null])->save();
            }

            $issued = $issue->handle(
                (string) $row->getKey(),
                $input['merchant_reference'],
                $input['api_token'],
            );

            return $provision->handle(
                $actor,
                (string) $row->getKey(),
                (int) $row->configuration_version,
                $issued['token'],
                $input['service_actor_id'],
            );
        }, attempts: 3);

        return response()->json([
            'data' => [
                'id' => $profile->getKey(),
                'mode' => 'sandbox',
                'status' => 'disabled',
                'verified_at' => null,
                'has_credentials' => $profile->decryptedCredentials() !== null,
                'configuration_version' => (int) $profile->configuration_version,
            ],
        ], 201);
    }

    /** @return array<string, mixed> */
    private function templateData(CommunicationMessageTemplate $row): array
    {
        return [
            'id' => (string) $row->getKey(),
            'template_key' => (string) $row->template_key,
            'channel' => (string) $row->channel,
            'body' => (string) $row->body_encrypted,
            'content_checksum' => (string) $row->content_checksum,
            'status' => (string) $row->status,
            'version' => (int) $row->version,
            'created_by' => $row->created_by,
            'published_by' => $row->published_by,
            'can_edit' => $row->status === 'draft' && (string) $row->created_by === (string) auth()->id() && Gate::allows('communications.templates.manage'),
            'can_publish' => $row->status === 'draft' && (string) $row->created_by !== (string) auth()->id() && Gate::allows('communications.templates.publish'),
            'published_at' => $row->published_at === null ? null : Carbon::parse($row->published_at)->toIso8601String(),
        ];
    }
}
