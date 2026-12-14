<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends WhatsApp messages through the company's own OpenWA gateway (github.com/rmyndharis/OpenWA), and checks the
 * signature on the webhooks it posts back. Set OPENWA_URL, OPENWA_API_KEY, OPENWA_SESSION and OPENWA_WEBHOOK_SECRET.
 */
class WhatsAppGateway
{
    public function isConfigured(): bool
    {
        return filled(config('services.openwa.url')) && filled(config('services.openwa.key')) && filled(config('services.openwa.session'));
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
     * Sends a text and returns the gateway's message id.
     *
     * @throws RuntimeException when the gateway is not set up, cannot be reached or refuses the message
     */
    public function sendText(string $number, string $text): ?string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp belum diatur di server ERP.');
        }

        $session = rawurlencode((string) config('services.openwa.session'));
        try {
            $response = Http::baseUrl(rtrim((string) config('services.openwa.url'), '/'))
                ->withHeaders(['X-API-Key' => (string) config('services.openwa.key')])
                ->acceptJson()->connectTimeout(5)->timeout(20)
                ->post("/api/sessions/{$session}/messages/send-text", ['chatId' => $number.'@c.us', 'text' => $text]);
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
