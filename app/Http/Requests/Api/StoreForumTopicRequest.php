<?php

namespace App\Http\Requests\Api;

use App\Models\Module;
use Illuminate\Validation\Rule;

class StoreForumTopicRequest extends ForumRequest
{
    // FR-L32, AB-16: validate topic text and optional unit context.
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
        $module = $this->route('module');
        $moduleId = $module instanceof Module ? $module->getKey() : $module;

        return [
            'content' => ['required', 'string', 'max:'.config('forum.content_max_length')],
            'unit_id' => [
                'nullable',
                'integer',
                Rule::exists('units', 'id')->where('module_id', $moduleId),
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'content' => 'Topik',
            'unit_id' => 'Unit',
        ];
    }

    public function messages(): array
    {
        return [
            'content.required' => ':attribute wajib diisi.',
            'content.string' => ':attribute harus berupa teks.',
            'content.max' => ':attribute maksimal :max karakter.',
            'unit_id.integer' => ':attribute tidak valid.',
            'unit_id.exists' => ':attribute tidak ditemukan pada modul ini.',
        ];
    }
}
