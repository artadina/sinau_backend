<?php

namespace App\Http\Requests\Admin;

// FR-A02, AC-73: add workflow status filtering to the module-list filters.
class AdminModuleListFiltersRequest extends AdminModuleFiltersRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'status' => ['nullable', 'in:all,draft,submitted,revision_required,approved,published,archived'],
            'active_period' => ['nullable', 'in:all,active,ended'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'status.in' => 'Status modul yang dipilih tidak valid.',
            'active_period.in' => 'Pilihan periode aktif tidak valid.',
        ];
    }

    public function filters(): array
    {
        return parent::filters() + [
            'status' => $this->validated()['status'] ?? 'all',
            'active_period' => $this->validated()['active_period'] ?? 'all',
        ];
    }
}
