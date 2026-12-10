<?php

namespace App\Http\Requests\Api;

class VerifyCertificateRequest extends ApiFormRequest
{
    // FR-L36, AC-63: accept only the two public verification credentials.
    public function rules(): array
    {
        return [
            'certificate_number' => ['required', 'string', 'max:40'],
            'verification_code' => ['required', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'certificate_number.required' => 'Nomor sertifikat wajib diisi.',
            'certificate_number.string' => 'Nomor sertifikat harus berupa teks.',
            'certificate_number.max' => 'Nomor sertifikat terlalu panjang.',
            'verification_code.required' => 'Kode verifikasi wajib diisi.',
            'verification_code.string' => 'Kode verifikasi harus berupa teks.',
            'verification_code.max' => 'Kode verifikasi terlalu panjang.',
        ];
    }
}
