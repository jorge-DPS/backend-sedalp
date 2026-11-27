<?php

namespace App\Http\Requests\Investment;

use App\Enums\Investment\InvestmentCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class SaveInvestmentCatalogRequest extends FormRequest
{
    private ?Model $catalogEntry = null;

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        /** @var InvestmentCatalog $catalog */
        $catalog = $this->route('catalog');
        $entry = $this->route('entry') === null ? null : $this->entry($catalog);
        $required = $entry === null ? ['required'] : ['sometimes', 'required'];
        $nameLength = match ($catalog) {
            InvestmentCatalog::INSTITUTIONS, InvestmentCatalog::STRATEGIC_AXES => 200,
            InvestmentCatalog::SECTORS, InvestmentCatalog::INTERVENTION_TYPES => 150,
            InvestmentCatalog::PROJECT_STATUSES => 100,
        };

        $rules = [
            'name' => [...$required, 'string', 'max:'.$nameLength],
            'active' => ['sometimes', 'boolean'],
        ];

        if ($catalog !== InvestmentCatalog::INSTITUTIONS) {
            $rules['name'][] = $this->unique($catalog, 'name', $entry);
        }

        if ($catalog === InvestmentCatalog::INSTITUTIONS || $catalog === InvestmentCatalog::PROJECT_STATUSES) {
            $rules['code'] = [
                ...$required, 'string', $catalog === InvestmentCatalog::INSTITUTIONS ? 'max:20' : 'max:50',
                $this->unique($catalog, 'code', $entry),
            ];
        }

        if ($catalog === InvestmentCatalog::PROJECT_STATUSES) {
            $rules['traffic_light'] = [...$required, Rule::in(['green', 'amber', 'red'])];
        }

        return $rules;
    }

    public function entry(InvestmentCatalog $catalog): Model
    {
        return $this->catalogEntry ??= $catalog->findEntry($this->route('entry'));
    }

    private function unique(InvestmentCatalog $catalog, string $field, ?Model $entry): Unique
    {
        $rule = Rule::unique($catalog->model(), $field);

        return $entry === null ? $rule : $rule->ignore($entry);
    }
}
