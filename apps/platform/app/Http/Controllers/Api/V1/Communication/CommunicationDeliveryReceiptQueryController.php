<?php

namespace App\Http\Controllers\Api\V1\Communication;

use App\Contracts\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Contracts\HasAbilities;

final class CommunicationDeliveryReceiptQueryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $context = app(TenantContext::class);
        $actor = $request->user();

        abort_unless($actor->status === 'active' && ! $actor->isPlatformIdentity(), 403);

        $token = $actor->currentAccessToken();
        abort_unless(
            $this->hasTenantAccess($token, $context->tenantId()),
            403,
        );
        abort_unless(
            Gate::forUser($actor)->allows('communications.providers.manage'),
            403,
        );

        $input = $request->validate([
            'campaign_id' => ['nullable', 'uuid'],
            'delivery_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'in:delivered,failed,pending'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        abort_if(
            empty($input['campaign_id']) && empty($input['delivery_id']),
            422,
            'A campaign_id or delivery_id filter is required.',
        );

        $query = DB::table('communication_delivery_receipts as receipts')
            ->join('communication_deliveries as deliveries', 'deliveries.id', '=', 'receipts.communication_delivery_id')
            ->join('communication_campaigns as campaigns', 'campaigns.id', '=', 'deliveries.communication_campaign_id')
            ->where('receipts.tenant_id', $context->tenantId())
            ->where('receipts.provider', 'sendqon')
            ->where('deliveries.tenant_id', $context->tenantId())
            ->where('campaigns.tenant_id', $context->tenantId())
            ->where('campaigns.institution_id', $context->institutionId())
            ->where(function ($query) use ($context): void {
                $query->where('campaigns.campus_id', $context->campusId())
                    ->orWhereNull('campaigns.campus_id');
            })
            ->when($input['campaign_id'] ?? null, fn ($query, $id) => $query->where('campaigns.id', $id))
            ->when($input['delivery_id'] ?? null, fn ($query, $id) => $query->where('deliveries.id', $id))
            ->when($input['status'] ?? null, fn ($query, $status) => $query->where('receipts.status', $status))
            ->select([
                'receipts.id',
                'receipts.communication_delivery_id',
                'receipts.provider',
                'receipts.status',
                'receipts.failure_code',
                'receipts.received_at',
                'receipts.processed_at',
                'deliveries.status as delivery_status',
                'campaigns.id as campaign_id',
                'campaigns.name as campaign_name',
            ])
            ->orderByDesc('receipts.received_at')
            ->orderByDesc('receipts.id');

        $page = $query->paginate((int) ($input['per_page'] ?? 25));

        $data = [];
        foreach ($page->items() as $row) {
            $data[] = [
                'id' => (string) $row->id,
                'delivery_id' => (string) $row->communication_delivery_id,
                'campaign_id' => (string) $row->campaign_id,
                'campaign_name' => (string) $row->campaign_name,
                'provider' => (string) $row->provider,
                'status' => (string) $row->status,
                'delivery_status' => (string) $row->delivery_status,
                'failure_code' => $row->failure_code,
                'received_at' => $row->received_at,
                'processed_at' => $row->processed_at,
            ];
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    private function hasTenantAccess(mixed $token, string $tenantId): bool
    {
        return $token instanceof HasAbilities
            && $token->can('tenant:'.$tenantId)
            && $token->can('tenant:access');
    }
}
