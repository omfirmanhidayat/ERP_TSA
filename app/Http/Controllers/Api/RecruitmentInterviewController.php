<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ChecksRecruitmentKey;
use App\Http\Controllers\Controller;
use App\Models\RecruitmentInterview;
use App\Services\Branding;
use App\Services\WhatsAppGateway;
use App\Services\WhatsAppInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Interview invitations the recruitment web app sends to applicants over WhatsApp. The app sends the same key as
 * for "Calon karyawan"; the applicant's YES or NO arrives later through WhatsAppWebhookController.
 */
class RecruitmentInterviewController extends Controller
{
    use ChecksRecruitmentKey;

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

    public function store(Request $request, Branding $brand, WhatsAppGateway $whatsApp, WhatsAppInbox $inbox): JsonResponse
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

        $sent = $inbox->send($number, $invitation->message, $data['invited_by'] ?? null, 'invitation');
        $invitation->wa_message_id = $sent->wa_message_id;
        $invitation->status = $sent->status === 'failed' ? 'failed' : 'sent';
        $invitation->error = $sent->error;
        $invitation->save();

        if ($invitation->status === 'failed') {
            return response()->json(['ok' => false, 'message' => $invitation->error, 'invitation' => $invitation->toApi()], 502);
        }

        RecruitmentInterview::where('application_id', $invitation->application_id)->whereKeyNot($invitation->id)
            ->whereIn('status', RecruitmentInterview::ANSWERABLE)->update(['status' => 'superseded']);

        return response()->json(['ok' => true, 'message' => 'Undangan terkirim lewat WhatsApp.', 'invitation' => $invitation->toApi()], 201);
    }
}
