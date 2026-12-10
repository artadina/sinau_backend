<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

// FR-A10, AC-71, AC-73: keep dashboard and module-list filters consistent.
class AdminModuleFiltersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'owner' => ['nullable', 'in:all,mine,others'],
            'popularity' => ['nullable', 'in:all,most,least'],
            'search' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'owner.in' => 'Pilihan kepemilikan modul tidak valid.',
            'popularity.in' => 'Urutan popularitas modul tidak valid.',
            'search.string' => 'Pencarian nama modul tidak valid.',
            'search.max' => 'Pencarian nama modul maksimal 150 karakter.',
        ];
    }

    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'owner' => $validated['owner'] ?? 'all',
            'popularity' => $validated['popularity'] ?? 'all',
            'search' => $validated['search'] ?? '',
        ];
    }
}
