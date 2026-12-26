<?php

namespace App\Enums\Population;

enum CensusSex: string
{
    /** Solo existe en la edad mediana: en población el total se obtiene sumando. */
    case TOTAL = 'total';
    case MALE = 'male';
    case FEMALE = 'female';
}
