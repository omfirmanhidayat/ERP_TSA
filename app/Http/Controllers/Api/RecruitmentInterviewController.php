<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecruitmentInterview;
use App\Services\Branding;
use App\Services\WhatsAppGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Interview invitations the recruitment web app sends to applicants over WhatsApp. The app sends the same key as
 * for "Calon karyawan"; the applicant's YES or NO arrives later through WhatsAppWebhookController.
 */
class RecruitmentInterviewController extends Controller
{
    /** Invitations sent to one applicant, newest first. */
    public function index(Request $request, Branding $brand): JsonResponse
    {
        if ($refused = $this->refuse($request, $brand)) {
            return $refused;
        }
        $applicationId = $request->validate(['application_id' => ['required', 'string', 'max:40']])['application_id'];

        return response()->json([
            'ok' => true,
            'invitations' => RecruitmentInterview::where('application_id', $applicationId)->latest('id')->limit(20)->get()
                ->map(fn (RecruitmentInterview $invitation): array => $invitation->toApi()),
        ]);
    }

    public function store(Request $request, Branding $brand, WhatsAppGateway $whatsApp): JsonResponse
    {
        if ($refused = $this->refuse($request, $brand)) {
            return $refused;
        }
        $data = $request->validate([
            'application_id' => ['required', 'string', 'max:40'],
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'vacancy' => ['nullable', 'string', 'max:255'],
            'stage' => ['required', 'string', 'max:40'],
            'scheduled_at' => ['required', 'date_format:Y-m-d H:i', 'after:now'],
            'location' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'invited_by' => ['nullable', 'string', 'max:60'],
        ], [
            'scheduled_at.after' => 'Jadwal interview harus setelah waktu sekarang.',
        ]);

        $number = WhatsAppGateway::number($data['phone']);
        if (! $number) {
            return response()->json(['ok' => false, 'message' => 'Nomor HP pelamar tidak bisa dipakai untuk WhatsApp.'], 422);
        }
        if (! $whatsApp->isConfigured()) {
            return response()->json(['ok' => false, 'message' => 'WhatsApp belum diatur di server ERP.'], 503);
        }

        $invitation = new RecruitmentInterview($data + ['wa_number' => $number, 'status' => 'sending', 'message' => '']);
        $invitation->message = $invitation->invitationText($brand->company());
        $invitation->save();

        try {
            $invitation->wa_message_id = $whatsApp->sendText($number, $invitation->message);
            $invitation->status = 'sent';
        } catch (RuntimeException $exception) {
            $invitation->status = 'failed';
            $invitation->error = $exception->getMessage();
        }
        $invitation->save();

        if ($invitation->status === 'failed') {
            return response()->json(['ok' => false, 'message' => $invitation->error, 'invitation' => $invitation->toApi()], 502);
        }

        RecruitmentInterview::where('application_id', $invitation->application_id)->whereKeyNot($invitation->id)
            ->whereIn('status', RecruitmentInterview::ANSWERABLE)->update(['status' => 'superseded']);

        return response()->json(['ok' => true, 'message' => 'Undangan terkirim lewat WhatsApp.', 'invitation' => $invitation->toApi()], 201);
    }

    private function refuse(Request $request, Branding $brand): ?JsonResponse
    {
        $hash = $brand->get('recruitment_token_hash');
        $token = (string) $request->bearerToken();

        return $hash && $token !== '' && hash_equals($hash, hash('sha256', $token))
            ? null
            : response()->json(['ok' => false, 'message' => 'Kunci integrasi rekrutmen salah atau belum dibuat di HRIS.'], 401);
    }
}
