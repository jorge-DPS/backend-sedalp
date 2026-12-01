<?php

namespace App\Http\Requests\Investment;

use Illuminate\Validation\Rule;

class DashboardRequest extends IndexProjectRequest
{
    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['sort_by'], $rules['sort_direction']);

        if ($this->route('territoryType') !== null) {
            $rules['territorial_scope'] = ['sometimes', Rule::in(['department', 'filtered'])];
            if ($this->input('territorial_scope', 'department') === 'department') {
                $rules['region_id'][0] = 'sometimes';
            }
        }

        return $rules;
    }
}
