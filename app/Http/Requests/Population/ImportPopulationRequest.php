<?php

namespace App\Http\Requests\Population;

use App\Models\Territory\Municipality;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ImportPopulationRequest extends FormRequest
{
    /** @var array<string, int> */
    private array $municipalityIds = [];

    public function authorize(): bool
    {
        return ($this->user('api')?->can('population.create') && $this->user('api')->can('population.update')) ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'dry_run' => ['required', 'boolean'],
            'rows' => ['required', 'list', 'min:1', 'max:2000'],
            'rows.*.code' => ['required', 'string', 'max:20'],
            'rows.*.area' => ['required', 'in:urban,rural'],
            'rows.*.sex' => ['required', 'in:male,female'],
            'rows.*.by_age' => ['required', 'list', 'size:20'],
            'rows.*.by_age.*' => ['required', 'integer', 'between:0,10000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'rows.*.area' => 'El área debe ser urbana o rural.',
            'rows.*.sex' => 'El sexo debe ser hombre o mujer.',
            'rows.*.by_age.size' => 'Se necesitan los 20 grupos de edad.',
            'rows.*.by_age.*' => 'Cada grupo de edad debe ser un número entero entre 0 y 10.000.000.',
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $rows = $this->input('rows');
                $this->municipalityIds = Municipality::query()
                    ->whereIn('official_code', array_unique(array_column($rows, 'code')))
                    ->pluck('id', 'official_code')->all();
                $seen = [];

                foreach ($rows as $position => $row) {
                    $key = "{$row['code']}|{$row['area']}|{$row['sex']}";

                    if (! isset($this->municipalityIds[$row['code']])) {
                        $validator->errors()->add("rows.{$position}.code", "No existe un municipio con el código {$row['code']}.");
                    } elseif (isset($seen[$key])) {
                        $validator->errors()->add("rows.{$position}.code", 'El municipio, área y sexo están repetidos en el archivo.');
                    } elseif (array_sum($row['by_age']) === 0) {
                        $validator->errors()->add("rows.{$position}.by_age", 'La fila no tiene ninguna persona.');
                    }

                    $seen[$key] = true;
                }
            },
        ];
    }

    /** @return list<array{municipality_id: int, area: string, sex: string, by_age: list<int>}> */
    public function groups(): array
    {
        return array_map(fn (array $row): array => [
            'municipality_id' => $this->municipalityIds[$row['code']],
            'area' => $row['area'],
            'sex' => $row['sex'],
            'by_age' => array_map(intval(...), $row['by_age']),
        ], $this->validated('rows'));
    }
}
