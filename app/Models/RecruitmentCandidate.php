<?php

namespace App\Models;

use App\Services\ImageCompressor;
use finfo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * An applicant accepted in the recruitment web app, waiting for HR to add them as an employee.
 */
class RecruitmentCandidate extends Model
{
    public const STATUSES = ['new' => 'Menunggu didata', 'hired' => 'Sudah jadi karyawan', 'dismissed' => 'Tidak dilanjutkan'];

    /** Files the recruitment web app sends along, in the order HR sees them. */
    public const DOCUMENTS = ['foto' => 'Pas foto', 'ktp' => 'KTP', 'cv' => 'CV'];

    /** File types kept, by their real content type. */
    public const DOCUMENT_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    /** Biggest file kept, in bytes. */
    public const MAX_DOCUMENT_BYTES = 10 * 1024 * 1024;

    /** Sheet columns that only hold links to the files in Google Drive; HRIS shows the files themselves. */
    public const DRIVE_LINK_FIELDS = ['Link CV' => 'cv', 'Link Pas Foto' => 'foto', 'Link KTP' => 'ktp', 'Folder Berkas' => null];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'details' => 'array',
            'documents' => 'array',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $candidate) => Storage::disk('local')->deleteDirectory($candidate->documentDirectory()));
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Values to start the new-employee form with.
     *
     * @return array<string, mixed>
     */
    public function employeeDefaults(): array
    {
        $phone = $this->localPhone();
        $gender = mb_strtolower((string) $this->gender);

        return array_filter([
            'full_name' => $this->full_name,
            'identity_number' => preg_replace('/\D+/', '', (string) $this->identity_number) ?: null,
            'birth_date' => $this->birth_date,
            'gender' => str_starts_with($gender, 'laki') ? 'male' : (str_starts_with($gender, 'perempuan') || str_starts_with($gender, 'wanita') ? 'female' : null),
            'phone' => $phone,
            'email' => $this->email ? mb_strtolower($this->email) : null,
            'address' => $this->address,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /** The phone number as digits starting with 0 (62… becomes 0…), or null. */
    public function localPhone(): ?string
    {
        $phone = preg_replace('/\D+/', '', (string) $this->phone) ?: null;

        return $phone !== null && str_starts_with($phone, '62') ? '0'.substr($phone, 2) : $phone;
    }

    /**
     * A stored file of the given kind, or null when the recruitment web app has not sent it.
     *
     * @return array{path: string, name: string, mime: string, size: int}|null
     */
    public function document(string $kind): ?array
    {
        $document = $this->documents[$kind] ?? null;

        return $document && Storage::disk('local')->exists($document['path']) ? $document : null;
    }

    public function isImage(string $kind): bool
    {
        return str_starts_with($this->document($kind)['mime'] ?? '', 'image/');
    }

    /**
     * Keep a file sent by the recruitment web app in place of the earlier one of that kind. Pictures are made smaller;
     * anything that is not a JPG, PNG, WebP or PDF, or is too big, is left out. Returns whether the file was kept.
     * The candidate must already be saved; call save() afterwards to keep the new list.
     */
    public function storeDocument(string $kind, string $bytes, string $name, ImageCompressor $images): bool
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! array_key_exists($kind, self::DOCUMENTS) || ! isset(self::DOCUMENT_TYPES[$mime]) || strlen($bytes) > self::MAX_DOCUMENT_BYTES) {
            return false;
        }
        $extension = self::DOCUMENT_TYPES[$mime];
        if ($mime !== 'application/pdf' && ($compressed = $images->compress($bytes))) {
            [$bytes, $extension] = $compressed;
            $mime = array_search($extension, self::DOCUMENT_TYPES, true) ?: $mime;
        }
        $path = $this->documentDirectory()."/{$kind}-".Str::random(24).'.'.$extension;
        Storage::disk('local')->put($path, $bytes);

        $documents = $this->documents ?? [];
        if (isset($documents[$kind]['path'])) {
            Storage::disk('local')->delete($documents[$kind]['path']);
        }
        $base = Str::limit(pathinfo($name, PATHINFO_FILENAME) ?: self::DOCUMENTS[$kind], 120, '');
        $documents[$kind] = ['path' => $path, 'name' => $base.'.'.$extension, 'mime' => $mime, 'size' => strlen($bytes)];
        $this->documents = $documents;

        return true;
    }

    public function documentDirectory(): string
    {
        return 'recruitment-candidates/'.$this->id;
    }
}
