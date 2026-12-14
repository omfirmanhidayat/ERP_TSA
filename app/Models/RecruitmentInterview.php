<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An interview invitation the recruitment web app sent to an applicant over WhatsApp, and the applicant's answer.
 * The applicant lives in the recruitment sheet; application_id ties the invitation to them.
 */
class RecruitmentInterview extends Model
{
    public const STATUSES = [
        'sending' => 'Sedang dikirim',
        'sent' => 'Menunggu jawaban',
        'failed' => 'Gagal terkirim',
        'confirmed' => 'Bersedia hadir',
        'declined' => 'Berhalangan',
        'replied' => 'Membalas, perlu dibaca HR',
        'superseded' => 'Diganti undangan baru',
    ];

    /** Statuses of an invitation the applicant can still answer. */
    public const ANSWERABLE = ['sent', 'replied', 'confirmed', 'declined'];

    /** Days after the interview during which a reply still counts as an answer. */
    public const ANSWER_GRACE_DAYS = 2;

    private const CONFIRM_WORDS = ['ya', 'iya', 'y', 'yes', 'ok', 'oke', 'okay', 'okey', 'siap', 'bisa', 'hadir', 'insyaallah', 'baik', 'setuju', 'sanggup', '1'];

    private const DECLINE_WORDS = ['tidak', 'tdk', 'gak', 'ga', 'gk', 'nggak', 'ngga', 'enggak', 'engga', 'no', 'batal', 'berhalangan', '2'];

    private const DECLINE_PHRASES = ['tidak bisa', 'tdk bisa', 'gak bisa', 'ga bisa', 'gk bisa', 'nggak bisa', 'ngga bisa', 'enggak bisa', 'tidak dapat', 'tidak hadir', 'tidak sanggup', 'berhalangan', 'batal', 'reschedule', 'ganti jadwal', 'ubah jadwal'];

    private const CONFIRM_PHRASES = ['bisa hadir', 'akan hadir', 'siap hadir', 'saya hadir', 'saya bisa', 'insya allah', 'insyaallah', 'inshaallah'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'replied_at' => 'datetime',
        ];
    }

    /**
     * What a reply means: confirmed, declined, or null when it is not a clear yes or no.
     */
    public static function answerFrom(string $text): ?string
    {
        $text = mb_strtolower(trim((string) preg_replace('/[^\pL\pN]+/u', ' ', $text)));
        $text = (string) preg_replace('/(\pL)\1{2,}/u', '$1', $text);
        if ($text === '') {
            return null;
        }
        $padded = " {$text} ";
        foreach (self::DECLINE_PHRASES as $phrase) {
            if (str_contains($padded, " {$phrase} ")) {
                return 'declined';
            }
        }

        $first = strtok($text, ' ');
        $first = preg_match('/^(y+a+|i+y+a+)$/u', $first) ? 'ya' : $first;
        if (in_array($first, self::CONFIRM_WORDS, true)) {
            return 'confirmed';
        }
        if (in_array($first, self::DECLINE_WORDS, true)) {
            return 'declined';
        }
        foreach (self::CONFIRM_PHRASES as $phrase) {
            if (str_contains($padded, " {$phrase} ")) {
                return 'confirmed';
            }
        }

        return null;
    }

    /** The invitation as WhatsApp shows it to the applicant. */
    public function invitationText(string $company): string
    {
        $lines = [
            "Halo {$this->full_name},",
            '',
            'Terima kasih telah melamar'.($this->vacancy ? " posisi *{$this->vacancy}*" : '')." di {$company}. Kami mengundang Anda mengikuti *{$this->stage}* pada:",
            '',
            '📅 '.$this->scheduled_at->locale('id')->translatedFormat('l, j F Y'),
            '🕘 Pukul '.$this->scheduled_at->format('H:i').' WIB',
            '📍 '.$this->location,
        ];
        if (filled($this->notes)) {
            array_push($lines, '', trim((string) $this->notes));
        }
        array_push($lines, '', 'Mohon konfirmasi dengan membalas pesan ini:', '*YA* — bila bisa hadir', '*TIDAK* — bila berhalangan', '', 'Terima kasih.', "HRD {$company}");

        return implode("\n", $lines);
    }

    /** Our answer to the applicant's reply, or null when nothing should be sent back. */
    public function acknowledgementText(string $answer): ?string
    {
        $when = $this->scheduled_at->locale('id')->translatedFormat('l, j F Y').' pukul '.$this->scheduled_at->format('H:i').' WIB';

        return match ($answer) {
            'confirmed' => "Terima kasih, {$this->full_name}. Kehadiran Anda pada {$when} sudah kami catat. Sampai jumpa!",
            'declined' => "Terima kasih atas kabarnya, {$this->full_name}. Tim HRD akan menghubungi Anda bila ada jadwal lain.",
            'unclear' => 'Mohon maaf, kami belum menangkap jawaban Anda. Balas *YA* bila bisa hadir atau *TIDAK* bila berhalangan.',
            default => null,
        };
    }

    /**
     * The invitation as the recruitment web app shows it.
     *
     * @return array<string, mixed>
     */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'stage' => $this->stage,
            'scheduled_at' => $this->scheduled_at->format('Y-m-d H:i'),
            'location' => $this->location,
            'notes' => $this->notes,
            'invited_by' => $this->invited_by,
            'status' => $this->status,
            'status_label' => self::STATUSES[$this->status] ?? $this->status,
            'error' => $this->error,
            'reply' => $this->reply,
            'replied_at' => $this->replied_at?->format('Y-m-d H:i'),
            'sent_at' => $this->created_at?->format('Y-m-d H:i'),
        ];
    }
}
