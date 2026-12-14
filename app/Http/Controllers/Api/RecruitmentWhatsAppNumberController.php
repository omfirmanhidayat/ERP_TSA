<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ChecksRecruitmentKey;
use App\Http\Controllers\Controller;
use App\Services\Branding;
use App\Services\WhatsAppNumbers;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * "Nomor WhatsApp" in the recruitment dashboard: the active number and its saved backups, linking a new number by
 * QR code, and switching numbers when one is blocked.
 */
class RecruitmentWhatsAppNumberController extends Controller
{
    use ChecksRecruitmentKey;

    public function index(Request $request, Branding $brand, WhatsAppNumbers $numbers): JsonResponse
    {
        return $this->run($request, $brand, fn (): array => $numbers->overview());
    }

    public function store(Request $request, Branding $brand, WhatsAppNumbers $numbers): JsonResponse
    {
        return $this->run($request, $brand, function () use ($numbers, $request): array {
            $id = $numbers->add();
            Log::info('Recruitment WhatsApp: a new number is being linked.', ['session' => $id, 'by' => $this->who($request)]);

            return ['message' => 'Nomor baru disiapkan. Pindai kode QR dengan WhatsApp di HP nomor baru.'] + $numbers->overview();
        }, 201);
    }

    public function activate(Request $request, Branding $brand, WhatsAppNumbers $numbers, string $session): JsonResponse
    {
        return $this->run($request, $brand, function () use ($numbers, $request, $session): array {
            $numbers->activate($session);
            Log::info('Recruitment WhatsApp: number switched.', ['session' => $session, 'by' => $this->who($request)]);

            return ['message' => 'Nomor diaktifkan. Tunggu sampai statusnya Terhubung.'] + $numbers->overview();
        });
    }

    public function destroy(Request $request, Branding $brand, WhatsAppNumbers $numbers, string $session): JsonResponse
    {
        return $this->run($request, $brand, function () use ($numbers, $request, $session): array {
            $numbers->remove($session);
            Log::info('Recruitment WhatsApp: number removed.', ['session' => $session, 'by' => $this->who($request)]);

            return ['message' => 'Nomor dihapus.'] + $numbers->overview();
        });
    }

    /** @param  Closure(): array<string, mixed>  $action */
    private function run(Request $request, Branding $brand, Closure $action, int $status = 200): JsonResponse
    {
        if ($refused = $this->refuse($request, $brand)) {
            return $refused;
        }
        try {
            return response()->json(['ok' => true] + $action(), $status);
        } catch (RuntimeException $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 502);
        }
    }

    private function who(Request $request): string
    {
        return mb_substr(trim((string) $request->input('by', '')), 0, 60) ?: 'HRD';
    }
}
