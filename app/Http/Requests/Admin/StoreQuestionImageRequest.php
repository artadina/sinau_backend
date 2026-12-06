<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreQuestionImageRequest extends FormRequest
{
    // FR-A05, FR-A11, AC-62: validate uploaded question images before private storage.
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimetypes:image/jpeg,image/png', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return ['image' => 'Gambar soal'];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib dipilih.',
            'file' => ':attribute tidak dapat dibaca.',
            'mimetypes' => ':attribute harus berformat JPG, JPEG, atau PNG.',
            'max' => ':attribute maksimal 10 MB.',
        ];
    }
}
