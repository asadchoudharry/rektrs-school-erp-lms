<?php

namespace App\Http\Controllers\Api\V1\Learning;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\QuestionBankAssembly;
use App\Domain\Learning\Models\QuestionBankBlueprint;
use App\Domain\Learning\Models\QuestionBankItem;
use App\Domain\Learning\Models\QuestionBankItemResult;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class QuestionBankController extends Controller
{
    private function institution(): string
    {
        $context = app(TenantContext::class);
        $id = $context->institutionId();
        abort_unless(is_string($id) && Str::isUuid($id) && DB::table('institutions')
            ->where('tenant_id', $context->tenantId())->where('id', $id)->exists(), 403);

        return $id;
    }

    /** @return Builder<QuestionBankItem>|Builder<QuestionBankBlueprint>|Builder<QuestionBankAssembly>|Builder<QuestionBankItemResult> */
    private function records(string $register, string $institution): Builder
    {
        $query = match ($register) {
            'items' => QuestionBankItem::query(),
            'blueprints' => QuestionBankBlueprint::query(),
            'assemblies' => QuestionBankAssembly::query(),
            'item-results' => QuestionBankItemResult::query(),
            default => abort(404),
        };

        return $query->where('institution_id', $institution);
    }

    public function index(Request $request, string $register): JsonResponse
    {
        Gate::authorize('question_bank.read');
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $page = $this->records($register, $this->institution())->orderBy('id')
            ->paginate((int) ($input['per_page'] ?? 25), ['*'], 'page', (int) ($input['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage()]]);
    }

    public function review(Request $request, string $item): JsonResponse
    {
        Gate::authorize('question_bank.review');
        $record = $this->records('items', $this->institution())->whereKey($item)->firstOrFail();
        abort_unless($record->getAttribute('status') === 'in_review'
            && (string) $record->getAttribute('created_by') !== (string) $request->user()?->getAuthIdentifier(), 403);

        return response()->json(['data' => [
            'id' => $record->getKey(),
            'correct_index' => (int) $record->getAttribute('correct_index'),
        ]])->header('Cache-Control', 'no-store');
    }

    public function quizOptions(): JsonResponse
    {
        Gate::authorize('question_bank.assemble');
        $institution = $this->institution();
        $tenant = app(TenantContext::class)->tenantId();
        $rows = DB::table('lms_quizzes as quizzes')
            ->join('lms_courses as courses', 'courses.id', '=', 'quizzes.lms_course_id')
            ->where('quizzes.tenant_id', $tenant)->where('courses.tenant_id', $tenant)
            ->where('courses.institution_id', $institution)->where('quizzes.status', 'draft')
            ->whereNotIn('quizzes.id', $this->records('assemblies', $institution)->select('quiz_id'))
            ->select('quizzes.id', 'quizzes.title', 'courses.title as course_title')
            ->orderBy('courses.title')->orderBy('quizzes.title')->orderBy('quizzes.id')
            ->paginate(50);

        return response()->json(['data' => $rows->items(), 'meta' => [
            'total' => $rows->total(), 'page' => $rows->currentPage(), 'per_page' => $rows->perPage(),
        ]]);
    }

    public function store(Request $request, string $register): JsonResponse
    {
        Gate::authorize(match ($register) {
            'items', 'blueprints' => 'question_bank.author',
            'assemblies' => 'question_bank.assemble',
            'item-results' => 'question_bank.results.record',
            default => abort(404),
        });
        $institution = $this->institution();
        $tenant = app(TenantContext::class)->tenantId();
        $actor = (string) $request->user()?->getAuthIdentifier();
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || strlen($key) < 8 || strlen($key) > 128) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'A key of 8 to 128 characters is required.']);
        }
        $rules = match ($register) {
            'items' => [
                'title' => ['required', 'string', 'max:180'],
                'prompt' => ['required', 'string', 'max:10000'],
                'options' => ['required', 'array', 'list', 'min:2', 'max:8'],
                'options.*' => ['required', 'string', 'distinct', 'max:1000'],
                'correct_index' => ['required', 'integer', 'min:0'],
                'difficulty' => ['required', 'in:easy,medium,hard'],
            ],
            'blueprints' => [
                'title' => ['required', 'string', 'max:180'],
                'quotas' => ['required', 'array:easy,medium,hard'],
                'quotas.easy' => ['required', 'integer', 'min:0', 'max:100'],
                'quotas.medium' => ['required', 'integer', 'min:0', 'max:100'],
                'quotas.hard' => ['required', 'integer', 'min:0', 'max:100'],
            ],
            'assemblies' => ['blueprint_id' => ['required', 'uuid'], 'quiz_id' => ['required', 'uuid']],
            default => ['assembly_id' => ['required', 'uuid'], 'attempt_id' => ['required', 'uuid'], 'item_id' => ['required', 'uuid'], 'selected_index' => ['required', 'integer', 'min:0']],
        };
        $input = $request->validate($rules);
        if ($register === 'items' && (int) $input['correct_index'] >= count($input['options'])) {
            throw ValidationException::withMessages(['correct_index' => 'Select an existing answer.']);
        }
        if ($register === 'blueprints') {
            ksort($input['quotas']);
            $total = array_sum($input['quotas']);
            if ($total < 1 || $total > 100) {
                throw ValidationException::withMessages(['quotas' => 'Select between 1 and 100 items.']);
            }
        }
        ksort($input);
        $keyHash = hash('sha256', $key);
        $checksum = hash('sha256', json_encode([$tenant, $institution, $actor, $register, $input], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($register, $institution, $tenant, $actor, $keyHash, $checksum, $input): JsonResponse {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["question-bank:{$tenant}:{$institution}"]);
            $query = $this->records($register, $institution);
            $existing = (clone $query)->where('request_key', $keyHash)->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->getAttribute('request_checksum'), $checksum)) {
                    throw ValidationException::withMessages(['Idempotency-Key' => 'The key was used for a different request.']);
                }

                return response()->json(['data' => $existing, 'meta' => ['replayed' => true]]);
            }

            if ($register === 'items') {
                $input['status'] = 'draft';
                $input['created_by'] = $actor;
            }
            if ($register === 'assemblies') {
                $input = $this->assemble($institution, $tenant, $input);
            }
            if ($register === 'item-results') {
                $assembly = $this->records('assemblies', $institution)->whereKey($input['assembly_id'])->first();
                if ($assembly === null || ! in_array($input['item_id'], (array) $assembly->getAttribute('item_ids'), true)) {
                    throw ValidationException::withMessages(['item_id' => 'Select an item in this assembly.']);
                }
                $item = $this->records('items', $institution)->whereKey($input['item_id'])->first();
                if ($item === null || (int) $input['selected_index'] >= count((array) $item->getAttribute('options'))) {
                    throw ValidationException::withMessages(['selected_index' => 'Select an available answer option.']);
                }
                $input['correct'] = (int) $input['selected_index'] === (int) $item->getAttribute('correct_index');
                unset($input['selected_index']);
                $input['quiz_id'] = $assembly->getAttribute('quiz_id');
                $input['source'] = 'unverified';
                $attempt = DB::table('lms_quiz_attempts')->where('tenant_id', $tenant)->where('id', $input['attempt_id'])
                    ->where('lms_quiz_id', $input['quiz_id'])->where('status', 'submitted')->first();
                if ($attempt === null) {
                    throw ValidationException::withMessages(['attempt_id' => 'Select a submitted attempt for this quiz.']);
                }
                if ((clone $query)->where('attempt_id', $input['attempt_id'])->where('item_id', $input['item_id'])->exists()) {
                    throw ValidationException::withMessages(['item_id' => 'Item evidence already exists.']);
                }
            }

            $record = $query->create([...$input, 'institution_id' => $institution, 'request_key' => $keyHash, 'request_checksum' => $checksum]);
            $this->audit($tenant, $actor, 'question_bank.'.$register.'.created', $record, $checksum);

            return response()->json(['data' => $record, 'meta' => ['replayed' => false]], 201);
        }, attempts: 3);
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function assemble(string $institution, string $tenant, array $input): array
    {
        $blueprint = $this->records('blueprints', $institution)->whereKey($input['blueprint_id'])->first();
        if ($blueprint === null) {
            throw ValidationException::withMessages(['blueprint_id' => 'Select an available blueprint.']);
        }
        $quiz = DB::table('lms_quizzes')->join('lms_courses', 'lms_courses.id', '=', 'lms_quizzes.lms_course_id')
            ->where('lms_quizzes.tenant_id', $tenant)->where('lms_courses.tenant_id', $tenant)
            ->where('lms_courses.institution_id', $institution)->where('lms_quizzes.id', $input['quiz_id'])
            ->where('lms_quizzes.status', 'draft')->select('lms_quizzes.id')->lockForUpdate()->first();
        if ($quiz === null || $this->records('assemblies', $institution)->where('quiz_id', $input['quiz_id'])->exists()) {
            throw ValidationException::withMessages(['quiz_id' => 'Select an unassembled draft quiz.']);
        }
        $ids = [];
        foreach ((array) $blueprint->getAttribute('quotas') as $difficulty => $count) {
            $selected = $this->records('items', $institution)->where('status', 'approved')->where('difficulty', $difficulty)
                ->orderBy('id')->limit((int) $count)->pluck('id')->all();
            if (count($selected) !== (int) $count) {
                throw ValidationException::withMessages(['blueprint_id' => 'Insufficient approved items for a blueprint quota.']);
            }
            array_push($ids, ...$selected);
        }
        $checksum = hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
        DB::table('lms_quizzes')->where('tenant_id', $tenant)->where('id', $input['quiz_id'])->update(['question_bank_checksum' => $checksum, 'updated_at' => now()]);

        return [...$input, 'item_ids' => $ids, 'content_checksum' => $checksum];
    }

    public function transition(Request $request, string $item): JsonResponse
    {
        $input = $request->validate(['status' => ['required', 'in:in_review,approved,retired']]);
        $next = (string) $input['status'];
        Gate::authorize($next === 'in_review' ? 'question_bank.author' : 'question_bank.review');
        $institution = $this->institution();
        $tenant = app(TenantContext::class)->tenantId();
        $actor = (string) $request->user()?->getAuthIdentifier();

        return DB::transaction(function () use ($item, $next, $institution, $tenant, $actor): JsonResponse {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["question-bank:{$tenant}:{$institution}"]);
            $record = $this->records('items', $institution)->whereKey($item)->lockForUpdate()->firstOrFail();
            $current = (string) $record->getAttribute('status');
            if ($current === $next) {
                return response()->json(['data' => $record, 'meta' => ['replayed' => true]]);
            }
            if (! in_array([$current, $next], [['draft', 'in_review'], ['in_review', 'approved'], ['approved', 'retired']], true)
                || ($next === 'approved' && (string) $record->getAttribute('created_by') === $actor)) {
                throw ValidationException::withMessages(['status' => 'Invalid lifecycle transition or self-approval.']);
            }
            $record->update(['status' => $next]);
            $this->audit($tenant, $actor, 'question_bank.item.'.$next, $record, hash('sha256', $current.':'.$next));

            return response()->json(['data' => $record, 'meta' => ['replayed' => false]]);
        }, attempts: 3);
    }

    public function analysis(string $assembly): JsonResponse
    {
        Gate::authorize('question_bank.analysis.read');
        $institution = $this->institution();
        $record = $this->records('assemblies', $institution)->whereKey($assembly)->firstOrFail();
        $ids = (array) $record->getAttribute('item_ids');
        $items = QuestionBankItem::query()->where('institution_id', $institution)->whereIn('id', $ids)->get()->keyBy('id');
        $groups = DB::table('question_bank_item_results')
            ->where('tenant_id', app(TenantContext::class)->tenantId())
            ->where('institution_id', $institution)
            ->where('assembly_id', $assembly)
            ->whereIn('item_id', $ids)
            ->select('item_id', 'selected_index')
            ->selectRaw("COUNT(*) FILTER (WHERE source = 'unverified') AS unverified_count")
            ->selectRaw("COUNT(*) FILTER (WHERE source = 'server_scored') AS observed_count")
            ->selectRaw("COUNT(*) FILTER (WHERE source = 'server_scored' AND correct) AS correct_count")
            ->groupBy('item_id', 'selected_index')
            ->get()
            ->groupBy('item_id');

        $rows = [];
        foreach ($ids as $id) {
            $item = $items->get($id);
            abort_if($item === null, 404);
            $optionCounts = array_fill(0, count((array) $item->getAttribute('options')), 0);
            $count = 0;
            $correct = 0;
            $unverified = 0;
            $selectionCount = 0;
            foreach ($groups->get($id, collect()) as $group) {
                $observed = (int) $group->observed_count;
                $count += $observed;
                $correct += (int) $group->correct_count;
                $unverified += (int) $group->unverified_count;
                if ($group->selected_index !== null) {
                    $index = (int) $group->selected_index;
                    $selectionCount += $observed;
                    if (array_key_exists($index, $optionCounts)) {
                        $optionCounts[$index] += $observed;
                    }
                }
            }
            $options = [];
            foreach ($optionCounts as $index => $frequency) {
                $options[] = ['selected_index' => $index, 'count' => $frequency];
            }
            $rows[] = [
                'item_id' => $id,
                'observed_count' => $count,
                'correct_count' => $correct,
                'facility_basis_points' => $count === 0 ? null : (int) round(10000 * $correct / $count),
                'unverified_count' => $unverified,
                'selection_observed_count' => $selectionCount,
                'selection_unavailable_count' => $count - $selectionCount,
                'option_counts' => $options,
            ];
        }

        return response()->json(['data' => $rows, 'meta' => ['source' => 'server_scored_item_evidence', 'aggregate_quiz_scores_used' => false]]);
    }

    private function audit(string $tenant, string $actor, string $action, Model $record, string $checksum): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenant,
            'actor_id' => $actor,
            'action' => $action,
            'aggregate_type' => 'question_bank',
            'aggregate_id' => $record->getKey(),
            'metadata' => ['request_checksum' => $checksum],
            'occurred_at' => now(),
        ]);
    }
}
