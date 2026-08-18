<?php

namespace App\Http\Controllers\Api\V1\Sis;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Actions\DecideStudentDuplicateReview;
use App\Domain\Sis\Actions\DecideStudentHouseholdTransfer;
use App\Domain\Sis\Actions\RequestStudentDuplicateReview;
use App\Domain\Sis\Actions\RequestStudentHouseholdTransfer;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\StudentDuplicateCase;
use App\Domain\Sis\Models\StudentHouseholdTransferRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideStudentDuplicateReviewRequest;
use App\Http\Requests\DecideStudentHouseholdTransferRequest;
use App\Http\Requests\RequestStudentDuplicateReviewRequest;
use App\Http\Requests\RequestStudentHouseholdTransferRequest;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class StudentGovernanceController extends Controller
{
    public function households(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('sis.students.read');
        $validated = validator($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $query = Household::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->where('status', 'active')
            ->with(['guardians' => fn ($query) => $query->where('status', 'active')->orderBy('given_name')]);
        if (isset($validated['q'])) {
            $search = trim((string) $validated['q']);
            $query->where(fn ($query) => $query
                ->where('household_number', 'ilike', "%{$search}%")
                ->orWhere('display_name', 'ilike', "%{$search}%"));
        }
        $page = $query->orderBy('display_name')->paginate((int) ($validated['per_page'] ?? 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Household $household): array => [
                'type' => 'households',
                'id' => $household->getKey(),
                'attributes' => [
                    'number' => (string) $household->household_number,
                    'name' => (string) $household->display_name,
                    'profile_version' => (int) $household->profile_version,
                    'primary_language' => $household->primary_language === null ? null : (string) $household->primary_language,
                    'guardians' => $household->guardians->map(fn (Guardian $guardian): array => [
                        'id' => $guardian->getKey(),
                        'name' => trim((string) $guardian->given_name.' '.($guardian->family_name ?? '')),
                        'profile_version' => (int) $guardian->profile_version,
                    ])->values(),
                ],
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function householdTransfers(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('sis.students.read');
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'approved', 'rejected'], true), Response::HTTP_UNPROCESSABLE_ENTITY);
        $records = StudentHouseholdTransferRequest::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->where('status', $status)
            ->latest('requested_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $records->map($this->householdTransferResource(...))->values()]);
    }

    public function requestHouseholdTransfer(
        RequestStudentHouseholdTransferRequest $request,
        string $student,
        RequestStudentHouseholdTransfer $action,
    ): JsonResponse {
        $idempotencyKey = $this->idempotencyKey($request);
        $result = $action->handle($request->user(), $student, $request->validated(), $idempotencyKey);

        return response()->json(['data' => $this->householdTransferResource($result['request'])], $result['replayed'] ? 200 : 201);
    }

    public function decideHouseholdTransfer(
        DecideStudentHouseholdTransferRequest $request,
        StudentHouseholdTransferRequest $transfer,
        DecideStudentHouseholdTransfer $action,
    ): JsonResponse {
        $record = $action->handle($request->user(), $transfer, $request->string('decision')->toString(), $request->input('decision_reason'));

        return response()->json(['data' => $this->householdTransferResource($record)]);
    }

    public function duplicateCases(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('sis.students.read');
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'canonicalized', 'not_duplicate'], true), Response::HTTP_UNPROCESSABLE_ENTITY);
        $records = StudentDuplicateCase::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->where('status', $status)
            ->latest('requested_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $records->map($this->duplicateCaseResource(...))->values()]);
    }

    public function requestDuplicateReview(
        RequestStudentDuplicateReviewRequest $request,
        RequestStudentDuplicateReview $action,
    ): JsonResponse {
        $result = $action->handle($request->user(), $request->validated(), $this->idempotencyKey($request));

        return response()->json(['data' => $this->duplicateCaseResource($result['case'])], $result['replayed'] ? 200 : 201);
    }

    public function decideDuplicateReview(
        DecideStudentDuplicateReviewRequest $request,
        StudentDuplicateCase $case,
        DecideStudentDuplicateReview $action,
    ): JsonResponse {
        $record = $action->handle($request->user(), $case, $request->string('decision')->toString(), $request->input('decision_reason'));

        return response()->json(['data' => $this->duplicateCaseResource($record)]);
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && strlen($key) >= 16 && strlen($key) <= 180, Response::HTTP_BAD_REQUEST, 'A valid Idempotency-Key header is required.');

        return $key;
    }

    /** @return array<string, mixed> */
    private function householdTransferResource(StudentHouseholdTransferRequest $record): array
    {
        return [
            'type' => 'student_household_transfers', 'id' => $record->getKey(),
            'attributes' => [
                'student_id' => $record->student_id, 'source_household_id' => $record->source_household_id,
                'target_household_id' => $record->target_household_id,
                'target_primary_guardian_id' => $record->target_primary_guardian_id,
                'status' => $record->status, 'requested_at' => $this->isoString($record->requested_at),
                'decided_at' => $this->isoString($record->decided_at),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function duplicateCaseResource(StudentDuplicateCase $record): array
    {
        return [
            'type' => 'student_duplicate_cases', 'id' => $record->getKey(),
            'attributes' => [
                'canonical_student_id' => $record->canonical_student_id,
                'duplicate_student_id' => $record->duplicate_student_id,
                'matching_signals' => $record->matching_signals,
                'confidence_basis_points' => $record->confidence_basis_points,
                'status' => $record->status, 'requested_at' => $this->isoString($record->requested_at),
                'decided_at' => $this->isoString($record->decided_at),
            ],
        ];
    }

    private function isoString(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        return $value === null ? null : (string) $value;
    }
}
