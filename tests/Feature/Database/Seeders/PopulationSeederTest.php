<?php

use App\Models\Content\ThematicArea;
use App\Models\Population\Census;
use App\Models\Population\CensusMedianAge;
use App\Models\Population\CensusPopulation;
use App\Models\Territory\Municipality;
use Database\Seeders\Population\PopulationSeeder;
use Database\Seeders\Territory\TerritoryCatalogSeeder;
use Database\Seeders\ThematicAreaSeeder;
use Illuminate\Support\Facades\DB;

it('carga los tres censos completos con los totales del INE en cada nivel', function (): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);

    expect(Census::orderBy('year')->pluck('year')->all())->toBe([2001, 2012, 2024])
        ->and(CensusPopulation::count())->toBe(14010)
        ->and(CensusMedianAge::count())->toBe(1845)
        ->and(Municipality::whereNotNull('official_code')->count())->toBe(87);

    $population = fn (int $year) => CensusPopulation::query()
        ->whereRelation('census', 'year', $year);

    // Departamento
    expect((int) $population(2001)->sum('population'))->toBe(2349885)
        ->and((int) $population(2012)->sum('population'))->toBe(2719344)
        ->and((int) $population(2024)->sum('population'))->toBe(3030917);

    // Provincia y región se obtienen sumando municipios
    expect((int) $population(2024)->whereRelation('municipality.province', 'name', 'INGAVI')->sum('population'))->toBe(176183)
        ->and((int) $population(2024)->whereRelation('municipality.region', 'name', 'REGIÓN METROPOLITANA')->sum('population'))->toBe(1933675);

    // Municipios cuya cifra de 2012 actualizó el INE
    foreach (['020104' => 22431, '020103' => 15834, '021201' => 30124, '021204' => 6498] as $code => $expected) {
        expect((int) $population(2012)->whereRelation('municipality', 'official_code', (string) $code)->sum('population'))->toBe($expected);
    }

    $viacha = Municipality::where('official_code', '020801')->sole();
    expect($viacha->name)->toBe('Viacha')
        ->and((int) $viacha->censusPopulations()->whereRelation('census', 'year', 2024)->sum('population'))->toBe(113554)
        ->and($viacha->censusMedianAges()->whereRelation('census', 'year', 2024)->where(['area' => 'total', 'sex' => 'total'])->sole()->median_age)->toBe('27.0');
});

it('asigna los códigos INE a los municipios cuyo nombre se escribe distinto en el catálogo', function (string $code, string $name): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);

    expect(Municipality::where('official_code', $code)->sole()->name)->toBe($name);
})->with([
    ['020202', 'Ancoraimes'],
    ['020403', 'Puerto Carabuco'],
    ['020802', 'Puerto Guaqui'],
    ['020805', 'San Andrés de Machaca'],
    ['020806', 'Jesús de Machaca'],
    ['021204', 'Puerto Peréz'],
    ['021301', 'Sica Sica'],
]);

it('se puede repetir sin duplicar y corrige un valor alterado', function (): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);
    $row = CensusPopulation::query()->firstOrFail();
    $original = $row->population;
    $row->update(['population' => $original + 1]);

    $this->seed(PopulationSeeder::class);

    expect(CensusPopulation::count())->toBe(14010)
        ->and(CensusMedianAge::count())->toBe(1845)
        ->and($row->fresh()->population)->toBe($original);
});

it('reconoce por su código a un municipio renombrado', function (): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);
    $municipality = Municipality::where('name', 'Puerto Peréz')->sole();
    $municipality->update(['name' => 'Puerto Pérez']);

    $this->seed(PopulationSeeder::class);

    expect($municipality->fresh()->only(['name', 'official_code']))->toBe(['name' => 'Puerto Pérez', 'official_code' => '021204'])
        ->and(CensusPopulation::count())->toBe(14010);
});

it('suma por región según la asignación vigente de Cajuata', function (bool $provisional, int $yungas, int $southValleys): void {
    config(['maps.cajuata_provisional_yungas' => $provisional]);
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);

    $region = fn (string $name): int => (int) CensusPopulation::query()->whereRelation('census', 'year', 2024)
        ->whereRelation('municipality.region', 'name', $name)->sum('population');

    expect($region('REGIÓN YUNGAS'))->toBe($yungas)
        ->and($region('REGIÓN VALLES INTERANDINOS SUR'))->toBe($southValleys);
})->with([
    'catálogo institucional' => [false, 173162, 144456],
    'excepción provisional en Yungas' => [true, 188727, 128891],
]);

it('no guarda nada si falta el catálogo o un municipio tiene otro código', function (): void {
    expect(fn () => $this->seed(PopulationSeeder::class))->toThrow(RuntimeException::class, 'Primero ejecute TerritoryCatalogSeeder');

    $this->seed(TerritoryCatalogSeeder::class);
    Municipality::where('name', 'Viacha')->sole()->update(['official_code' => '999999']);

    expect(fn () => $this->seed(PopulationSeeder::class))->toThrow(RuntimeException::class, 'Viacha ya tiene el código 999999')
        ->and(Census::count())->toBe(0)
        ->and(Municipality::whereNotNull('official_code')->count())->toBe(1);
});

it('revierte la carga si el total de un censo no coincide con el INE', function (): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);
    $zeroGroup = [
        'census_id' => Census::where('year', 2024)->sole()->id,
        'municipality_id' => Municipality::query()
            ->whereDoesntHave('censusPopulations', fn ($query) => $query->whereRelation('census', 'year', 2024)->where(['area' => 'urban', 'sex' => 'male', 'age_from' => 95]))
            ->firstOrFail()->id,
        'area' => 'urban', 'sex' => 'male', 'age_from' => 95, 'population' => 7,
    ];
    CensusPopulation::create($zeroGroup);
    DB::table('censuses')->where('year', 2001)->update(['source' => 'Editada']);

    expect(fn () => $this->seed(PopulationSeeder::class))->toThrow(RuntimeException::class, 'Censo 2024')
        ->and(Census::where('year', 2001)->sole()->source)->toBe('Editada');
});

it('registra las temáticas sin deshacer lo editado', function (): void {
    $this->seed(ThematicAreaSeeder::class);
    ThematicArea::where('slug', 'poblacion')->sole()->update(['name' => 'Demografía', 'published_at' => '2026-01-01']);

    $this->seed(ThematicAreaSeeder::class);

    expect(ThematicArea::orderBy('sort_order')->pluck('slug')->all())->toBe(['poblacion', 'educacion'])
        ->and(ThematicArea::where('slug', 'poblacion')->sole())->name->toBe('Demografía')->published_at->not->toBeNull();
});
