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
