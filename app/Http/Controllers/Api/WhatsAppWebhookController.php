<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecruitmentInterview;
use App\Models\User;
use App\Notifications\AppNotice;
use App\Services\WhatsAppGateway;
use App\Services\WhatsAppInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Events the OpenWA gateway posts back. Every private message in or out is kept for the dashboard's WhatsApp page,
 * receipts update the ticks, and a reply from an applicant who was invited to an interview becomes their answer (YA
 * or TIDAK): HR is told and the applicant gets a short thank-you.
 */
class WhatsAppWebhookController extends Controller
{
    private const EVENTS = ['message.received', 'message.sent', 'message.ack', 'message.failed'];

    public function __invoke(Request $request, WhatsAppGateway $whatsApp, WhatsAppInbox $inbox): JsonResponse
    {
        if (! $whatsApp->hasValidSignature($request->getContent(), $request->header('X-OpenWA-Signature'))) {
            return response()->json(['ok' => false, 'message' => 'Tanda tangan webhook tidak sah.'], 401);
        }

        $event = (string) ($request->input('event') ?? $request->header('X-OpenWA-Event'));
        $deliveryKey = (string) ($request->input('idempotencyKey') ?? $request->header('X-OpenWA-Idempotency-Key') ?? '');
        if (! in_array($event, self::EVENTS, true)) {
            return response()->json(['ok' => true, 'handled' => false]);
        }
        if ($deliveryKey !== '' && ! Cache::add('openwa-webhook:'.hash('sha256', $event.'|'.$deliveryKey), true, now()->addDays(2))) {
            return response()->json(['ok' => true, 'handled' => false, 'duplicate' => true]);
        }

        $message = (array) $request->input('data', []);
        $message = is_array($message['message'] ?? null) ? $message['message'] : $message;

        if ($event === 'message.ack' || $event === 'message.failed') {
            return response()->json(['ok' => true, 'handled' => $inbox->acknowledge($message)]);
        }
        $sessionId = $request->input('sessionId');
        $sessionId = is_string($sessionId) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $sessionId) ? $sessionId : null;
        if ($event === 'message.sent' || ! empty($message['fromMe'])) {
            return response()->json(['ok' => true, 'handled' => (bool) $inbox->record($message, true, $sessionId)]);
        }
        $kept = $inbox->record($message, false, $sessionId);
        if (! $kept) {
            return response()->json(['ok' => true, 'handled' => false]);
        }

        $invitation = $this->invitationFor($message, $kept->wa_number);
        if (! $invitation) {
            return response()->json(['ok' => true, 'handled' => true]);
        }

        $this->answer($invitation, trim((string) ($message['body'] ?? $message['text'] ?? '')), $inbox);

        return response()->json(['ok' => true, 'handled' => true, 'status' => $invitation->status]);
    }

    /**
     * The invitation a message answers: the one it quotes, else the newest one sent to the sender's number that is
     * still open.
     *
     * @param  array<string, mixed>  $message
     * @param  string|null  $knownNumber  the sender's number as the inbox resolved it, also for an @lid sender
     */
    private function invitationFor(array $message, ?string $knownNumber): ?RecruitmentInterview
    {
        $open = fn () => RecruitmentInterview::whereIn('status', RecruitmentInterview::ANSWERABLE)
            ->where('scheduled_at', '>=', now()->subDays(RecruitmentInterview::ANSWER_GRACE_DAYS));

        $quoted = $message['quotedMessage']['id'] ?? $message['quotedMsgId'] ?? null;
        if (is_string($quoted) && $quoted !== '' && ($invitation = $open()->where('wa_message_id', $quoted)->first())) {
            return $invitation;
        }

        $number = $knownNumber;
        foreach ($number ? [] : [$message['senderPhone'] ?? null, $message['from'] ?? null, $message['chatId'] ?? null, $message['author'] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '' && ! str_contains($candidate, '@lid') && ! str_contains($candidate, '@g.us')) {
                $number = WhatsAppGateway::number(explode('@', $candidate)[0]);
                if ($number) {
                    break;
                }
            }
        }

        return $number ? $open()->where('wa_number', $number)->latest('id')->first() : null;
    }

    private function answer(RecruitmentInterview $invitation, string $text, WhatsAppInbox $inbox): void
    {
        $answer = RecruitmentInterview::answerFrom($text);
        $before = $invitation->status;
        $invitation->reply = mb_substr($text !== '' ? $text : '(pesan tanpa teks)', 0, 2000);
        $invitation->replied_at = now();
        if ($answer) {
            $invitation->status = $answer;
        } elseif ($before === 'sent') {
            $invitation->status = 'replied';
        }
        $invitation->save();

        if ($invitation->status === $before) {
            return;
        }

        $when = $invitation->scheduled_at->locale('id')->translatedFormat('j M Y').' '.$invitation->scheduled_at->format('H:i');
        $title = match ($invitation->status) {
            'confirmed' => 'Pelamar bersedia hadir',
            'declined' => 'Pelamar berhalangan hadir',
            default => 'Pelamar membalas undangan',
        };
        Notification::send(
            User::permission('hris.employee.manage')->get(),
            new AppNotice($title, "{$invitation->full_name} ({$invitation->stage}, {$when}): \"".mb_strimwidth($invitation->reply, 0, 120, '…').'"', 'team'),
        );

        $acknowledgement = $invitation->acknowledgementText($answer ?? 'unclear');
        if ($acknowledgement) {
            $sent = $inbox->send($invitation->wa_number, $acknowledgement, null, 'auto');
            if ($sent->status === 'failed') {
                Log::warning('OpenWA: the reply to an interview answer was not sent.', ['invitation' => $invitation->id, 'error' => $sent->error]);
            }
        }
    }
}
