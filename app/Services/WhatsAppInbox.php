<?php

namespace App\Services;

use App\Models\WhatsAppMessage;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * The recruitment number's conversations: every message sent from the dashboard, the invitations and their automatic
 * replies, messages typed on the phone itself, and everything applicants send. The OpenWA webhook feeds it.
 */
class WhatsAppInbox
{
    public function __construct(private WhatsAppGateway $whatsApp) {}

    /**
     * Sends a text to a conversation and keeps it. A failure is kept too, with its error, rather than thrown.
     *
     * @param  string  $contact  a 62… number or a stored @lid conversation
     * @param  string  $source  dashboard, invitation or auto
     */
    public function send(string $contact, string $text, ?string $sentBy, string $source): WhatsAppMessage
    {
        $number = str_contains($contact, '@') ? $this->numberForChat($contact) : WhatsAppGateway::number($contact);
        $chatId = $number ? $number.'@c.us' : $contact;

        $message = WhatsAppMessage::create([
            'contact' => $number ?? $contact,
            'chat_id' => $chatId,
            'wa_number' => $number,
            'direction' => 'out',
            'body' => $text,
            'type' => 'text',
            'source' => $source,
            'sent_by' => $sentBy,
            'status' => 'pending',
            'sent_at' => now(),
        ]);

        try {
            $id = $this->whatsApp->sendText($number ?? $chatId, $text);
        } catch (RuntimeException $exception) {
            $message->update(['status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 250)]);

            return $message;
        }

        // The gateway may announce the send (message.sent) before it answers; keep that copy, with our details.
        $twin = $id ? WhatsAppMessage::where('wa_message_id', $id)->whereKeyNot($message->id)->first() : null;
        if ($twin) {
            $twin->update(['source' => $source, 'sent_by' => $sentBy, 'status' => $this->advance($twin->status, 'sent')]);
            $message->delete();

            return $twin;
        }
        $message->refresh();
        $message->update(['wa_message_id' => $message->wa_message_id ?? $id, 'status' => $this->advance($message->status, 'sent')]);

        return $message;
    }

    /** @param array{base64: string, mimetype: string, filename: string} $media */
    public function sendMedia(string $contact, string $caption, ?string $sentBy, string $type, array $media, string $key): WhatsAppMessage
    {
        $number = str_contains($contact, '@') ? $this->numberForChat($contact) : WhatsAppGateway::number($contact);
        $chatId = $number ? $number.'@c.us' : $contact;
        $session = $this->whatsApp->sessionId();
        $id = $this->whatsApp->sendMedia($session, $chatId, $type, $media, $caption, $key);

        // Merge with an early message.sent echo by ID, even when several attachments have no caption.
        $details = ['source' => 'dashboard', 'sent_by' => $sentBy, 'media_label' => WhatsAppMessage::mediaLabel($type, $media)];
        $message = WhatsAppMessage::createOrFirst(['wa_message_id' => $id], $details + [
            'contact' => $number ?? $contact,
            'chat_id' => $chatId,
            'wa_number' => $number,
            'openwa_session_id' => $session,
            'direction' => 'out',
            'body' => $caption !== '' ? $caption : null,
            'type' => $type,
            'status' => 'sent',
            'sent_at' => now(),
        ]);
        if (! $message->wasRecentlyCreated) {
            $message->update($details + ['openwa_session_id' => $session, 'body' => $caption !== '' ? $caption : null, 'type' => $type]);
        }

        return $message;
    }

    /**
     * Keeps a message the gateway reported (message.received, or message.sent for one typed on the phone or sent
     * through the API). Groups, channels and status posts are left out.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(array $data, bool $outgoing, ?string $sessionId): ?WhatsAppMessage
    {
        $chatId = (string) ($data['chatId'] ?? ($outgoing ? ($data['to'] ?? '') : ($data['from'] ?? '')));
        $kind = (string) ($data['kind'] ?? 'individual');
        if ($chatId === '' || ! empty($data['isGroup']) || ! empty($data['isStatusBroadcast']) || $kind !== 'individual'
            || ! preg_match('/@(c\.us|s\.whatsapp\.net|lid)$/', $chatId)) {
            return null;
        }

        $waId = is_scalar($data['id'] ?? null) ? (string) $data['id'] : null;
        if ($waId && WhatsAppMessage::where('wa_message_id', $waId)->exists()) {
            return null;
        }

        $number = $this->numberOf($chatId, $outgoing ? null : ($data['senderPhone'] ?? null));
        $contact = $number ?? $chatId;
        if ($number && str_ends_with($chatId, '@lid')) {
            // The number behind a privacy id is known now: fold the conversation kept under that id into it.
            WhatsAppMessage::where('contact', $chatId)->update(['contact' => $number, 'wa_number' => $number]);
        }

        $type = (string) ($data['type'] ?? 'text');
        $body = trim((string) ($data['caption'] ?? $data['body'] ?? $data['text'] ?? ''));
        $media = is_array($data['media'] ?? null) ? $data['media'] : null;
        $label = WhatsAppMessage::mediaLabel($type, $media);
        if ($label && $type === 'location') {
            $body = '';
        }

        if ($outgoing && in_array($type, ['text', 'chat'], true) && ($ours = $this->unconfirmedSend($contact, $body))) {
            $ours->update(['wa_message_id' => $ours->wa_message_id ?? $waId, 'status' => $this->advance($ours->status, 'sent')]);

            return $ours;
        }

        $name = $data['contact']['pushName'] ?? $data['contact']['name'] ?? $data['chatName'] ?? null;

        $attributes = [
            'contact' => $contact,
            'chat_id' => $chatId,
            'wa_number' => $number,
            'openwa_session_id' => $sessionId,
            'direction' => $outgoing ? 'out' : 'in',
            'body' => $body !== '' ? mb_substr($body, 0, 10000) : null,
            'type' => mb_substr($type, 0, 20),
            'media_label' => $label,
            'contact_name' => ! $outgoing && is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 255) : null,
            'source' => $outgoing ? 'phone' : 'whatsapp',
            'status' => $outgoing ? 'sent' : null,
            'sent_at' => is_numeric($data['timestamp'] ?? null) ? Carbon::createFromTimestamp((int) $data['timestamp'], config('app.timezone')) : now(),
        ];
        if (! $waId) {
            return WhatsAppMessage::create($attributes);
        }
        $message = WhatsAppMessage::createOrFirst(['wa_message_id' => $waId], $attributes);

        return $message->wasRecentlyCreated ? $message : null;
    }

    /**
     * Applies a delivery or read receipt (message.ack, message.failed) to a message we sent.
     *
     * @param  array<string, mixed>  $data
     */
    public function acknowledge(array $data): bool
    {
        $ids = array_values(array_filter([$data['messageId'] ?? null, $data['id'] ?? null], fn ($id): bool => is_string($id) && $id !== ''));
        $status = (string) ($data['status'] ?? '');
        if ($ids === [] || ($status !== 'failed' && ! isset(WhatsAppMessage::STATUS_RANK[$status]))) {
            return false;
        }

        $message = WhatsAppMessage::whereIn('wa_message_id', $ids)->where('direction', 'out')->first();
        if (! $message) {
            return false;
        }
        $message->update(['status' => $this->advance($message->status, $status)]);

        return true;
    }

    /** The number behind a stored conversation id, when an earlier message revealed it. */
    private function numberForChat(string $chatId): ?string
    {
        if (str_ends_with($chatId, '@c.us') || str_ends_with($chatId, '@s.whatsapp.net')) {
            return WhatsAppGateway::number(explode('@', $chatId)[0]);
        }

        return WhatsAppMessage::where('chat_id', $chatId)->whereNotNull('wa_number')->latest('id')->value('wa_number');
    }

    private function numberOf(string $chatId, mixed $senderPhone): ?string
    {
        if (is_scalar($senderPhone) && ($number = WhatsAppGateway::number((string) $senderPhone))) {
            return $number;
        }

        return $this->numberForChat($chatId);
    }

    /** A send of ours the gateway has not confirmed yet, which a message.sent with the same text belongs to. */
    private function unconfirmedSend(string $contact, string $body): ?WhatsAppMessage
    {
        return WhatsAppMessage::where('contact', $contact)->where('direction', 'out')->where('source', '!=', 'phone')
            ->where('type', 'text')
            ->whereNull('wa_message_id')->where('body', $body)->where('created_at', '>=', now()->subMinutes(2))
            ->latest('id')->first();
    }

    private function advance(?string $current, string $next): string
    {
        if ($next === 'failed' || $current === null || $current === 'failed') {
            return $next;
        }

        return (WhatsAppMessage::STATUS_RANK[$next] ?? 0) > (WhatsAppMessage::STATUS_RANK[$current] ?? 0) ? $next : $current;
    }
}
