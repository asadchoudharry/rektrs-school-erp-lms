<?php

test('pilot acceptance profile excludes mobile but requires the remaining external gates', function (): void {
    $path = dirname(__DIR__).'/Fixtures/acceptance-pilot.json';
    $contents = file_get_contents($path);
    expect($contents)->toBeString();
    $profile = json_decode((string) $contents, true, 512, JSON_THROW_ON_ERROR);

    expect($profile['profile'])->toBe('pilot')
        ->and(array_column($profile['gates'], 'id'))->toBe(['G01', 'G02', 'G03', 'G04', 'G05', 'G06', 'G07'])
        ->and(array_column($profile['gates'], 'required'))->toBe([true, true, true, false, true, true, true])
        ->and($profile['journeys'])->toHaveCount(26)
        ->and(array_unique(array_column($profile['journeys'], 'id')))->toHaveCount(26);
});

test('every pilot journey maps to native or provider evidence and authenticated UAT', function (): void {
    $contents = file_get_contents(dirname(__DIR__).'/Fixtures/acceptance-pilot.json');
    expect($contents)->toBeString();
    $profile = json_decode((string) $contents, true, 512, JSON_THROW_ON_ERROR);

    foreach ($profile['journeys'] as $journey) {
        expect($journey['actor'])->not->toBeEmpty()
            ->and($journey['gates'])->toBe([
                in_array($journey['id'], ['J23', 'J24'], true) ? 'G03' : 'G02',
                'G07',
            ]);
    }

    foreach ($profile['gates'] as $gate) {
        if (in_array($gate['id'], ['G02', 'G03', 'G05', 'G06', 'G07'], true)) {
            expect($gate['checks'])->not->toBeEmpty()
                ->and(array_unique($gate['checks']))->toBe($gate['checks']);
        }
    }
});
