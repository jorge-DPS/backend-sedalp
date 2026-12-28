<?php

use App\Models\Population\Census;
use App\Models\Population\CensusMedianAge;
use App\Models\Population\CensusPopulation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function insertCensusRow(Model $model, array $attributes): bool
{
    return DB::transaction(fn (): bool => DB::table($model->getTable())->insert([
        ...collect($model->getAttributes())->except('id')->all(),
        ...$attributes,
    ]));
}

it('la base de datos rechaza valores de población fuera del dominio', function (array $attributes) {
    $population = CensusPopulation::factory()->create(['age_from' => 20]);

    expect(fn () => insertCensusRow($population, ['age_from' => 25, ...$attributes]))->toThrow(QueryException::class);
})->with([
    'área total, que se obtiene sumando' => [['area' => 'total']],
    'sexo total, que se obtiene sumando' => [['sex' => 'total']],
    'edad que no inicia un grupo quinquenal' => [['age_from' => 23]],
    'edad mayor al último grupo' => [['age_from' => 100]],
    'población negativa' => [['population' => -1]],
    'municipio inexistente' => [['municipality_id' => 999999]],
    'censo inexistente' => [['census_id' => 999999]],
]);

it('la base de datos impide repetir un grupo de población', function () {
    $population = CensusPopulation::factory()->create();

    expect(fn () => insertCensusRow($population, ['population' => 1]))->toThrow(QueryException::class);
});

it('la base de datos rechaza edades medianas repetidas o fuera del dominio', function (array $attributes) {
    $medianAge = CensusMedianAge::factory()->create();

    expect(fn () => insertCensusRow($medianAge, $attributes))->toThrow(QueryException::class);
})->with([
    'grupo repetido' => [[]],
    'área desconocida' => [['area' => 'otra']],
    'sexo desconocido' => [['sex' => 'otro']],
    'edad imposible' => [['sex' => 'male', 'median_age' => 121]],
]);

it('la base de datos impide repetir un año censal y borrar un censo con datos', function () {
    $census = CensusPopulation::factory()->create()->census;

    expect(fn () => DB::transaction(fn () => Census::factory()->create(['year' => $census->year])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $census->delete()))->toThrow(QueryException::class);
});
