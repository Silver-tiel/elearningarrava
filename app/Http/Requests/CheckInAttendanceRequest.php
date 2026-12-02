<?php

namespace App\Http\Requests;

use App\Models\SesiPresensi;
use Illuminate\Foundation\Http\FormRequest;

class CheckInAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('checkIn', SesiPresensi::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'token.required' => 'Token atau QR wajib diisi.',
            'token.string' => 'Token tidak valid.',
            'token.max' => 'Token terlalu panjang.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $nilai = trim((string) $this->input('token', ''));

        if (str_contains($nilai, 'token=')) {
            $query = parse_url($nilai, PHP_URL_QUERY);
            if (is_string($query)) {
                parse_str($query, $param);
                $nilai = trim((string) ($param['token'] ?? $nilai));
            }
        }

        $this->merge(['token' => $nilai]);
    }
}
