<?php

namespace App\Http\Controllers\Api\V1\Accreditation;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Accreditation\Actions\ResubmitAccreditationEvidence;
use App\Domain\Accreditation\Actions\ReviewAccreditationEvidence;
use App\Domain\Accreditation\Actions\SubmitAccreditationEvidence;
use App\Domain\Accreditation\Models\AccreditationEvidenceEvent;
use App\Domain\Accreditation\Models\AccreditationEvidenceItem;
use App\Domain\Accreditation\Support\AccreditationCatalog;
use App\Domain\Accreditation\Support\AccreditationEvidenceDocuments;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class AccreditationEvidenceController extends Controller
{
    public function catalog(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('accreditation.evidence.read');

        return response()->json([
            'data' => [
                'type' => 'accreditation_catalogs',
                'id' => 'starter-frameworks',
                'attributes' => [
                    'frameworks' => AccreditationCatalog::frameworks(),
                    'authority_notice' => 'Starter frameworks are configurable templates, not official regulator criteria.',
                ],
            ],
        ]);
    }

    public function artifacts(
        Request $request,
        TenantContext $tenantContext,
        AccreditationEvidenceDocuments $documents,
    ): JsonResponse {
        Gate::forUser($request->user())->authorize('accreditation.evidence.read');

        $institutionId = $tenantContext->institutionId();
        if ($institutionId === null) {
            throw ValidationException::withMessages([
                'institution' => 'An institution context is required for accreditation evidence.',
            ]);
        }

        $artifacts = $documents->available($tenantContext->tenantId(), $institutionId)
            ->map(fn (object $artifact): array => [
                'id' => (string) $artifact->id,
                'media_type' => $artifact->media_type,
                'rendered_at' => $artifact->rendered_at,
                'expires_at' => $artifact->expires_at,
            ])
            ->values();

        return response()->json(['data' => $artifacts]);
    }

    public function index(Request $request, TenantContext $tenantContext): JsonResponse
    {
        Gate::forUser($request->user())->authorize('accreditation.evidence.read');

        $input = $request->validate([
            'status' => ['sometimes', Rule::in(['submitted', 'accepted', 'revision_required', 'rejected'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $institutionId = $tenantContext->institutionId();
        if ($institutionId === null) {
            throw ValidationException::withMessages([
                'institution' => 'An institution context is required for accreditation evidence.',
            ]);
        }

        $query = AccreditationEvidenceItem::query()
            ->where('institution_id', $institutionId)
            ->when($tenantContext->campusId() !== null, function ($builder) use ($tenantContext): void {
                $builder->where(function ($scope) use ($tenantContext): void {
                    $scope->whereNull('campus_id')
                        ->orWhere('campus_id', $tenantContext->campusId());
                });
            })
            ->when(isset($input['status']), fn ($builder) => $builder->where('status', $input['status']))
            ->orderByDesc('submitted_at');

        $items = $query->paginate((int) ($input['per_page'] ?? 25));

        return response()->json([
            'data' => $items->getCollection()->map(fn (AccreditationEvidenceItem $item): array => $this->itemDocument($item))->values(),
            'meta' => [
                'page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
                'last_page' => $items->lastPage(),
            ],
        ]);
    }

    public function store(
        \App\Http\Requests\SubmitAccreditationEvidenceRequest $request,
        SubmitAccreditationEvidence $action,
    ): JsonResponse {
        $result = $action->handle($request->user(), $request->validated());

        return response()->json([
            'data' => $this->itemDocument($result['data']),
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function review(
        \App\Http\Requests\ReviewAccreditationEvidenceRequest $request,
        string $evidence,
        ReviewAccreditationEvidence $action,
    ): JsonResponse {
        $result = $action->handle($request->user(), $evidence, $request->validated());

        return response()->json([
            'data' => $this->itemDocument($result['data']),
            'meta' => ['replayed' => $result['replayed']],
        ], Response::HTTP_OK);
    }

    public function resubmit(
        \App\Http\Requests\ResubmitAccreditationEvidenceRequest $request,
        string $evidence,
        ResubmitAccreditationEvidence $action,
    ): JsonResponse {
        $result = $action->handle($request->user(), $evidence, $request->validated());

        return response()->json([
            'data' => $this->itemDocument($result['data']),
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function history(Request $request, string $evidence, TenantContext $tenantContext): JsonResponse
    {
        Gate::forUser($request->user())->authorize('accreditation.evidence.read');

        $institutionId = $tenantContext->institutionId();
        if ($institutionId === null) {
            throw ValidationException::withMessages([
                'institution' => 'An institution context is required for accreditation evidence.',
            ]);
        }

        $item = AccreditationEvidenceItem::query()
            ->whereKey($evidence)
            ->where('institution_id', $institutionId)
            ->firstOrFail();

        $events = AccreditationEvidenceEvent::query()
            ->where('evidence_item_id', $item->getKey())
            ->orderBy('occurred_at')
            ->get()
            ->map(fn (AccreditationEvidenceEvent $event): array => [
                'id' => (string) $event->getKey(),
                'event_code' => $event->event_code,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'revision' => $event->revision,
                'comment' => $event->comment,
                'occurred_at' => $event->occurred_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['data' => $events]);
    }

    private function itemDocument(AccreditationEvidenceItem $item): array
    {
        return [
            'type' => 'accreditation_evidence_items',
            'id' => (string) $item->getKey(),
            'attributes' => [
                'framework_code' => $item->framework_code,
                'framework_label' => AccreditationCatalog::frameworkLabel($item->framework_code),
                'standard_code' => $item->standard_code,
                'standard_label' => AccreditationCatalog::standardLabel($item->framework_code, $item->standard_code),
                'title' => $item->title,
                'summary' => $item->summary,
                'document_artifact_id' => (string) $item->document_artifact_id,
                'revision' => $item->revision,
                'status' => $item->status,
                'submitted_at' => $item->submitted_at?->toIso8601String(),
                'reviewed_at' => $item->reviewed_at?->toIso8601String(),
                'review_code' => $item->review_code,
                'review_comment' => $item->review_comment,
            ],
        ];
    }
}
