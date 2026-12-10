<?php

namespace App\Http\Requests;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PersonalProfileRequest extends FormRequest
{
    public const EDITABLE = ['preferred_name', 'phone', 'email', 'address', 'gender'];

    public function authorize(): bool
    {
        return $this->user()?->employee?->employment_status === 'active';
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');
        if (is_string($phone)) {
            $phone = preg_replace('/[\s()+.-]+/', '', $phone);
            if (str_starts_with($phone, '62')) {
                $phone = '0'.substr($phone, 2);
            } elseif (str_starts_with($phone, '8')) {
                $phone = '0'.$phone;
            }
            $this->merge(['phone' => $phone ?: null]);
        }
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        return [
            'preferred_name' => ['nullable', 'string', 'max:100', "regex:/^[\pL\s.,'\-]+$/u"],
            'phone' => ['nullable', 'regex:/^08[1-9]\d{7,10}$/'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'gender' => ['nullable', Rule::in(array_keys(Employee::GENDERS))],
            'birth_date' => ['prohibited'],
            'identity_number' => ['prohibited'],
            'bank_account_number' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'preferred_name.regex' => 'Isi nama panggilan dengan huruf, spasi, atau tanda baca nama.',
            'phone.regex' => 'Isi nomor HP yang diawali 08 atau +62 dengan 10–13 angka.',
        ];
    }

    public function attributes(): array
    {
        return ['phone' => 'nomor HP', 'email' => 'email pribadi', 'address' => 'alamat', 'preferred_name' => 'nama panggilan', 'gender' => 'jenis kelamin'];
    }

    public function saveProfile(): void
    {
        $this->user()->employee->update($this->safe()->only(self::EDITABLE));
    }
}
