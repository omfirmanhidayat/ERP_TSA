<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecruitmentInterview;
use App\Models\User;
use App\Notifications\AppNotice;
use App\Services\WhatsAppGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Messages the OpenWA gateway posts back. A reply from an applicant who was invited to an interview becomes their
 * answer (YA or TIDAK), HR is told, and the applicant gets a short thank-you. Everything else is acknowledged and left.
 */
class WhatsAppWebhookController extends Controller
{
    public function __invoke(Request $request, WhatsAppGateway $whatsApp): JsonResponse
    {
        if (! $whatsApp->hasValidSignature($request->getContent(), $request->header('X-OpenWA-Signature'))) {
            return response()->json(['ok' => false, 'message' => 'Tanda tangan webhook tidak sah.'], 401);
        }

        $event = (string) ($request->input('event') ?? $request->header('X-OpenWA-Event'));
        $deliveryKey = (string) ($request->input('idempotencyKey') ?? $request->header('X-OpenWA-Idempotency-Key') ?? '');
        if ($event !== 'message.received') {
            return response()->json(['ok' => true, 'handled' => false]);
        }
        if ($deliveryKey !== '' && ! Cache::add('openwa-webhook:'.hash('sha256', $deliveryKey), true, now()->addDays(2))) {
            return response()->json(['ok' => true, 'handled' => false, 'duplicate' => true]);
        }

        $message = (array) $request->input('data', []);
        $message = is_array($message['message'] ?? null) ? $message['message'] : $message;
        if (! empty($message['fromMe']) || ! empty($message['isGroup'])) {
            return response()->json(['ok' => true, 'handled' => false]);
        }

        $invitation = $this->invitationFor($message);
        if (! $invitation) {
            Log::info('OpenWA webhook: no interview invitation matches this message.', ['fields' => array_keys($message), 'lid' => (bool) ($message['isLidSender'] ?? false)]);

            return response()->json(['ok' => true, 'handled' => false]);
        }

        $this->answer($invitation, trim((string) ($message['body'] ?? $message['text'] ?? '')), $whatsApp);

        return response()->json(['ok' => true, 'handled' => true, 'status' => $invitation->status]);
    }

    /**
     * The invitation a message answers: the one it quotes, else the newest one sent to the sender's number that is
     * still open.
     *
     * @param  array<string, mixed>  $message
     */
    private function invitationFor(array $message): ?RecruitmentInterview
    {
        $open = fn () => RecruitmentInterview::whereIn('status', RecruitmentInterview::ANSWERABLE)
            ->where('scheduled_at', '>=', now()->subDays(RecruitmentInterview::ANSWER_GRACE_DAYS));

        $quoted = $message['quotedMessage']['id'] ?? $message['quotedMsgId'] ?? null;
        if (is_string($quoted) && $quoted !== '' && ($invitation = $open()->where('wa_message_id', $quoted)->first())) {
            return $invitation;
        }

        $number = null;
        foreach ([$message['senderPhone'] ?? null, $message['from'] ?? null, $message['chatId'] ?? null, $message['author'] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '' && ! str_contains($candidate, '@lid') && ! str_contains($candidate, '@g.us')) {
                $number = WhatsAppGateway::number(explode('@', $candidate)[0]);
                if ($number) {
                    break;
                }
            }
        }

        return $number ? $open()->where('wa_number', $number)->latest('id')->first() : null;
    }

    private function answer(RecruitmentInterview $invitation, string $text, WhatsAppGateway $whatsApp): void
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
            try {
                $whatsApp->sendText($invitation->wa_number, $acknowledgement);
            } catch (RuntimeException $exception) {
                Log::warning('OpenWA: the reply to an interview answer was not sent.', ['invitation' => $invitation->id, 'error' => $exception->getMessage()]);
            }
        }
    }
}
