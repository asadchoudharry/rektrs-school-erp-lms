<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Documents\DownloadDigitalId;
use App\Domain\Operations\Actions\StaffDigitalIdCards;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class StaffDigitalIdController extends Controller
{
    public function index(Request $request, StaffDigitalIdCards $cards): JsonResponse
    {
        return response()->json($cards->listing($request->user()));
    }

    public function templates(Request $request, StaffDigitalIdCards $cards): JsonResponse
    {
        return response()->json(['data' => $cards->templates($request->user())]);
    }

    public function store(Request $request, StaffDigitalIdCards $cards): JsonResponse
    {
        $input = $request->validate([
            'employee_id' => ['required', 'uuid'],
            'template_id' => ['required', 'uuid'],
            'valid_until' => ['required', 'date_format:Y-m-d'],
        ]);
        $result = $cards->issue($request->user(), $input['employee_id'], $input['template_id'], $input['valid_until'], $this->key($request));

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function releaseQr(Request $request, string $card, StaffDigitalIdCards $cards): JsonResponse
    {
        $result = $cards->releaseQr($request->user(), $card, $this->key($request));

        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    public function bulkPrint(Request $request, StaffDigitalIdCards $cards): JsonResponse
    {
        $input = $request->validate([
            'card_ids' => ['required', 'array', 'min:1', 'max:50'],
            'card_ids.*' => ['required', 'uuid', 'distinct'],
        ]);
        $result = $cards->bulkPrint($request->user(), $input['card_ids'], $this->key($request));

        return response()->json($result, $result['replayed'] ? 200 : 202);
    }

    public function verifyQr(Request $request, StaffDigitalIdCards $cards): JsonResponse
    {
        $input = $request->validate(['qr_payload' => ['required', 'string', 'max:100']]);

        return response()->json($cards->verifyQr($request->user(), $input['qr_payload']))->header('Cache-Control', 'no-store');
    }

    public function print(Request $request, string $card, StaffDigitalIdCards $cards): JsonResponse
    {
        $result = $cards->print($request->user(), $card, $this->key($request));

        return response()->json($result, $result['replayed'] ? 200 : 202);
    }

    public function printView(Request $request, string $card, string $render, DownloadDigitalId $download): View
    {
        $pdf = $download->download($request->user(), 'staff', $card, $render);

        return response()->view('digital-id.print', [
            'kind' => 'staff',
            'pdfBase64' => base64_encode($pdf),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, string $card, string $render, DownloadDigitalId $download): Response
    {
        return response($download->download($request->user(), 'staff', $card, $render), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="staff-id.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function key(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && strlen($key) >= 16 && strlen($key) <= 180, 400, 'A valid Idempotency-Key header is required.');

        return $key;
    }
}
