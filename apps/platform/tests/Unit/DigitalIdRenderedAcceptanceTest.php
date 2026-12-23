<?php

use App\Domain\Documents\DigitalIdPdfRenderer;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

function digitalIdAcceptanceQrPayload(): string
{
    return 'rektrs-id:v1:'.hash('sha256', random_bytes(32));
}

it('rasterizes a neutral card at the exact 340x500 canvas', function (): void {
    $pdf = (new DigitalIdPdfRenderer)->render(
        'Sample',
        '',
        'student',
        now()->toDateString(),
        digitalIdAcceptanceQrPayload(),
        'preskool-blue',
        '',
        '',
    );
    $directory = storage_path('framework/testing/digital-id-visual-'.bin2hex(random_bytes(8)));
    File::ensureDirectoryExists($directory);

    try {
        $pdfPath = $directory.'/generated.pdf';
        $pngPrefix = $directory.'/generated';
        file_put_contents($pdfPath, $pdf);

        (new Process(['pdftoppm', '-f', '1', '-singlefile', '-r', '72', '-png', $pdfPath, $pngPrefix]))->mustRun();
        $dimensions = new Process(['identify', '-format', '%wx%h', $pngPrefix.'.png']);
        $dimensions->mustRun();

        expect(trim($dimensions->getOutput()))->toBe('340x500')
            ->and($pdf)->toContain('/MediaBox [0 0 340 500]')
            ->and($pdf)->toContain('Sample');
    } finally {
        File::deleteDirectory($directory);
    }
});

it('independently decodes a runtime-generated QR from the rasterized PDF', function (): void {
    $payload = digitalIdAcceptanceQrPayload();
    $pdf = (new DigitalIdPdfRenderer)->render(
        'Sample',
        '',
        'student',
        now()->toDateString(),
        $payload,
    );
    $directory = storage_path('framework/testing/digital-id-qr-'.bin2hex(random_bytes(8)));
    File::ensureDirectoryExists($directory);

    try {
        $pdfPath = $directory.'/card.pdf';
        file_put_contents($pdfPath, $pdf);

        (new Process(['pdftoppm', '-f', '1', '-singlefile', '-r', '144', '-png', $pdfPath, $directory.'/card']))->mustRun();
        $decode = new Process(['zbarimg', '--quiet', '--raw', $directory.'/card.png']);
        $decode->mustRun();

        expect(trim($decode->getOutput()))->toBe($payload);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('ships the print stylesheet in the production Vite manifest and exposes PDF download only', function (): void {
    $css = file_get_contents(resource_path('css/digital-id-print.css'));
    $view = file_get_contents(resource_path('views/digital-id/print.blade.php'));

    expect($css)->toContain('@page')
        ->and($css)->toContain('size: 340px 500px')
        ->and($css)->toContain('margin: 0')
        ->and($css)->toContain('width: 340px !important')
        ->and($css)->toContain('height: 500px !important')
        ->and($css)->toContain('display: none !important')
        ->and($view)->toContain('digital-id-pdf')
        ->and($view)->toContain('application/pdf')
        ->and($view)->toContain('Download PDF')
        ->and($view)->not->toContain('contentWindow.print()');

    $manifestPath = public_path('build/manifest.json');
    expect(file_exists($manifestPath))->toBeTrue();

    $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    expect($manifest)->toHaveKey('resources/css/digital-id-print.css')
        ->and(is_file(public_path('build/'.$manifest['resources/css/digital-id-print.css']['file'])))->toBeTrue();
});
