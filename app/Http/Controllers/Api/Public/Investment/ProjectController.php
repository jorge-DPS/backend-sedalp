<?php

namespace App\Http\Controllers\Api\Public\Investment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Investment\Public\IndexProjectRequest;
use App\Http\Resources\Investment\Public\ProjectResource;
use App\Services\Investment\Public\ProjectService;
use Illuminate\Http\JsonResponse;

class ProjectController extends Controller
{
    public function __construct(private readonly ProjectService $projects) {}

    public function index(IndexProjectRequest $request): JsonResponse
    {
        return ProjectResource::collection($this->projects->paginate($request->validated()))
            ->response()->header('Cache-Control', 'no-store');
    }

    public function show(IndexProjectRequest $request, string $project): JsonResponse
    {
        $id = filter_var(ltrim($project, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return (new ProjectResource($this->projects->find($id, $request->validated())))
            ->response()->header('Cache-Control', 'no-store');
    }
}
