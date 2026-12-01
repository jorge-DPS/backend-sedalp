<?php

namespace App\Http\Resources\Investment;

use App\Models\Investment\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Project */
class AnnualBudgetResource extends JsonResource
{
    /** @return array{fiscal_year: int, recorded: bool, availability_status: ?string, amount_bob: ?string} */
    public function toArray(Request $request): array
    {
        $budget = $this->budgets->first();

        return [
            'fiscal_year' => $request->integer('fiscal_year'),
            'recorded' => $budget !== null,
            'availability_status' => $budget?->availability_status->value,
            'amount_bob' => $budget?->amount_bob,
        ];
    }
}
