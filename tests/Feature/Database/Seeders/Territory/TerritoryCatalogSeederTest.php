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

it('carga exactamente las 7 regiones, 20 provincias y 87 municipios del catálogo oficial', function (): void {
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

    expect($cajuata->region->name)->toBe('REGIÓN YUNGAS')
        ->and($cajuata->province->name)->toBe('INQUISIVI')
        ->and($copacabana->province->name)->toBe('MANCO KAPAC')
        ->and($copacabana->region->name)->toBe('REGIÓN ALTIPLANO NORTE')
        ->and(Municipality::where('name', 'Puerto Pérez')->exists())->toBeTrue()
        ->and(Municipality::where('name', 'Puerto Mayor de Guaqui')->exists())->toBeTrue();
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

it('lleva una base con el catálogo anterior al oficial en las mismas filas y conserva sus vínculos', function (): void {
    $this->seed(TerritoryCatalogSeeder::class);
    $ids = Municipality::orderBy('id')->pluck('id')->all();
    $official = Municipality::orderBy('id')->pluck('name')->all();
    $provinces = Province::orderBy('id')->pluck('name', 'id')->all();

    $southValleys = Region::where('name', 'REGIÓN VALLES INTERANDINOS SUR')->sole();
    $losAndes = Province::where('name', 'LOS ANDES')->sole();
    $cajuata = Municipality::where('name', 'Cajuata')->sole();
    $copacabana = Municipality::where('name', 'Copacabana')->sole();
    $mancoKapac = $copacabana->province;
    $cajuata->update(['region_id' => $southValleys->id]);
    $copacabana->update(['province_id' => $losAndes->id, 'official_code' => '021701']);

    foreach ([
        'Villa Ancoraimes' => 'Ancoraimes',
        'Puerto Mayor de Carabuco' => 'Puerto Carabuco',
        'Sicasica' => 'Sica Sica',
        'Puerto Mayor de Guaqui' => 'Puerto Guaqui',
        'La (Marka) San Andrés de Machaca' => 'San Andrés de Machaca',
        'Jesús de Machaka' => 'Jesús de Machaca',
        'Puerto Pérez' => 'Puerto Peréz',
    ] as $name => $previous) {
        Municipality::where('name', $name)->sole()->update(['name' => $previous]);
    }
    Province::where('name', 'SUR YUNGAS')->sole()->update(['name' => 'SUD YUNGAS']);
    Province::where('name', 'GENERAL JOSÉ MANUEL PANDO')->sole()->update(['name' => 'JOSÉ MANUEL PANDO']);

    $history = MunicipalityRegionMembership::factory()->for($copacabana)->create()->fresh();
    $project = Project::factory()->create();
    $project->municipalities()->attach([$cajuata->id, $copacabana->id]);
    $poa = MunicipalPoa::factory()->for($copacabana)->create();
    $authority = MunicipalAuthority::factory()->for($cajuata)->create();
    $total = Municipality::count();

    $this->seed(TerritoryCatalogSeeder::class);

    expect(Municipality::whereKey($ids)->orderBy('id')->pluck('name')->all())->toBe($official)
        ->and(Municipality::count())->toBe($total)
        ->and(Province::whereKey(array_keys($provinces))->orderBy('id')->pluck('name', 'id')->all())->toBe($provinces)
        ->and($cajuata->fresh()->region->name)->toBe('REGIÓN YUNGAS')
        ->and($cajuata->fresh()->province->name)->toBe('INQUISIVI')
        ->and($cajuata->regionMemberships()->exists())->toBeFalse()
        ->and($copacabana->fresh()->province_id)->toBe($mancoKapac->id)
        ->and($copacabana->fresh()->official_code)->toBe('021701')
        ->and($copacabana->regionMemberships()->sole()->getAttributes())->toBe($history->getAttributes())
        ->and($project->municipalities()->orderBy('municipalities.id')->pluck('municipalities.id')->all())->toEqualCanonicalizing([$cajuata->id, $copacabana->id])
        ->and($poa->fresh()->municipality_id)->toBe($copacabana->id)
        ->and($authority->fresh()->municipality_id)->toBe($cajuata->id);
});

it('avisa y conserva Cajuata si ya tiene un periodo regional abierto o cerrado', function (?string $validTo): void {
    $this->seed(TerritoryCatalogSeeder::class);
    $cajuata = Municipality::where('name', 'Cajuata')->sole();
    $cajuata->update(['region_id' => Region::where('name', 'REGIÓN VALLES INTERANDINOS SUR')->sole()->id]);
    $history = MunicipalityRegionMembership::factory()->for($cajuata)->create(['valid_from' => '2020-01-01', 'valid_to' => $validTo])->fresh();

    $this->artisan('db:seed', ['--class' => MunicipalityCatalogSeeder::class])
        ->expectsOutputToContain('Cajuata tiene historial regional')
        ->assertSuccessful();

    expect($cajuata->fresh()->region->name)->toBe('REGIÓN VALLES INTERANDINOS SUR')
        ->and($cajuata->regionMemberships()->sole()->getAttributes())->toBe($history->getAttributes());
})->with([
    'periodo abierto' => [null],
    'periodo cerrado' => ['2021-01-01'],
]);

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
