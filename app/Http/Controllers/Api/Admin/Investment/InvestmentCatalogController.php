<?php

namespace App\Http\Controllers\Api\Admin\Investment;

use App\Enums\Investment\InvestmentCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Investment\SaveInvestmentCatalogRequest;
use App\Http\Resources\Investment\InvestmentCatalogResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class InvestmentCatalogController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $catalogs = [];
        foreach (InvestmentCatalog::cases() as $catalog) {
            $model = $catalog->model();
            $catalogs[$catalog->value] = InvestmentCatalogResource::collection($model::query()->where('active', true)->orderBy('name')->get());
        }

        return response()->json(['data' => $catalogs]);
    }

    public function index(InvestmentCatalog $catalog): AnonymousResourceCollection
    {
        $model = $catalog->model();

        return InvestmentCatalogResource::collection($model::query()->orderBy('name')->orderBy('id')->paginate(50));
    }

    public function show(InvestmentCatalog $catalog, string $entry): InvestmentCatalogResource
    {
        return new InvestmentCatalogResource($catalog->findEntry($entry));
    }

    public function store(SaveInvestmentCatalogRequest $request, InvestmentCatalog $catalog): InvestmentCatalogResource
    {
        $model = $catalog->model();

        return $this->save(new $model, $request->validated());
    }

    public function update(SaveInvestmentCatalogRequest $request, InvestmentCatalog $catalog): InvestmentCatalogResource
    {
        $entry = $request->entry($catalog);
        $data = $request->validated();

        return DB::transaction(function () use ($entry, $data): InvestmentCatalogResource {
            $current = $entry->newQuery()->lockForUpdate()->findOrFail($entry->getKey());

            return $this->save($current, $data);
        }, 3);
    }

    /** @param array<string, mixed> $data */
    private function save(Model $entry, array $data): InvestmentCatalogResource
    {
        try {
            $entry->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            abort(409, 'El nombre o código ya está registrado en este catálogo.');
        }

        return new InvestmentCatalogResource($entry);
    }
}
