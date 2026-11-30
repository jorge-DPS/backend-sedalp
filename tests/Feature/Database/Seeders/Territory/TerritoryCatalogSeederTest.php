<?php

use App\Models\Investment\Project;
use App\Models\Municipal\MunicipalAuthority;
use App\Models\Municipal\MunicipalPoa;
use App\Models\Territory\Municipality;
use App\Models\Territory\MunicipalityRegionMembership;
use App\Models\Territory\Province;
use App\Models\Territory\Region;
use Database\Seeders\RegionBoundarySeeder;
use Database\Seeders\Territory\MunicipalityCatalogSeeder;
use Database\Seeders\Territory\SimredTerritoryCatalog;
use Database\Seeders\Territory\TerritoryCatalogSeeder;
use Illuminate\Console\Command;

it('carga exactamente las 7 regiones, 20 provincias y 87 municipios del catálogo institucional', function (): void {
    $this->app->instance('env', 'local');
    config(['maps.cajuata_provisional_yungas' => false]);
    $this->seed(TerritoryCatalogSeeder::class);

    expect(Region::count())->toBe(7)
        ->and(Province::count())->toBe(20)
        ->and(Municipality::count())->toBe(87);

    foreach (SimredTerritoryCatalog::regions() as $regionName => $provinceGroups) {
        $region = Region::where('name', $regionName)->sole();
        $expectedCount = array_sum(array_map(count(...), array_values($provinceGroups)));
        expect($region->municipalities()->count())->toBe($expectedCount);

        foreach ($provinceGroups as $provinceName => $names) {
            $province = Province::where('name', $provinceName)->sole();

            foreach ($names as $name) {
                $municipality = Municipality::where('name', $name)->sole();
                expect($municipality->region_id)->toBe($region->id)
                    ->and($municipality->province_id)->toBe($province->id)
                    ->and($municipality->official_code)->toBeNull();
            }
        }
    }

    $cajuata = Municipality::where('name', 'Cajuata')->sole();
    $copacabana = Municipality::where('name', 'Copacabana')->sole();

    expect($cajuata->region->name)->toBe('REGIÓN VALLES INTERANDINOS SUR')
        ->and($cajuata->province->name)->toBe('INQUISIVI')
        ->and($copacabana->province->name)->toBe('MANCO KAPAC')
        ->and($copacabana->region->name)->toBe('REGIÓN ALTIPLANO NORTE')
        ->and(Region::where('name', 'REGIÓN YUNGAS')->sole()->municipalities()->count())->toBe(7)
        ->and(Region::where('name', 'REGIÓN VALLES INTERANDINOS SUR')->sole()->municipalities()->count())->toBe(11)
        ->and(Municipality::where('name', 'Puerto Peréz')->exists())->toBeTrue()
        ->and(Municipality::where('name', 'Puerto Guaqui')->exists())->toBeTrue();
});

it('es idempotente y no crea periodos históricos con la fecha de ejecución', function (): void {
    $this->seed(TerritoryCatalogSeeder::class);
    $ids = Municipality::orderBy('name')->pluck('id', 'name')->all();

    $this->seed(TerritoryCatalogSeeder::class);

    expect(Region::count())->toBe(7)
        ->and(Province::count())->toBe(20)
        ->and(Municipality::count())->toBe(87)
        ->and(Municipality::orderBy('name')->pluck('id', 'name')->all())->toBe($ids)
        ->and(MunicipalityRegionMembership::count())->toBe(0)
        ->and(Region::withCount('municipalities')->get()->pluck('municipalities_count', 'name')->all())->toEqual([
            'REGIÓN METROPOLITANA' => 8,
            'REGIÓN VALLES INTERANDINOS SUR' => 10,
            'REGIÓN VALLES INTERANDINOS NORTE' => 11,
            'REGIÓN YUNGAS' => 8,
            'REGIÓN ALTIPLANO SUR' => 22,
            'REGIÓN ALTIPLANO NORTE' => 19,
            'REGIÓN AMAZÓNICA' => 9,
        ])
        ->and(Municipality::where('name', 'Cajuata')->sole()->region->name)->toBe('REGIÓN YUNGAS');
});

it('corrige municipios existentes en su misma fila y conserva los vínculos de otros módulos', function (): void {
    $this->app->instance('env', 'local');
    config(['maps.cajuata_provisional_yungas' => false]);
    $this->seed(TerritoryCatalogSeeder::class);

    $cajuata = Municipality::where('name', 'Cajuata')->sole();
    $copacabana = Municipality::where('name', 'Copacabana')->sole();
    $losAndes = Province::where('name', 'LOS ANDES')->sole();
    $mancoKapac = $copacabana->province;
    $copacabana->update(['province_id' => $losAndes->id, 'official_code' => '021701']);
    $history = MunicipalityRegionMembership::factory()->for($copacabana)->create()->fresh();
    $project = Project::factory()->create();
    $project->municipalities()->attach([$cajuata->id, $copacabana->id]);
    $poa = MunicipalPoa::factory()->for($copacabana)->create();
    $authority = MunicipalAuthority::factory()->for($cajuata)->create();

    $this->seed(MunicipalityCatalogSeeder::class);
    expect($cajuata->fresh()->region_id)->toBe($cajuata->region_id)
        ->and(Municipality::where('name', 'Copacabana')->sole()->id)->toBe($copacabana->id)
        ->and($copacabana->fresh()->province_id)->toBe($mancoKapac->id)
        ->and($copacabana->fresh()->official_code)->toBe('021701');

    $this->app->instance('env', 'testing');
    config(['maps.cajuata_provisional_yungas' => true]);
    $this->seed(MunicipalityCatalogSeeder::class);
    expect(Municipality::where('name', 'Cajuata')->sole()->id)->toBe($cajuata->id)
        ->and($cajuata->fresh()->region->name)->toBe('REGIÓN YUNGAS')
        ->and($cajuata->fresh()->province_id)->toBe($cajuata->province_id)
        ->and($cajuata->regionMemberships()->exists())->toBeFalse()
        ->and($copacabana->regionMemberships()->sole()->getAttributes())->toBe($history->getAttributes())
        ->and($project->municipalities()->orderBy('municipalities.id')->pluck('municipalities.id')->all())->toBe([$cajuata->id, $copacabana->id])
        ->and(Project::inProvince($mancoKapac->id)->find($project->id)?->id)->toBe($project->id)
        ->and($poa->fresh()->municipality_id)->toBe($copacabana->id)
        ->and($authority->fresh()->municipality_id)->toBe($cajuata->id)
        ->and(Municipality::count())->toBe(87);
});

it('avisa y conserva Cajuata si ya tiene un periodo regional abierto o cerrado', function (bool $enable, ?string $validTo): void {
    $this->app->instance('env', 'local');
    config(['maps.cajuata_provisional_yungas' => ! $enable]);
    $this->seed(TerritoryCatalogSeeder::class);
    $cajuata = Municipality::where('name', 'Cajuata')->sole();
    $history = MunicipalityRegionMembership::factory()->for($cajuata)->create(['valid_from' => '2020-01-01', 'valid_to' => $validTo])->fresh();

    config(['maps.cajuata_provisional_yungas' => $enable]);
    $this->artisan('db:seed', ['--class' => MunicipalityCatalogSeeder::class])
        ->expectsOutputToContain('Cajuata tiene historial regional')
        ->assertSuccessful();

    expect($cajuata->fresh()->getAttributes())->toBe($cajuata->getAttributes())
        ->and($cajuata->regionMemberships()->sole()->getAttributes())->toBe($history->getAttributes())
        ->and(Region::where('name', 'REGIÓN YUNGAS')->sole()->municipalities()->count())->toBe($enable ? 7 : 8)
        ->and(Region::where('name', 'REGIÓN VALLES INTERANDINOS SUR')->sole()->municipalities()->count())->toBe($enable ? 11 : 10);
})->with([
    'activar con periodo abierto' => [true, null],
    'activar con periodo cerrado' => [true, '2021-01-01'],
    'retirar con periodo abierto' => [false, null],
    'retirar con periodo cerrado' => [false, '2021-01-01'],
]);

it('activa y retira explícitamente la excepción en una demostración sin cambiar IDs ni registrar historial', function (): void {
    $this->app->instance('env', 'demo');
    config(['maps.cajuata_provisional_yungas' => false]);
    $this->seed(TerritoryCatalogSeeder::class);
    $original = Municipality::where('name', 'Cajuata')->sole();

    config(['maps.cajuata_provisional_yungas' => true]);
    expect($original->fresh()->region_id)->toBe($original->region_id);
    $this->seed(TerritoryCatalogSeeder::class);
    expect($original->fresh()->region->name)->toBe('REGIÓN YUNGAS')
        ->and(Region::where('name', 'REGIÓN YUNGAS')->sole()->municipalities()->count())->toBe(8)
        ->and(Region::where('name', 'REGIÓN VALLES INTERANDINOS SUR')->sole()->municipalities()->count())->toBe(10);

    config(['maps.cajuata_provisional_yungas' => false]);
    $this->seed(TerritoryCatalogSeeder::class);
    expect($original->fresh()->region_id)->toBe($original->region_id)
        ->and($original->fresh()->province_id)->toBe($original->province_id)
        ->and($original->regionMemberships()->exists())->toBeFalse()
        ->and(Municipality::count())->toBe(87);
});

it('excluye la excepción en producción aunque se configure como activa', function (): void {
    config(['maps.cajuata_provisional_yungas' => false]);
    $this->seed(TerritoryCatalogSeeder::class);
    $this->app->instance('env', 'production');
    config(['maps.cajuata_provisional_yungas' => true]);

    app(MunicipalityCatalogSeeder::class)->run();

    expect(Municipality::where('name', 'Cajuata')->sole()->region->name)->toBe('REGIÓN VALLES INTERANDINOS SUR')
        ->and(Municipality::where('name', 'Copacabana')->sole()->province->name)->toBe('MANCO KAPAC');
});

it('reutiliza región Metropolitana y provincias en formato título sin duplicarlas', function (): void {
    $this->seed(RegionBoundarySeeder::class);
    $legacy = Province::create(['name' => 'Muñecas', 'code' => '02-05']);
    $oldRegion = Region::where('code', 'METROPOLITANA')->sole();

    $this->seed(TerritoryCatalogSeeder::class);

    expect(Region::count())->toBe(7)
        ->and(Region::where('name', 'REGIÓN METROPOLITANA')->sole()->id)->toBe($oldRegion->id)
        ->and(Province::count())->toBe(20)
        ->and(Province::where('name', 'MUÑECAS')->sole()->id)->toBe($legacy->id)
        ->and($legacy->fresh()->code)->toBe('02-05');
});

it('rechaza conflictos sin reescribir datos ni dejar una carga parcial', function (): void {
    $unexpectedRegion = Region::create(['name' => 'Región de prueba']);
    $unexpectedProvince = Province::create(['name' => 'Provincia de prueba']);
    $municipality = Municipality::create([
        'name' => 'Viacha',
        'region_id' => $unexpectedRegion->id,
        'province_id' => $unexpectedProvince->id,
    ]);

    expect(fn () => $this->seed(TerritoryCatalogSeeder::class))
        ->toThrow(RuntimeException::class, 'Viacha');

    expect(Municipality::count())->toBe(1)
        ->and(Municipality::findOrFail($municipality->id)->region_id)->toBe($unexpectedRegion->id)
        ->and(Region::count())->toBe(1)
        ->and(Province::count())->toBe(1);
});

it('registra una sola pertenencia inicial por municipio cuando se decide la fecha', function (): void {
    $this->seed(TerritoryCatalogSeeder::class);

    $this->artisan('territory:initialize-region-memberships', ['--from' => '2020-01-01'])
        ->assertExitCode(Command::SUCCESS);
    $this->artisan('territory:initialize-region-memberships', ['--from' => '2020-01-01'])
        ->assertExitCode(Command::SUCCESS);

    expect(MunicipalityRegionMembership::count())->toBe(87)
        ->and(MunicipalityRegionMembership::whereNull('valid_to')->count())->toBe(87)
        ->and(MunicipalityRegionMembership::where('origin_type', 'baseline')->count())->toBe(87);
});

it('no recrea un municipio eliminado lógicamente sin revisión', function (): void {
    $this->seed(TerritoryCatalogSeeder::class);
    Municipality::where('name', 'Palca')->sole()->delete();

    expect(fn () => $this->seed(TerritoryCatalogSeeder::class))
        ->toThrow(RuntimeException::class, 'Palca');

    expect(Municipality::withTrashed()->count())->toBe(87)
        ->and(Municipality::count())->toBe(86);
});
