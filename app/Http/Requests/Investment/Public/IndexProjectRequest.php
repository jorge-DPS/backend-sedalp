<?php

namespace App\Http\Requests\Investment\Public;

use App\Http\Requests\Investment\IndexProjectRequest as AdminIndexProjectRequest;
use App\Models\Investment\Project;
use App\Models\Territory\Region;
use Closure;
use Illuminate\Validation\Rule;

class IndexProjectRequest extends AdminIndexProjectRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['per_page'] = ['sometimes', 'integer', 'between:1,50'];
        $rules['fiscal_year'] = ['sometimes', 'integer', 'between:1900,2100'];
        $rules['region_id'] = ['sometimes', 'integer', Rule::exists(Region::class, 'id')->withoutTrashed()];

        foreach (['institution_id', 'sector_id', 'strategic_axis_id', 'intervention_type_id', 'project_status_id'] as $field) {
            $rules[$field] = [
                'bail', 'sometimes', 'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($field): void {
                    if (! Project::query()->publiclyAvailable()->where($field, $value)->exists()) {
                        $fail('validation.exists')->translate();
                    }
                },
            ];
        }

        return $rules;
    }
}
