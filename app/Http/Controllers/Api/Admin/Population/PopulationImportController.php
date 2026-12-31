<?php

namespace App\Http\Controllers\Api\Admin\Population;

use App\Http\Controllers\Controller;
use App\Http\Requests\Population\ImportPopulationRequest;
use App\Models\Population\Census;
use App\Services\Population\CensusAdministrationService;
use Illuminate\Http\JsonResponse;

class PopulationImportController extends Controller
{
    public function __invoke(ImportPopulationRequest $request, Census $census, CensusAdministrationService $administration): JsonResponse
    {
        $groups = $request->groups();
        $summary = $administration->summary($census, $groups);
        $save = ! $request->boolean('dry_run');

        if ($save) {
            $administration->replace($census, $groups);
        }

        return response()->json(['data' => [...$summary, 'saved' => $save]]);
    }
}
