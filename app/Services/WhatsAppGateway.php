<?php

namespace App\Services;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends WhatsApp messages through the company's own OpenWA gateway (github.com/rmyndharis/OpenWA), and checks the
 * signature on the webhooks it posts back. Set OPENWA_URL, OPENWA_API_KEY, OPENWA_SESSION and OPENWA_WEBHOOK_SECRET.
 */
class WhatsAppGateway
{
    public function __construct(private Branding $brand) {}

    public function isConfigured(): bool
    {
        return filled(config('services.openwa.url')) && filled(config('services.openwa.key')) && $this->sessionId() !== '';
    }

    /** The gateway session that sends and receives: the number HR made active, else OPENWA_SESSION. */
    public function sessionId(): string
    {
        return (string) ($this->brand->get('openwa_session') ?: config('services.openwa.session'));
    }

    /**
     * A phone number as WhatsApp knows it: digits starting with 62, or null when it cannot be one.
     */
    public static function number(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^62\d{8,13}$/', $digits) ? $digits : null;
    }

    /**
     * Sends a text to a 62… number or to a chat id (such as an @lid one) and returns the gateway's message id.
     *
     * @throws RuntimeException when the gateway is not set up, cannot be reached or refuses the message
     */
    public function sendText(string $to, string $text): ?string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp belum diatur di server ERP.');
        }

        $session = rawurlencode($this->sessionId());
        try {
            $response = $this->client()->timeout(20)
                ->post("/api/sessions/{$session}/messages/send-text", ['chatId' => str_contains($to, '@') ? $to : $to.'@c.us', 'text' => $text]);
        } catch (ConnectionException) {
            throw new RuntimeException('Server WhatsApp tidak bisa dihubungi.');
        }

        if ($response->failed()) {
            $message = $response->json('message');
            $message = is_array($message) ? implode(', ', $message) : (string) $message;

            throw new RuntimeException(mb_substr('WhatsApp menolak pesan (kode '.$response->status().')'.($message !== '' ? ': '.$message : '.'), 0, 250));
        }

        $id = $response->json('messageId') ?? $response->json('id');

        return is_scalar($id) ? (string) $id : null;
    }

    /** @param array{base64: string, mimetype: string, filename: string} $media */
    public function sendMedia(string $sessionId, string $to, string $type, array $media, string $caption, string $key): string
    {
        $session = rawurlencode($sessionId);
        $route = $type === 'image' ? 'send-image' : 'send-document';
        $data = $media + ['chatId' => $to];
        if ($caption !== '') {
            $data['caption'] = $caption;
        }
        $response = $this->request('post', "/api/sessions/{$session}/messages/{$route}", $data, ['Idempotency-Key' => $key]);
        $id = $response->json('messageId') ?? $response->json('id');
        if (! is_string($id) || $id === '') {
            throw new RuntimeException('WhatsApp belum mengonfirmasi pengiriman. Periksa percakapan sebelum mencoba lagi.');
        }

        return $id;
    }

    public function downloadMedia(?string $sessionId, string $chatId, string $messageId, int $limit): ?string
    {
        $sessions = $sessionId ? [$sessionId] : array_unique([$this->sessionId(), (string) config('services.openwa.session')]);
        foreach (array_filter($sessions) as $session) {
            $path = '/api/sessions/'.rawurlencode($session).'/messages/'.rawurlencode($chatId).'/'.rawurlencode($messageId).'/media';
            try {
                $response = $this->client()->withHeaders(['Accept-Encoding' => 'identity'])->accept('*/*')
                    ->withoutRedirecting()->timeout(20)->withOptions(['stream' => true, 'read_timeout' => 20])->get($path);
                $stream = $response->toPsrResponse()->getBody();
                try {
                    if ($response->notFound()) {
                        continue;
                    }
                    if (! $response->ok()) {
                        throw new RuntimeException('Server WhatsApp gagal menyiapkan lampiran. Coba lagi.');
                    }
                    $size = (int) $response->header('Content-Length');
                    if ($size > $limit) {
                        throw new RuntimeException('Ukuran lampiran melebihi batas unduhan dashboard.', 413);
                    }
                    $bytes = Utils::copyToString($stream, $limit + 1);
                    if (strlen($bytes) > $limit) {
                        throw new RuntimeException('Ukuran lampiran melebihi batas unduhan dashboard.', 413);
                    }
                    if ($size > 0 && strlen($bytes) !== $size) {
                        throw new RuntimeException('Unduhan lampiran terputus. Coba lagi.');
                    }

                    return $bytes !== '' ? $bytes : null;
                } finally {
                    $stream->close();
                }
            } catch (ConnectionException) {
                throw new RuntimeException('Server WhatsApp tidak bisa dihubungi.');
            }
        }

        return null;
    }

    /**
     * Whether the recruitment number is linked and ready, as the gateway reports it. Kept for 20 seconds, since
     * the dashboard asks on every refresh.
     *
     * @return array{configured: bool, ready: bool, status: string, name: ?string, phone: ?string}
     */
    public function sessionState(): array
    {
        if (! $this->isConfigured()) {
            return ['configured' => false, 'ready' => false, 'status' => 'not_configured', 'name' => null, 'phone' => null];
        }

        return Cache::remember('openwa-session-state:'.$this->sessionId(), 20, function (): array {
            $session = rawurlencode($this->sessionId());
            try {
                $response = $this->client()->timeout(5)->get("/api/sessions/{$session}");
            } catch (ConnectionException) {
                return ['configured' => true, 'ready' => false, 'status' => 'unreachable', 'name' => null, 'phone' => null];
            }
            $status = $response->successful() ? (string) $response->json('status') : 'error';

            return [
                'configured' => true,
                'ready' => in_array($status, ['ready', 'connected', 'working'], true),
                'status' => $status !== '' ? $status : 'unknown',
                'name' => is_string($response->json('pushName')) ? $response->json('pushName') : null,
                'phone' => is_scalar($response->json('phone')) ? (string) $response->json('phone') : null,
            ];
        });
    }

    /**
     * Every session (WhatsApp number) the gateway holds.
     *
     * @return list<array<string, mixed>>
     *
     * @throws RuntimeException
     */
    public function sessions(): array
    {
        $list = $this->request('get', '/api/sessions')->json();
        $list = is_array($list['data'] ?? null) ? $list['data'] : $list;

        return array_values(array_filter(is_array($list) ? $list : [], 'is_array'));
    }

    /**
     * @return array<string, mixed> the new session
     *
     * @throws RuntimeException
     */
    public function createSession(string $name): array
    {
        return (array) $this->request('post', '/api/sessions', ['name' => $name])->json();
    }

    /** @throws RuntimeException */
    public function startSession(string $id): void
    {
        $this->request('post', '/api/sessions/'.rawurlencode($id).'/start');
        Cache::forget('openwa-session-state:'.$id);
    }

    /** @throws RuntimeException */
    public function stopSession(string $id): void
    {
        $this->request('post', '/api/sessions/'.rawurlencode($id).'/stop');
        Cache::forget('openwa-session-state:'.$id);
    }

    /** Removes a session and its stored WhatsApp login. @throws RuntimeException */
    public function deleteSession(string $id): void
    {
        $this->request('delete', '/api/sessions/'.rawurlencode($id));
    }

    /** The QR code to scan while a session waits to be linked, as a data: URL, or null when there is none. */
    public function qrCode(string $id): ?string
    {
        try {
            $qr = $this->request('get', '/api/sessions/'.rawurlencode($id).'/qr')->json('qrCode');
        } catch (RuntimeException) {
            return null;
        }

        return is_string($qr) && str_starts_with($qr, 'data:image/') ? $qr : null;
    }

    /** Has the session post its messages and receipts to this app, signed with OPENWA_WEBHOOK_SECRET. @throws RuntimeException */
    public function addWebhook(string $id, string $url): void
    {
        $this->request('post', '/api/sessions/'.rawurlencode($id).'/webhooks', [
            'url' => $url,
            'events' => ['message.received', 'message.sent', 'message.ack', 'message.failed'],
            'secret' => (string) config('services.openwa.webhook_secret'),
            'retryCount' => 5,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws RuntimeException when the gateway cannot be reached or refuses
     */
    private function request(string $method, string $path, array $data = [], array $headers = []): Response
    {
        if (blank(config('services.openwa.url')) || blank(config('services.openwa.key'))) {
            throw new RuntimeException('WhatsApp belum diatur di server ERP.');
        }
        try {
            $response = $this->client()->withHeaders($headers)->timeout(30)->send(strtoupper($method), $path, $data === [] ? [] : ['json' => $data]);
        } catch (ConnectionException) {
            throw new RuntimeException('Server WhatsApp tidak bisa dihubungi.');
        }
        if ($response->failed()) {
            $message = $response->json('message');
            $message = is_array($message) ? implode(', ', $message) : (string) $message;

            throw new RuntimeException(mb_substr('Server WhatsApp menolak permintaan (kode '.$response->status().')'.($message !== '' ? ': '.$message : '.'), 0, 250));
        }

        return $response;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.openwa.url'), '/'))
            ->withHeaders(['X-API-Key' => (string) config('services.openwa.key')])
            ->acceptJson()->connectTimeout(5);
    }

    /** Whether the raw webhook body was signed with our webhook secret (header "sha256=<hex>"). */
    public function hasValidSignature(string $body, ?string $header): bool
    {
        $secret = (string) config('services.openwa.webhook_secret');
        if ($secret === '' || ! $header) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $body, $secret), (string) preg_replace('/^sha256=/i', '', trim($header)));
    }
}
