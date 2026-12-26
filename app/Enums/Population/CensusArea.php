<?php

namespace App\Enums\Population;

enum CensusArea: string
{
    /** Solo existe en la edad mediana: en población el total se obtiene sumando. */
    case TOTAL = 'total';
    case URBAN = 'urban';
    case RURAL = 'rural';
}
