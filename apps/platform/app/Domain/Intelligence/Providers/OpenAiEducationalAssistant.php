<?php

namespace App\Domain\Intelligence\Providers;

use App\Domain\Intelligence\Contracts\EducationalAiProvider;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class OpenAiEducationalAssistant implements EducationalAiProvider
{
    public function generateSupportInsight(array $input): array
    {
        $apiKey = config('services.openai.api_key');
        if (! is_string($apiKey) || $apiKey === '') {
            throw new RuntimeException('OPENAI_API_KEY is not configured.');
        }

        $moderation = $this->client($apiKey)
            ->post('/moderations', [
                'model' => config('services.openai.moderation_model', 'omni-moderation-latest'),
                'input' => $input['question'],
            ])
            ->throw()
            ->json();

        if ((bool) data_get($moderation, 'results.0.flagged', false)) {
            return [
                'status' => 'blocked',
                'model' => (string) config('services.openai.model', 'gpt-5.6'),
                'moderation_outcome' => 'flagged',
                'provider_request_id_hash' => null,
                'response' => null,
                'refusal_reason_code' => 'safeguarding_review_required',
            ];
        }

        $model = (string) config('services.openai.model', 'gpt-5.6');
        $providerResponse = $this->client($apiKey)
            ->post('/responses', [
                'model' => $model,
                'store' => false,
                'max_output_tokens' => 900,
                'input' => [
                    [
                        'role' => 'system',
                        'content' => implode(' ', [
                            'You are a supervised education analytics assistant serving users under 18.',
                            "Respond in locale {$input['locale']} for an authorized {$input['role']}.",
                            'Use only supplied aggregate context and evidence references.',
                            'Never infer identity or protected attributes.',
                            'Never make a final grading, discipline, admission, health, safeguarding or financial decision.',
                            'Suggest only low-risk support actions that an authorized adult must review.',
                        ]),
                    ],
                    [
                        'role' => 'user',
                        'content' => json_encode([
                            'question' => $input['question'],
                            'aggregate_context' => $input['aggregate_context'],
                            'evidence_references' => $input['evidence_references'],
                        ], JSON_THROW_ON_ERROR),
                    ],
                ],
                'text' => [
                    'format' => [
                        'type' => 'json_schema',
                        'name' => 'school_support_insight',
                        'strict' => true,
                        'schema' => $this->outputSchema(),
                    ],
                ],
            ])
            ->throw()
            ->json();

        $outputText = $this->extractOutputText($providerResponse);
        if ($outputText === null) {
            throw new RuntimeException('OpenAI returned no structured output text.');
        }

        /** @var array<string, mixed> $structured */
        $structured = json_decode($outputText, true, flags: JSON_THROW_ON_ERROR);

        return [
            'status' => 'completed',
            'model' => $model,
            'moderation_outcome' => 'passed',
            'provider_request_id_hash' => isset($providerResponse['id'])
                ? hash('sha256', (string) $providerResponse['id'])
                : null,
            'response' => $structured,
            'refusal_reason_code' => null,
        ];
    }

    private function client(string $apiKey): PendingRequest
    {
        return Http::baseUrl((string) config('services.openai.base_url', 'https://api.openai.com/v1'))
            ->withToken($apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->retry(2, 250, throw: false);
    }

    /** @param array<string, mixed> $response */
    private function extractOutputText(array $response): ?string
    {
        if (isset($response['output_text']) && is_string($response['output_text'])) {
            return $response['output_text'];
        }

        foreach (($response['output'] ?? []) as $item) {
            foreach (($item['content'] ?? []) as $content) {
                if (($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) {
                    return $content['text'];
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function outputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['summary', 'observations', 'recommendations', 'confidence_basis', 'limitations', 'evidence_ids'],
            'properties' => [
                'summary' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 700],
                'observations' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 4,
                    'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 300],
                ],
                'recommendations' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 4,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['action', 'owner', 'rationale', 'human_review_required'],
                        'properties' => [
                            'action' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 260],
                            'owner' => ['enum' => ['teacher', 'counselor', 'school_admin', 'parent_or_guardian']],
                            'rationale' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 360],
                            'human_review_required' => ['type' => 'boolean', 'const' => true],
                        ],
                    ],
                ],
                'confidence_basis' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 320],
                'limitations' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 4,
                    'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 260],
                ],
                'evidence_ids' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 8,
                    'items' => ['type' => 'string', 'pattern' => '^[a-z0-9._:-]{4,120}$'],
                ],
            ],
        ];
    }
}
