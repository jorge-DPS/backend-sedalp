<?php

namespace App\Http\Requests\Territory;

use App\Enums\Territory\BoundaryLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TerritorialBoundaryImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('api');

        return $user !== null && ($user->can('maps.create') || $user->can('maps.update'));
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $rules = ['file' => ['required', 'file', 'extensions:zip,json,geojson', 'max:'.config('maps.max_upload_kb')]];

        if ($this->routeIs('territorial-boundaries.import')) {
            return $rules + ['token' => ['required', 'string', 'max:160000']];
        }

        return $rules + [
            'level' => ['required', Rule::enum(BoundaryLevel::class)],
            'mode' => ['required', Rule::in(['complete', 'individual'])],
            'territory_id' => ['required_if:mode,individual', 'prohibited_unless:mode,individual', 'integer', 'min:1'],
            'name_attribute' => ['sometimes', 'string', 'max:80'],
            'code_attribute' => ['sometimes', 'nullable', 'string', 'max:80'],
            'matches' => ['sometimes', 'array', 'max:500'],
            'matches.*' => ['required', 'integer', 'min:1'],
        ];
    }
}
