<?php

namespace App\Http\Requests\Population;

use App\Models\Population\Census;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCensusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('api')?->can('population.create') ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:1900,2100', Rule::unique(Census::class, 'year')],
            'reference_date' => ['required', 'date_format:Y-m-d'],
            'source' => ['required', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['year.unique' => 'Ya existe un censo de este año.'];
    }
}
