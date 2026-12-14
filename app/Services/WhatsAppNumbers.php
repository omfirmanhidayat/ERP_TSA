<?php

namespace App\Services;

use RuntimeException;

/**
 * The recruitment WhatsApp numbers: one active number that sends and receives, and saved backups to switch to when
 * it is blocked. Each number is a gateway session running its own browser, and the server has room for one at a
 * time, so the active one is stopped before another starts; a stopped backup keeps its login and needs no new scan.
 */
class WhatsAppNumbers
{
    /** Session states in which the browser is up or coming up. */
    private const RUNNING = ['ready', 'initializing', 'authenticating', 'qr_ready', 'connecting', 'starting'];

    public function __construct(private WhatsAppGateway $whatsApp, private Branding $brand) {}

    /**
     * The numbers, the active one first, with the QR code to scan when the active one waits to be linked.
     *
     * @return array{active: string, numbers: list<array<string, mixed>>, qr: ?string}
     *
     * @throws RuntimeException
     */
    public function overview(): array
    {
        $active = $this->whatsApp->sessionId();
        $numbers = array_map(fn (array $session): array => [
            'id' => (string) ($session['id'] ?? ''),
            'name' => (string) ($session['name'] ?? ''),
            'phone' => is_scalar($session['phone'] ?? null) ? (string) $session['phone'] : null,
            'push_name' => is_string($session['pushName'] ?? null) ? $session['pushName'] : null,
            'status' => (string) ($session['status'] ?? 'unknown'),
            'active' => ($session['id'] ?? null) === $active,
            'connected_at' => is_string($session['connectedAt'] ?? null) ? $session['connectedAt'] : null,
        ], $this->whatsApp->sessions());
        usort($numbers, fn (array $a, array $b): int => $b['active'] <=> $a['active']);

        $current = collect($numbers)->firstWhere('active', true);

        return [
            'active' => $active,
            'numbers' => $numbers,
            'qr' => $current && $current['status'] === 'qr_ready' ? $this->whatsApp->qrCode($active) : null,
        ];
    }

    /**
     * Makes a new session and switches to it, so its QR code can be scanned with the new number's phone. The
     * number in use stops and stays saved as a backup.
     *
     * @throws RuntimeException
     */
    public function add(): string
    {
        $previous = $this->whatsApp->sessionId();
        $session = $this->whatsApp->createSession('rekrutmen-'.now()->format('ymd-His'));
        $id = (string) ($session['id'] ?? '');
        if ($id === '') {
            throw new RuntimeException('Server WhatsApp tidak memberi ID sesi baru.');
        }
        $this->whatsApp->addWebhook($id, route('api.webhooks.whatsapp'));
        $this->stopQuietly($previous);
        $this->brand->save(['openwa_session' => $id]);
        $this->whatsApp->startSession($id);

        return $id;
    }

    /**
     * Switches to a saved number (or restarts the active one). A login WhatsApp has since dropped shows a QR code.
     *
     * @throws RuntimeException
     */
    public function activate(string $id): void
    {
        $session = $this->ensureKnown($id);
        $previous = $this->whatsApp->sessionId();
        if ($previous === $id && in_array($session['status'] ?? null, self::RUNNING, true)) {
            return;
        }
        if ($previous !== $id) {
            $this->stopQuietly($previous);
            $this->brand->save(['openwa_session' => $id]);
        }
        $this->whatsApp->startSession($id);
    }

    /** @throws RuntimeException */
    public function remove(string $id): void
    {
        $this->ensureKnown($id);
        if ($id === $this->whatsApp->sessionId()) {
            throw new RuntimeException('Nomor yang sedang dipakai tidak bisa dihapus. Aktifkan nomor lain dulu.');
        }
        $this->whatsApp->deleteSession($id);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function ensureKnown(string $id): array
    {
        foreach ($this->whatsApp->sessions() as $session) {
            if (($session['id'] ?? null) === $id) {
                return $session;
            }
        }

        throw new RuntimeException('Nomor WhatsApp tidak ditemukan.');
    }

    /** A session that is already down, or gone, is fine to leave as it is. */
    private function stopQuietly(string $id): void
    {
        if ($id === '') {
            return;
        }
        try {
            $this->whatsApp->stopSession($id);
        } catch (RuntimeException) {
        }
    }
}
