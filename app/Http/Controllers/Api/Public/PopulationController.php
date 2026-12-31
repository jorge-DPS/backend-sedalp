<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Services\Population\PopulationService;
use Illuminate\Http\JsonResponse;

class PopulationController extends Controller
{
    public function __invoke(PopulationService $population): JsonResponse
    {
        return response()->json(['data' => $population->department(), 'meta' => $population->metadata()], 200, ['Cache-Control' => 'no-store']);
    }

    /** Sexo y edades de cada municipio; sumados dan cualquier provincia o región. */
    public function municipalities(PopulationService $population): JsonResponse
    {
        return response()->json(['data' => $population->municipalAges()], 200, ['Cache-Control' => 'no-store']);
    }
}
