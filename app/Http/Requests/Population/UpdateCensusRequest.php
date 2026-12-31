<?php

namespace App\Http\Requests\Population;

use App\Models\Population\Census;
use Illuminate\Validation\Rule;

class UpdateCensusRequest extends StoreCensusRequest
{
    public function authorize(): bool
    {
        return $this->user('api')?->can('population.update') ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'year' => ['sometimes', 'required', 'integer', 'between:1900,2100', Rule::unique(Census::class, 'year')->ignore($this->route('census'))],
            'reference_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'source' => ['sometimes', 'required', 'string', 'max:200'],
        ];
    }
}
