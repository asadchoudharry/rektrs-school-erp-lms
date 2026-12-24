<?php

use App\Domain\Accreditation\Support\AccreditationCatalog;

it('exposes the six supported starter quality framework packs', function (): void {
    $frameworks = AccreditationCatalog::frameworks();
    $codes = array_column($frameworks, 'code');

    expect($frameworks)->toHaveCount(6)
        ->and($codes)->toBe(AccreditationCatalog::frameworkCodes())
        ->and($codes)->toContain(
            'school_quality',
            'early_years_quality',
            'higher_education_quality',
            'training_provider_quality',
            'corporate_learning_quality',
            'vocational_quality',
        );
});

it('provides a unique selectable standard catalogue for every framework', function (): void {
    $frameworks = AccreditationCatalog::frameworks();
    $allCodes = AccreditationCatalog::standardCodes();

    expect($allCodes)->not->toBeEmpty()
        ->and(array_unique($allCodes))->toHaveCount(count($allCodes));

    foreach ($frameworks as $framework) {
        expect($framework['label'])->not->toBeEmpty()
            ->and($framework['description'])->not->toBeEmpty()
            ->and($framework['standards'])->not->toBeEmpty();

        $frameworkCodes = array_column($framework['standards'], 'code');

        expect(array_unique($frameworkCodes))->toHaveCount(count($frameworkCodes));

        foreach ($frameworkCodes as $standardCode) {
            expect($allCodes)->toContain($standardCode)
                ->and(AccreditationCatalog::hasStandard($framework['code'], $standardCode))->toBeTrue();
        }
    }
});

it('rejects a standard selected from a different framework', function (): void {
    expect(AccreditationCatalog::hasStandard('school_quality', 'practical_competence'))->toBeFalse()
        ->and(AccreditationCatalog::hasStandard('higher_education_quality', 'child_safeguarding'))->toBeFalse()
        ->and(AccreditationCatalog::hasStandard('unknown_framework', 'governance_leadership'))->toBeFalse();
});

it('returns stable labels and safe fallbacks for unknown catalogue keys', function (): void {
    expect(AccreditationCatalog::frameworkLabel('school_quality'))->toBe('School Quality Assurance')
        ->and(AccreditationCatalog::standardLabel('school_quality', 'governance_leadership'))->toBe('Governance and leadership')
        ->and(AccreditationCatalog::frameworkLabel('unknown_framework'))->toBe('unknown_framework')
        ->and(AccreditationCatalog::standardLabel('school_quality', 'unknown_standard'))->toBe('unknown_standard');
});
