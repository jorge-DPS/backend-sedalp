<?php

namespace App\Http\Requests\Population;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePopulationGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('api')?->can('population.update') ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'by_age' => ['required', 'list', 'size:20'],
            'by_age.*' => ['required', 'integer', 'between:0,10000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'by_age.size' => 'Se necesitan los 20 grupos de edad.',
            'by_age.*' => 'Cada grupo de edad debe ser un número entero entre 0 y 10.000.000.',
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && array_sum($this->input('by_age')) === 0) {
                    $validator->errors()->add('by_age', 'Registra al menos una persona o elimina el grupo.');
                }
            },
        ];
    }
}
