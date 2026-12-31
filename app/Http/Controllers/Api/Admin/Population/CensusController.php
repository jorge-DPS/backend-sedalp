<?php

namespace App\Http\Controllers\Api\Admin\Population;

use App\Http\Controllers\Controller;
use App\Http\Requests\Population\StoreCensusRequest;
use App\Http\Requests\Population\UpdateCensusRequest;
use App\Http\Resources\Population\CensusResource;
use App\Models\Population\Census;
use App\Services\Population\CensusAdministrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CensusController extends Controller
{
    public function __construct(private readonly CensusAdministrationService $administration) {}

    public function index(): AnonymousResourceCollection
    {
        return CensusResource::collection(
            Census::query()->withSum('populations', 'population')->orderByDesc('year')->get()
        );
    }

    public function store(StoreCensusRequest $request): JsonResponse
    {
        return (new CensusResource(Census::create($request->validated())))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Census $census): JsonResponse
    {
        return response()->json(['data' => [
            ...(new CensusResource($census->loadSum('populations', 'population')))->resolve(),
            'groups' => $this->administration->groups($census)->get($census->id, []),
            'municipalities' => $this->administration->municipalities($census),
        ]]);
    }

    public function update(UpdateCensusRequest $request, Census $census): CensusResource
    {
        $census->update($request->validated());

        return new CensusResource($census->refresh()->loadSum('populations', 'population'));
    }

    public function destroy(Census $census): Response
    {
        abort_if($census->populations()->exists() || $census->medianAges()->exists(), 409,
            'El censo tiene información registrada y no se puede eliminar.');

        $census->delete();

        return response()->noContent();
    }
}
