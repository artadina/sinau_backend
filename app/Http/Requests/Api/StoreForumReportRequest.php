<?php

namespace App\Http\Requests\Api;

class StoreForumReportRequest extends ForumRequest
{
    // FR-L35, AB-16: reports require a non-empty reason.
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->trimText('reason');
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string']];
    }

    public function attributes(): array
    {
        return ['reason' => 'Alasan laporan'];
    }

    public function messages(): array
    {
        return [
            'reason.required' => ':attribute wajib diisi.',
            'reason.string' => ':attribute harus berupa teks.',
        ];
    }
}
