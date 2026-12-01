<?php

namespace App\Http\Requests\Investment;

class ShowProjectRequest extends IndexProjectRequest
{
    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return ['fiscal_year' => parent::rules()['fiscal_year']];
    }
}
