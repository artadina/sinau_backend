<?php

namespace App\Http\Requests\Admin;

use App\Services\ForumContentSanitizer;
use Illuminate\Foundation\Http\FormRequest;

class StoreForumReplyRequest extends FormRequest
{
    // FR-A13, AB-16
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $content = $this->input('content');
        if (is_string($content)) {
            $this->merge(['content' => app(ForumContentSanitizer::class)->sanitize($content)]);
        }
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
