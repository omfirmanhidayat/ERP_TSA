<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes;

    public const TYPES = ['permanent' => 'Tetap', 'contract' => 'Kontrak', 'intern' => 'Magang', 'daily' => 'Harian'];

    public const STATUSES = ['active' => 'Aktif', 'inactive' => 'Nonaktif', 'resigned' => 'Resign'];

    public const GENDERS = ['male' => 'Laki-laki', 'female' => 'Perempuan'];

    public const TAX_STATUSES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    /** Banks in Indonesia for salary accounts: stored value => name shown. */
    public const BANKS = [
        'BCA' => 'BCA (Bank Central Asia)', 'BRI' => 'BRI (Bank Rakyat Indonesia)', 'BNI' => 'BNI (Bank Negara Indonesia)', 'Mandiri' => 'Bank Mandiri',
        'BTN' => 'BTN (Bank Tabungan Negara)', 'BSI' => 'BSI (Bank Syariah Indonesia)', 'CIMB Niaga' => 'CIMB Niaga', 'Danamon' => 'Bank Danamon',
        'Permata' => 'PermataBank', 'Maybank' => 'Maybank Indonesia', 'OCBC' => 'OCBC Indonesia', 'Panin' => 'Panin Bank', 'UOB' => 'UOB Indonesia',
        'SMBC' => 'SMBC Indonesia (d/h BTPN)', 'Jenius' => 'Jenius (SMBC Indonesia)', 'Mega' => 'Bank Mega', 'Sinarmas' => 'Bank Sinarmas',
        'KB Bank' => 'KB Bank (d/h Bukopin)', 'Muamalat' => 'Bank Muamalat', 'BCA Syariah' => 'BCA Syariah', 'Mayapada' => 'Bank Mayapada',
        'HSBC' => 'HSBC Indonesia', 'Standard Chartered' => 'Standard Chartered Indonesia', 'Citibank' => 'Citibank Indonesia', 'DBS' => 'DBS Indonesia',
        'Commonwealth' => 'Commonwealth Bank', 'QNB' => 'QNB Indonesia', 'Bank Raya' => 'Bank Raya', 'Jago' => 'Bank Jago', 'SeaBank' => 'SeaBank',
        'blu' => 'blu (BCA Digital)', 'Allo Bank' => 'Allo Bank', 'Neo Commerce' => 'Bank Neo Commerce', 'Superbank' => 'Superbank', 'Krom' => 'Krom Bank',
        'Line Bank' => 'LINE Bank (KEB Hana)', 'Hana' => 'KEB Hana Indonesia', 'BJB' => 'Bank BJB', 'Bank DKI' => 'Bank DKI', 'Bank Jatim' => 'Bank Jatim',
        'Bank Jateng' => 'Bank Jateng', 'BPD DIY' => 'BPD DIY', 'BPD Bali' => 'BPD Bali', 'Bank Sumut' => 'Bank Sumut', 'Bank Nagari' => 'Bank Nagari',
        'Bank Sumsel Babel' => 'Bank Sumsel Babel', 'Bank Riau Kepri' => 'Bank Riau Kepri Syariah', 'Bank Jambi' => 'Bank Jambi', 'Bank Bengkulu' => 'Bank Bengkulu',
        'Bank Lampung' => 'Bank Lampung', 'Bank Kalbar' => 'Bank Kalbar', 'Bank Kalsel' => 'Bank Kalsel', 'Bank Kalteng' => 'Bank Kalteng',
        'Bank Kaltimtara' => 'Bank Kaltimtara', 'Bank Sulselbar' => 'Bank Sulselbar', 'Bank SulutGo' => 'Bank SulutGo', 'Bank Sulteng' => 'Bank Sulteng',
        'Bank Sultra' => 'Bank Sultra', 'Bank NTB Syariah' => 'Bank NTB Syariah', 'Bank NTT' => 'Bank NTT', 'Bank Maluku Malut' => 'Bank Maluku Malut',
        'Bank Papua' => 'Bank Papua', 'Bank Aceh' => 'Bank Aceh Syariah', 'Bank Banten' => 'Bank Banten',
    ];

    /** The 38 provinces, for the address. */
    public const PROVINCES = [
        'Aceh', 'Sumatera Utara', 'Sumatera Barat', 'Riau', 'Kepulauan Riau', 'Jambi', 'Sumatera Selatan', 'Kepulauan Bangka Belitung', 'Bengkulu', 'Lampung',
        'DKI Jakarta', 'Jawa Barat', 'Banten', 'Jawa Tengah', 'DI Yogyakarta', 'Jawa Timur', 'Bali', 'Nusa Tenggara Barat', 'Nusa Tenggara Timur',
        'Kalimantan Barat', 'Kalimantan Tengah', 'Kalimantan Selatan', 'Kalimantan Timur', 'Kalimantan Utara', 'Sulawesi Utara', 'Gorontalo', 'Sulawesi Tengah',
        'Sulawesi Barat', 'Sulawesi Selatan', 'Sulawesi Tenggara', 'Maluku', 'Maluku Utara', 'Papua', 'Papua Barat', 'Papua Barat Daya', 'Papua Selatan',
        'Papua Tengah', 'Papua Pegunungan',
    ];

    /** The parts of an address written by the form, in the order they are joined. */
    public const ADDRESS_PARTS = ['street', 'rt', 'rw', 'village', 'district', 'city', 'province', 'postal_code'];

    private const ADDRESS_PATTERN = '/^(?<street>.+?)(?:, RT (?<rt>\d{3})\/RW (?<rw>\d{3}))?, Kel\. (?<village>[^,]+), Kec\. (?<district>[^,]+), (?<city>[^,]+), (?<province>[^,]+) (?<postal_code>\d{5})$/u';

    protected $fillable = [
        'user_id', 'organizational_unit_id', 'manager_id', 'position_id', 'work_shift_id', 'employee_number', 'full_name',
        'preferred_name', 'email', 'phone', 'identity_number', 'birth_date', 'gender',
        'marital_tax_status', 'tax_number', 'bpjs_health_number', 'bpjs_employment_number',
        'employment_type', 'join_date', 'probation_ends_on', 'end_date', 'job_title', 'employment_status',
        'bank_name', 'bank_account_number', 'bank_account_name', 'address', 'photo_path',
    ];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'join_date' => 'date', 'probation_ends_on' => 'date', 'end_date' => 'date'];
    }

    /** Join the address parts the way the form shows them back. @param array<string, ?string> $parts */
    public static function composeAddress(array $parts): ?string
    {
        if (blank($parts['street'] ?? null)) {
            return null;
        }
        $neighbourhood = filled($parts['rt'] ?? null) && filled($parts['rw'] ?? null) ? sprintf(', RT %03d/RW %03d', $parts['rt'], $parts['rw']) : '';

        return "{$parts['street']}{$neighbourhood}, Kel. {$parts['village']}, Kec. {$parts['district']}, {$parts['city']}, {$parts['province']} {$parts['postal_code']}";
    }

    /**
     * The address split for the form. An address written another way (imported) stays whole in the street.
     *
     * @return array<string, ?string>
     */
    public function addressParts(): array
    {
        $empty = array_fill_keys(self::ADDRESS_PARTS, null);
        if (blank($this->address)) {
            return $empty;
        }
        if (preg_match(self::ADDRESS_PATTERN, $this->address, $match)) {
            return array_map(fn (?string $value) => $value === '' ? null : $value, array_intersect_key($match + $empty, $empty));
        }

        return ['street' => $this->address] + $empty;
    }

    /**
     * The next employee number in the format of the latest one: TSA104 is followed by TSA105.
     * Test accounts (UJI-…, TSA-TEST-…) do not count.
     */
    public static function nextNumber(): string
    {
        $pattern = '/^([A-Za-z]+[-\/]?)(\d+)$/';
        $latest = self::withTrashed()->where('employee_number', 'not like', 'UJI-%')->orderByDesc('id')->pluck('employee_number')
            ->first(fn (string $number) => preg_match($pattern, $number));
        if ($latest === null) {
            return 'TSA001';
        }
        preg_match($pattern, $latest, $parts);
        [, $prefix, $digits] = $parts;
        $highest = self::withTrashed()->where('employee_number', 'like', $prefix.'%')->pluck('employee_number')
            ->map(fn (string $number) => preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $number, $found) ? (int) $found[1] : 0)->max();

        return $prefix.str_pad((string) ($highest + 1), strlen($digits), '0', STR_PAD_LEFT);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function subordinates(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'work_shift_id');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function workSites(): BelongsToMany
    {
        return $this->belongsToMany(WorkSite::class, 'employee_work_sites')
            ->withPivot(['id', 'effective_from', 'effective_until'])->withTimestamps();
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_employee');
    }

    public function currentSites(): BelongsToMany
    {
        return $this->workSites()->where('work_sites.is_active', true)
            ->tap(fn (Builder $query) => WorkSite::effectiveOn($query, today()->toDateString()));
    }

    /**
     * Ids of everyone below this employee, direct reports and deeper.
     *
     * @return list<int>
     */
    public function teamIds(): array
    {
        $found = [];
        $level = [$this->id];
        while ($level !== []) {
            $level = self::whereIn('manager_id', $level)->whereNotIn('id', [...$found, $this->id])->pluck('id')->all();
            $found = [...$found, ...$level];
        }

        return $found;
    }

    /** Active employees with no work site in force today: they cannot check in. */
    public function scopeWithoutSite(Builder $query): void
    {
        $query->where('employees.employment_status', 'active')->whereDoesntHave('currentSites');
    }

    /** Active employees without their own work shift. */
    public function scopeWithoutShift(Builder $query): void
    {
        $query->where('employees.employment_status', 'active')->whereNull('employees.work_shift_id');
    }

    /** Everyone for holders of the permission, the whole team for a manager, otherwise nobody. */
    public function scopeVisibleTo(Builder $query, User $user, string $permission = 'hris.employee.view'): void
    {
        if ($user->can($permission)) {
            return;
        }
        $query->whereIn('employees.id', $user->can('hris.team.view') ? ($user->employee?->teamIds() ?? []) : []);
    }

    /** Employed for at least one day inside the range. An expired contract still counts until HR marks it as ended. */
    public function scopeEmployedDuring(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->whereDate('join_date', '<=', $to->toDateString())
            ->where(fn (Builder $inner) => $inner->where('employment_status', 'active')
                ->orWhere(fn (Builder $left) => $left->where('employment_status', 'resigned')->whereDate('end_date', '>=', $from->toDateString())));
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->full_name)) ?: [];

        return mb_strtoupper(mb_substr($words[0] ?? '', 0, 1).mb_substr(count($words) > 1 ? end($words) : '', 0, 1));
    }

    /** Probation was passed on or before this day. Without a recorded date the employee has not passed yet. */
    public function passedProbation(CarbonInterface $on): bool
    {
        return $this->probation_ends_on !== null && $this->probation_ends_on->lte($on);
    }

    /** Length of service, e.g. "2 th 4 bln". */
    public function tenure(): string
    {
        $until = $this->employment_status === 'resigned' && $this->end_date ? $this->end_date : today();
        $months = max(0, (int) CarbonImmutable::parse($this->join_date)->diffInMonths($until));

        return match (true) {
            $months < 1 => '< 1 bln',
            $months < 12 => "{$months} bln",
            $months % 12 === 0 => intdiv($months, 12).' th',
            default => intdiv($months, 12).' th '.($months % 12).' bln',
        };
    }

    /** Days until the contract ends; negative once it has passed. */
    public function contractDaysLeft(): ?int
    {
        if ($this->employment_status !== 'active' || ! $this->end_date) {
            return null;
        }

        return (int) today()->diffInDays($this->end_date, false);
    }
}
