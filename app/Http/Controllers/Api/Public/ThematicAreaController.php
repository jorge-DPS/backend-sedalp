<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\Content\Public\ThematicAreaResource;
use App\Models\Content\ThematicArea;
use Illuminate\Http\JsonResponse;

class ThematicAreaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $thematicAreas = ThematicArea::query()->publiclyAvailable()->orderBy('sort_order')->orderBy('id')->get();

        return ThematicAreaResource::collection($thematicAreas)->response()->header('Cache-Control', 'no-store');
    }
}
