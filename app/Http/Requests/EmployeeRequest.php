<?php

namespace App\Http\Requests;

use App\Http\Controllers\EmployeePhotoController;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\Position;
use App\Models\WorkShift;
use App\Models\WorkSite;
use App\Services\ProjectRequirements;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('hris.employee.manage');
    }

    /** Numbers are kept as digits only; phone numbers as 08…; names and the email tidied. */
    protected function prepareForValidation(): void
    {
        $digits = fn (?string $value) => $value === null ? null : (preg_replace('/\D+/', '', $value) ?: null);
        $phone = $digits($this->input('phone'));
        if ($phone !== null && str_starts_with($phone, '62')) {
            $phone = '0'.substr($phone, 2);
        } elseif ($phone !== null && str_starts_with($phone, '8')) {
            $phone = '0'.$phone;
        }
        $tidy = fn (?string $value) => $value === null ? null : (trim((string) preg_replace('/\s+/', ' ', $value)) ?: null);

        $this->merge([
            'employee_number' => $tidy(mb_strtoupper((string) $this->input('employee_number'))),
            'full_name' => $tidy($this->input('full_name')),
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->input('email'))) : null,
            'phone' => $phone, 'identity_number' => $digits($this->input('identity_number')), 'tax_number' => $digits($this->input('tax_number')),
            'bpjs_health_number' => $digits($this->input('bpjs_health_number')), 'bpjs_employment_number' => $digits($this->input('bpjs_employment_number')),
            'bank_account_number' => $digits($this->input('bank_account_number')),
            'bank_account_name' => $tidy($this->input('bank_account_name')) ?? ($this->route('employee') && $digits($this->input('bank_account_number')) ? $tidy($this->input('full_name')) : null),
            'address_rt' => $digits($this->input('address_rt')), 'address_rw' => $digits($this->input('address_rw')),
            'address_postal_code' => $digits($this->input('address_postal_code')),
        ] + collect(['address_street', 'address_village', 'address_district', 'address_city'])->mapWithKeys(fn (string $key) => [$key => $tidy($this->input($key))])->all());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $employee = $this->route('employee');
        $position = filter_var($this->input('position_id'), FILTER_VALIDATE_INT) ? Position::find($this->input('position_id')) : null;
        $requiredOnCreate = $employee ? 'nullable' : 'required';
        $managerRequired = $position?->requiresSupervisor()
            && (! $employee || (int) $employee->position_id !== $position->id || ($this->has('manager_id') && $employee->manager_id !== null));

        return [
            'employee_number' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9\-\/.]*$/', Rule::unique('employees')->ignore($employee)],
            'full_name' => ['required', 'string', 'min:3', 'max:100', "regex:/^[\\pL\\s.,'\\-]+$/u"],
            'preferred_name' => ['nullable', 'string', 'max:255'],
            'position_id' => ['required', 'integer', Rule::exists('positions', 'id')->where(fn ($query) => $query->where('is_active', true)->when($employee?->position_id, fn ($inner, int $current) => $inner->orWhere('id', $current))), $this->levelCIsFree(...)],
            'organizational_unit_id' => ['required', 'integer', 'exists:organizational_units,id', $this->unitMatchesPosition(...)],
            'manager_id' => ['bail', $managerRequired ? 'required' : 'nullable', 'integer',
                Rule::notIn($employee ? [$employee->id, ...$employee->teamIds()] : []),
                fn (string $attribute, mixed $value, Closure $fail) => $this->matchesSupervisor($position, $employee, $value, $fail)],
            'work_shift_id' => [$requiredOnCreate, 'integer', Rule::exists(WorkShift::class, 'id')->where(fn ($query) => $query->where('is_active', true)
                ->when($employee?->work_shift_id, fn ($inner, int $current) => $inner->orWhere('id', $current)))],
            'work_site_ids' => [$requiredOnCreate, 'array', ...($employee ? [] : ['min:1'])],
            'work_site_ids.*' => ['integer', Rule::exists(WorkSite::class, 'id')->where('is_active', true)],
            'project_id' => app(ProjectRequirements::class)->rules('employee'),
            'recruitment_candidate_id' => [$employee ? 'prohibited' : 'nullable', 'integer', Rule::exists('recruitment_candidates', 'id')->where('status', 'new')],
            'employment_type' => ['required', Rule::in(array_keys(Employee::TYPES))],
            'employment_status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'join_date' => ['required', 'date'],
            'probation_ends_on' => ['nullable', 'date', 'after_or_equal:join_date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:join_date', Rule::requiredIf(
                $this->input('employment_status') === 'resigned' || in_array($this->input('employment_type'), ['contract', 'intern'], true)
            )],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'regex:/^08[1-9]\d{7,10}$/'],
            'gender' => ['nullable', Rule::in(array_keys(Employee::GENDERS))],
            'birth_date' => ['nullable', 'date', 'after:1940-01-01', 'before_or_equal:'.today()->subYears(15)->toDateString()],
            ...$this->addressRules(),
            'identity_number' => [$requiredOnCreate, 'digits:16', 'regex:/^(1[1-9]|[2-9]\d)\d{14}$/', Rule::unique('employees')->ignore($employee)],
            'marital_tax_status' => ['nullable', Rule::in(Employee::TAX_STATUSES)],
            'tax_number' => ['nullable', 'regex:/^(\d{15}|\d{16})$/'],
            'bpjs_health_number' => ['nullable', 'digits:13'],
            'bpjs_employment_number' => ['nullable', 'digits_between:8,11'],
            'bank_name' => [$requiredOnCreate, Rule::in([...array_keys(Employee::BANKS), ...array_filter([$employee?->bank_name])])],
            'bank_account_number' => [$requiredOnCreate, 'digits_between:6,20', 'required_with:bank_name'],
            'bank_account_name' => [$requiredOnCreate, 'string', 'max:100', "regex:/^[\\pL\\s.,'\\-]+$/u", 'required_with:bank_account_number'],
            'photo' => EmployeePhotoController::RULES,
        ];
    }

    private function matchesSupervisor(?Position $position, ?Employee $employee, mixed $value, Closure $fail): void
    {
        if (! $position || ($employee && (int) $employee->position_id === $position->id && (int) $employee->manager_id === (int) $value)) {
            return;
        }
        if (! $position->parent_id || ! Employee::whereKey($value)->where('employment_status', 'active')->where('position_id', $position->parent_id)->exists()) {
            $fail($position->parent_id
                ? 'Pilih karyawan aktif yang memegang jabatan atasan langsung sesuai struktur organisasi.'
                : 'Jabatan ini belum memiliki jabatan atasan langsung di struktur organisasi.');
        }
    }

    /**
     * The address is written in parts. Leaving an imported address untouched keeps it as it was.
     *
     * @return array<string, array<int, mixed>>
     */
    private function addressRules(): array
    {
        if ($this->keepsImportedAddress()) {
            return [];
        }
        $needed = ['nullable', 'required_with:address_street'];

        return [
            'address_street' => ['nullable', 'string', 'min:5', 'max:200'],
            'address_rt' => ['nullable', 'digits_between:1,3', 'required_with:address_rw'],
            'address_rw' => ['nullable', 'digits_between:1,3', 'required_with:address_rt'],
            'address_village' => [...$needed, 'string', 'max:80'],
            'address_district' => [...$needed, 'string', 'max:80'],
            'address_city' => [...$needed, 'string', 'max:80'],
            'address_province' => [...$needed, Rule::in(Employee::PROVINCES)],
            'address_postal_code' => [...$needed, 'digits:5'],
        ];
    }

    private function keepsImportedAddress(): bool
    {
        $employee = $this->route('employee');
        $parts = $employee?->addressParts();

        return $parts !== null && filled($employee->address) && $parts['street'] === $employee->address
            && $this->input('address_street') === $employee->address
            && collect(Employee::ADDRESS_PARTS)->except(0)->every(fn (string $part) => blank($this->input('address_'.$part)));
    }

    /** A level C position someone else holds cannot be given to a second person. Its own holder keeps it. */
    private function levelCIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $employee = $this->route('employee');
        $position = Position::find($value);
        if (! $position?->isLevelC() || (int) $employee?->position_id === $position->id) {
            return;
        }
        if ($holder = $position->holderOtherThan($employee)) {
            $fail("Jabatan {$position->name} sudah diisi {$holder->full_name}. Jabatan level C hanya untuk satu orang; pindahkan dulu pemegangnya bila ingin diganti.");
        }
    }

    /**
     * A position set up in a unit takes its people into that unit. Choosing another unit is refused, rather than
     * quietly replaced, so the person editing knows to pick another position or move the position first.
     */
    private function unitMatchesPosition(string $attribute, mixed $value, Closure $fail): void
    {
        $position = Position::with('unit')->find($this->input('position_id'));
        if (! $position?->unit || (int) $value === $position->unit->id) {
            return;
        }
        $chosen = OrganizationalUnit::find($value)?->name ?? 'ini';
        $fail("Jabatan {$position->name} terdaftar di unit {$position->unit->name}, bukan {$chosen}. Pilih unit {$position->unit->name}, pilih jabatan yang ada di unit {$chosen}, atau ubah dulu unit jabatan {$position->name} di Pengaturan › Jabatan & unit.");
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'project_id.required' => 'Pilih project untuk karyawan.',
            'end_date.required' => 'Isi tanggal berakhir untuk karyawan kontrak, magang, atau yang sudah resign.',
            'probation_ends_on.after_or_equal' => 'Tanggal lulus probation tidak boleh sebelum tanggal bergabung.',
            'manager_id.not_in' => 'Atasan tidak boleh karyawan itu sendiri atau bawahannya.',
            'manager_id.required' => 'Pilih atasan langsung sesuai struktur Jabatan & unit.',
            'identity_number.required' => 'Isi NIK sesuai KTP.',
            'work_shift_id.required' => 'Pilih jam kerja karyawan.',
            'work_site_ids.required' => 'Pilih minimal satu lokasi absen.',
            'work_site_ids.min' => 'Pilih minimal satu lokasi absen.',
            'work_site_ids.*.exists' => 'Pilih lokasi absen yang masih aktif.',
            'bank_name.required' => 'Pilih bank.',
            'bank_account_number.required' => 'Isi nomor rekening.',
            'bank_account_name.required' => 'Isi nama pemilik rekening.',
            'identity_number.digits' => 'NIK harus 16 angka.',
            'identity_number.regex' => 'NIK tidak sesuai format: dua angka pertama adalah kode provinsi (11–94).',
            'identity_number.unique' => 'NIK ini sudah dipakai karyawan lain.',
            'employee_number.regex' => 'NIP hanya huruf besar, angka, dan tanda - / . (contoh: TSA105).',
            'employee_number.unique' => 'NIP ini sudah dipakai.',
            'full_name.regex' => 'Nama hanya boleh huruf, spasi, titik, koma, apostrof, dan tanda hubung.',
            'bank_account_name.regex' => 'Nama pemilik rekening hanya boleh huruf, spasi, titik, koma, apostrof, dan tanda hubung.',
            'phone.regex' => 'Nomor HP harus nomor Indonesia yang diawali 08 (atau +62), 10–13 angka. Contoh: 0812 3456 7890.',
            'email.email' => 'Format email tidak benar. Contoh: nama@perusahaan.co.id.',
            'birth_date.before_or_equal' => 'Umur karyawan minimal 15 tahun.',
            'birth_date.after' => 'Tanggal lahir tidak masuk akal.',
            'tax_number.regex' => 'NPWP harus 15 angka (format lama 99.999.999.9-999.999) atau 16 angka (NIK).',
            'bpjs_health_number.digits' => 'Nomor BPJS Kesehatan harus 13 angka.',
            'bpjs_employment_number.digits_between' => 'Nomor BPJS Ketenagakerjaan (KPJ) harus 8–11 angka.',
            'bank_name.in' => 'Pilih bank dari daftar.',
            'bank_account_number.digits_between' => 'Nomor rekening harus 6–20 angka.',
            'bank_account_number.required_with' => 'Isi nomor rekening untuk bank yang dipilih.',
            'bank_account_name.required_with' => 'Isi nama pemilik rekening.',
            'address_street.min' => 'Tulis nama jalan atau kampung dan nomor rumah.',
            'address_village.required_with' => 'Isi kelurahan atau desa.',
            'address_district.required_with' => 'Isi kecamatan.',
            'address_city.required_with' => 'Isi kota atau kabupaten.',
            'address_province.required_with' => 'Pilih provinsi.',
            'address_province.in' => 'Pilih provinsi dari daftar.',
            'address_postal_code.required_with' => 'Isi kode pos.',
            'address_postal_code.digits' => 'Kode pos harus 5 angka.',
            'address_rt.required_with' => 'Isi RT bila RW diisi.',
            'address_rw.required_with' => 'Isi RW bila RT diisi.',
            'position_id.required' => 'Pilih jabatan.',
            'position_id.exists' => 'Jabatan ini tidak ada atau sudah tidak dipakai.',
        ];
    }

    /**
     * The validated fields, with job_title set to the chosen position so payslips, exports and the app keep reading it.
     *
     * @return array<string, mixed>
     */
    public function employeeData(): array
    {
        $validated = $this->validated();
        $data = Arr::except($validated, ['work_site_ids', 'project_id', 'recruitment_candidate_id', 'photo', ...array_map(fn (string $part) => 'address_'.$part, Employee::ADDRESS_PARTS)]);
        if (! $this->keepsImportedAddress()) {
            $data['address'] = Employee::composeAddress(collect(Employee::ADDRESS_PARTS)->mapWithKeys(fn (string $part) => [$part => $validated['address_'.$part] ?? null])->all());
        }
        if (strlen((string) ($data['tax_number'] ?? '')) === 15) {
            $data['tax_number'] = preg_replace('/^(\d{2})(\d{3})(\d{3})(\d)(\d{3})(\d{3})$/', '$1.$2.$3.$4-$5.$6', $data['tax_number']);
        }

        return $data + ['job_title' => Position::find($data['position_id'])?->name];
    }

    /** @return list<int> */
    public function siteIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->validated('work_site_ids') ?? [])));
    }
}
