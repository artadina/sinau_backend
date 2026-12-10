<?php

namespace App\Http\Requests\Api;

class StoreForumReplyRequest extends ForumRequest
{
    // FR-L33, AB-16: validate plain-text replies to a topic.
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizeText('content');
    }

    public function rules(): array
    {
        return ['content' => ['required', 'string', 'max:'.config('forum.content_max_length')]];
    }

    public function attributes(): array
    {
        return ['content' => 'Balasan'];
    }

    public function messages(): array
    {
        return [
            'content.required' => ':attribute wajib diisi.',
            'content.string' => ':attribute harus berupa teks.',
            'content.max' => ':attribute maksimal :max karakter.',
        ];
    }
}
