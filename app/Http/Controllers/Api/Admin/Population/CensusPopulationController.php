<?php

namespace App\Http\Controllers\Api\Admin\Population;

use App\Http\Controllers\Controller;
use App\Http\Requests\Population\UpdatePopulationGroupRequest;
use App\Http\Resources\Territory\MunicipalityResource;
use App\Models\Population\Census;
use App\Models\Territory\Municipality;
use App\Services\Population\CensusAdministrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class CensusPopulationController extends Controller
{
    public function __construct(private readonly CensusAdministrationService $administration) {}

    /** Población del municipio en todos los censos. */
    public function show(Municipality $municipality): JsonResponse
    {
        $groups = $this->administration->groups(municipality: $municipality);

        return response()->json(['data' => [
            'municipality' => new MunicipalityResource($municipality->load(['region', 'province'])),
            'censuses' => Census::query()->orderBy('year')->get()->map(fn (Census $census): array => [
                'id' => $census->id,
                'year' => $census->year,
                'source' => $census->source,
                'groups' => $groups->get($census->id, []),
            ]),
        ]]);
    }

    /** Crea el grupo si aún no existe. */
    public function update(UpdatePopulationGroupRequest $request, Census $census, Municipality $municipality, string $area, string $sex): JsonResponse
    {
        $byAge = array_map(intval(...), $request->validated('by_age'));
        $this->administration->replace($census, [['municipality_id' => $municipality->id, 'area' => $area, 'sex' => $sex, 'by_age' => $byAge]]);

        return response()->json(['data' => ['area' => $area, 'sex' => $sex, 'population' => array_sum($byAge), 'by_age' => $byAge]]);
    }

    public function destroy(Census $census, Municipality $municipality, string $area, string $sex): Response
    {
        $deleted = $census->populations()->where(['municipality_id' => $municipality->id, 'area' => $area, 'sex' => $sex])->delete();
        abort_if($deleted === 0, 404);

        return response()->noContent();
    }
}
