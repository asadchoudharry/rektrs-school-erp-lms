<?php

namespace App\Domain\Learning\Actions;

use App\Domain\Learning\Models\QuestionBankAssembly;
use App\Domain\Learning\Models\QuestionBankItem;
use Illuminate\Validation\ValidationException;

final class ScoreQuestionBankAssembly
{
    /** @return array{items: array<string, bool>, selections: array<string, int>, score_basis_points: int, response_checksum: string} */
    public function handle(QuestionBankAssembly $assembly, mixed $answers): array
    {
        $ids = (array) $assembly->getAttribute('item_ids');
        if (! is_array($answers) || ! array_is_list($answers) || $ids === [] || count($answers) !== count($ids)) {
            throw ValidationException::withMessages(['answers' => 'Submit exactly one answer per assembled item.']);
        }
        $selected = [];
        foreach ($answers as $answer) {
            if (! is_array($answer) || ! is_string($answer['item_id'] ?? null) || ! is_int($answer['selected_index'] ?? null)
                || isset($selected[$answer['item_id']]) || ! in_array($answer['item_id'], $ids, true)) {
                throw ValidationException::withMessages(['answers' => 'Answers must uniquely reference assembled items.']);
            }
            $selected[$answer['item_id']] = $answer['selected_index'];
        }
        $results = [];
        foreach ($ids as $id) {
            $item = QuestionBankItem::query()->where('institution_id', $assembly->getAttribute('institution_id'))->whereKey($id)->first();
            if ($item === null || ! isset($selected[$id]) || $selected[$id] < 0 || $selected[$id] >= count((array) $item->getAttribute('options'))) {
                throw ValidationException::withMessages(['answers' => 'An item or selected answer is unavailable.']);
            }
            $results[(string) $id] = $selected[$id] === (int) $item->getAttribute('correct_index');
        }
        ksort($selected, SORT_STRING);

        return [
            'items' => $results,
            'selections' => $selected,
            'score_basis_points' => (int) round(10000 * count(array_filter($results)) / count($results)),
            'response_checksum' => hash('sha256', json_encode([(string) $assembly->getKey(), (string) $assembly->getAttribute('content_checksum'), $selected], JSON_THROW_ON_ERROR)),
        ];
    }
}
