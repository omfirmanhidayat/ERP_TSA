<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ChecksRecruitmentKey;
use App\Http\Controllers\Controller;
use App\Models\RecruitmentInterview;
use App\Models\WhatsAppMessage;
use App\Services\Branding;
use App\Services\WhatsAppGateway;
use App\Services\WhatsAppInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The WhatsApp page of the recruitment dashboard: the recruitment number's conversations, one conversation's
 * messages, and sending a message. The dashboard asks every few seconds, so one call answers both lists.
 */
class RecruitmentWhatsAppController extends Controller
{
    use ChecksRecruitmentKey;

    private const CHAT_LIMIT = 300;

    private const MESSAGE_LIMIT = 150;

    /**
     * The conversations, newest first, and when ?contact= is given that conversation's messages: the last ones, or
     * with ?after= only newer ones. With ?read=1 the conversation's incoming messages count as read.
     */
    public function index(Request $request, Branding $brand, WhatsAppGateway $whatsApp): JsonResponse
    {
        if ($refused = $this->refuse($request, $brand)) {
            return $refused;
        }
        $query = $request->validate([
            'contact' => ['nullable', 'string', 'max:100'],
            'after' => ['nullable', 'integer', 'min:0'],
            'before' => ['nullable', 'integer', 'min:1'],
            'read' => ['nullable', 'boolean'],
        ]);

        $answer = ['ok' => true, 'session' => $whatsApp->sessionState()];
        $contact = $query['contact'] ?? null;
        if ($contact) {
            $contact = WhatsAppGateway::number($contact) ?? $contact;
            if (! empty($query['read'])) {
                WhatsAppMessage::where('contact', $contact)->where('direction', 'in')->whereNull('read_at')->update(['read_at' => now()]);
            }
            $answer['contact'] = $contact;
            $answer['messages'] = $this->messages($contact, $query['after'] ?? null, $query['before'] ?? null);
        }

        $answer['chats'] = $this->chats();
        $answer['unread'] = array_sum(array_column($answer['chats'], 'unread'));

        return response()->json($answer);
    }

    public function store(Request $request, Branding $brand, WhatsAppGateway $whatsApp, WhatsAppInbox $inbox): JsonResponse
    {
        if ($refused = $this->refuse($request, $brand)) {
            return $refused;
        }
        $data = $request->validate([
            'contact' => ['required', 'string', 'max:100'],
            'text' => ['required', 'string', 'max:4000'],
            'sent_by' => ['nullable', 'string', 'max:60'],
        ], [
            'text.required' => 'Tulis pesannya dulu.',
            'text.max' => 'Pesan terlalu panjang (maksimal 4000 karakter).',
        ]);

        $contact = WhatsAppGateway::number($data['contact']);
        if (! $contact && preg_match('/^\d{5,30}@lid$/', $data['contact']) && WhatsAppMessage::where('contact', $data['contact'])->exists()) {
            $contact = $data['contact'];
        }
        if (! $contact) {
            return response()->json(['ok' => false, 'message' => 'Nomor WhatsApp tidak valid.'], 422);
        }
        if (! $whatsApp->isConfigured()) {
            return response()->json(['ok' => false, 'message' => 'WhatsApp belum diatur di server ERP.'], 503);
        }

        $text = trim(str_replace("\r\n", "\n", $data['text']));
        if ($text === '') {
            return response()->json(['ok' => false, 'message' => 'Tulis pesannya dulu.'], 422);
        }
        $sent = $inbox->send($contact, $text, $data['sent_by'] ?? null, 'dashboard');
        if ($sent->status === 'failed') {
            return response()->json(['ok' => false, 'message' => $sent->error, 'message_row' => $sent->toApi()], 502);
        }

        return response()->json(['ok' => true, 'contact' => $sent->contact, 'message_row' => $sent->toApi()], 201);
    }

    /** @return list<array<string, mixed>> */
    private function messages(string $contact, ?int $after, ?int $before): array
    {
        $query = WhatsAppMessage::where('contact', $contact);
        if ($after !== null) {
            $rows = $query->where('id', '>', $after)->orderBy('id')->limit(self::MESSAGE_LIMIT)->get();
        } else {
            $rows = $query->when($before, fn ($q) => $q->where('id', '<', $before))
                ->orderByDesc('id')->limit(self::MESSAGE_LIMIT)->get()->reverse()->values();
        }

        return $rows->map(fn (WhatsAppMessage $message): array => $message->toApi())->all();
    }

    /** @return list<array<string, mixed>> */
    private function chats(): array
    {
        $groups = WhatsAppMessage::query()
            ->select('contact', DB::raw('MAX(id) as last_id'), DB::raw("SUM(CASE WHEN direction = 'in' AND read_at IS NULL THEN 1 ELSE 0 END) as unread"))
            ->groupBy('contact')->orderByDesc('last_id')->limit(self::CHAT_LIMIT)->get();
        if ($groups->isEmpty()) {
            return [];
        }

        $contacts = $groups->pluck('contact')->all();
        $last = WhatsAppMessage::whereIn('id', $groups->pluck('last_id'))->get()->keyBy('id');
        $names = WhatsAppMessage::whereIn('contact', $contacts)->where('direction', 'in')->whereNotNull('contact_name')
            ->orderBy('id')->pluck('contact_name', 'contact');
        $invited = RecruitmentInterview::whereIn('wa_number', $contacts)->orderBy('id')->pluck('full_name', 'wa_number');

        return $groups->map(function ($group) use ($last, $names, $invited): array {
            $message = $last[$group->last_id];

            return [
                'contact' => $group->contact,
                'number' => $message->wa_number ?? (str_contains($group->contact, '@') ? null : $group->contact),
                'name' => $invited[$group->contact] ?? $names[$group->contact] ?? null,
                'wa_name' => $names[$group->contact] ?? null,
                'unread' => (int) $group->unread,
                'last' => $message->toApi(),
            ];
        })->all();
    }
}
