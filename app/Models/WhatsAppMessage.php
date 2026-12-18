<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One WhatsApp message of the recruitment number, in or out. Messages are grouped into conversations by contact: the
 * applicant's 62… number, or WhatsApp's @lid privacy id until the gateway reports the number behind it.
 */
class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    /** Outgoing delivery states, in the order they advance. A failure can replace any of them. */
    public const STATUS_RANK = ['pending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    public const PHOTO_EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /** Labels for messages that carry something other than text. */
    private const MEDIA_LABELS = [
        'image' => 'Foto', 'video' => 'Video', 'audio' => 'Audio', 'ptt' => 'Pesan suara', 'voice' => 'Pesan suara',
        'document' => 'Dokumen', 'sticker' => 'Stiker', 'location' => 'Lokasi', 'live_location' => 'Lokasi langsung',
        'vcard' => 'Kontak', 'contact' => 'Kontak', 'multi_vcard' => 'Kontak', 'contacts' => 'Kontak', 'poll' => 'Polling',
        'call_log' => 'Panggilan', 'revoked' => 'Pesan dihapus',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    /**
     * What a non-text message carried, for showing in place of the media itself.
     *
     * @param  array<string, mixed>|null  $media
     */
    public static function mediaLabel(string $type, ?array $media): ?string
    {
        if ($type === 'text' || $type === 'chat') {
            return null;
        }
        $label = self::MEDIA_LABELS[$type] ?? 'Lampiran';
        $file = is_string($media['filename'] ?? null) ? trim($media['filename']) : '';

        return $file !== '' ? mb_substr("{$label}: {$file}", 0, 255) : $label;
    }

    public function hasDownloadableMedia(): bool
    {
        return filled($this->wa_message_id) && in_array($this->type, ['image', 'document'], true);
    }

    public static function attachmentName(string $name): string
    {
        $name = preg_replace('~[\x00-\x1f\x7f]~', '', str_replace('\\', '/', $name));

        return trim(basename($name ?? ''), " .\t");
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'body' => $this->body,
            'type' => $this->type,
            'media' => $this->media_label,
            'attachment' => $this->hasDownloadableMedia(),
            'source' => $this->source,
            'sent_by' => $this->sent_by,
            'status' => $this->status,
            'error' => $this->error,
            'at' => ($this->sent_at ?? $this->created_at)?->format('Y-m-d H:i'),
        ];
    }
}
