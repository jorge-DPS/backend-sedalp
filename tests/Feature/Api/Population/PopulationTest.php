<?php

use App\Models\Population\Census;
use App\Models\Population\CensusPopulation;
use App\Models\Territory\Municipality;
use Database\Seeders\Population\PopulationSeeder;
use Database\Seeders\Territory\TerritoryCatalogSeeder;

it('muestra los cuatro bloques departamentales con las cifras del INE', function (): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);

    $response = $this->getJson('/api/public/population')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.censuses.*.year', [2001, 2012, 2024])
        ->assertJsonPath('data.censuses.*.population', [2349885, 2719344, 3030917])
        ->assertJsonPath('data.censuses.0.growth', null)
        ->assertJsonPath('data.censuses.2.growth', ['absolute' => 311573, 'percentage' => 11.46])
        ->assertJsonPath('data.censuses.2.areas', [
            'urban' => ['population' => 1964299, 'percentage' => 64.81],
            'rural' => ['population' => 1066618, 'percentage' => 35.19],
        ])
        ->assertJsonPath('data.censuses.2.age_groups.*.group', ['0-14', '15-64', '65+'])
        ->assertJsonPath('data.censuses.2.age_groups.*.percentage', [24.68, 66.93, 8.39])
        ->assertJsonCount(7, 'data.regions')
        ->assertJsonPath('data.regions.0.name', 'REGIÓN METROPOLITANA')
        ->assertJsonPath('data.regions.0.population', 1933675)
        ->assertJsonPath('data.regions.0.department_percentage', 63.8)
        ->assertJsonPath('data.regions.0.areas.urban.percentage', 92.74)
        ->assertJsonStructure(['meta' => ['notes' => ['areas', 'area_changes']]]);

    expect(collect($response->json('data.regions'))->sum('population'))->toBe(3030917);
});

it('entrega los datos de las gráficas departamentales con los valores del Excel', function (): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);

    $response = $this->getJson('/api/public/population')->assertOk()
        ->assertJsonPath('data.censuses.*.urban_per_rural', [1.95, 2, 1.84])
        ->assertJsonPath('data.censuses.*.profile.urban.added_since_previous_census', [null, 262002, 150151])
        ->assertJsonPath('data.censuses.*.profile.rural.added_since_previous_census', [null, 107457, 161422])
        ->assertJsonPath('data.censuses.*.profile.total.aged_0_4', [280572, 262503, 203834])
        ->assertJsonPath('data.censuses.*.profile.total.aged_60_plus_percentage', [7.91, 10.09, 12.17])
        ->assertJsonPath('data.censuses.*.profile.total.aged_15_64_per_aged_65_plus', [10.32, 9.27, 7.98])
        ->assertJsonPath('data.censuses.*.profile.urban.women_per_100_men', [105.23, 107.04, 105.99])
        ->assertJsonPath('data.censuses.*.profile.rural.women_per_100_men', [95.28, 93.53, 93.61])
        ->assertJsonPath('data.censuses.*.profile.urban.aged_60_plus_percentage', [6, 8.18, 10.44])
        ->assertJsonPath('data.censuses.*.profile.rural.aged_60_plus_percentage', [11.62, 13.91, 15.36])
        ->assertJsonPath('data.censuses.*.profile.urban.aged_15_19_per_100_aged_60_64', [607, 392.02, 269.27])
        ->assertJsonPath('data.censuses.*.profile.rural.aged_15_19_per_100_aged_60_64', [288.55, 254.64, 167.1])
        ->assertJsonPath('data.censuses.2.profile.total.women_percentage', 50.36)
        ->assertJsonPath('data.censuses.2.profile.urban.men', 953567)
        ->assertJsonPath('data.censuses.2.profile.urban.women', 1010732)
        ->assertJsonPath('data.censuses.2.profile.rural.men', 550913)
        ->assertJsonPath('data.censuses.2.profile.rural.women', 515705)
        ->assertJsonCount(20, 'data.censuses.2.age_pyramid')
        ->assertJsonPath('data.censuses.2.age_pyramid.0', [
            'group' => '0-4',
            'men' => ['population' => 104595, 'percentage' => 3.45],
            'women' => ['population' => 99239, 'percentage' => 3.27],
        ])
        ->assertJsonPath('data.censuses.2.age_pyramid.19.group', '95+');

    expect(collect($response->json('data.censuses.2.age_pyramid'))->sum(fn (array $row): int => $row['men']['population'] + $row['women']['population']))->toBe(3030917);
});

it('entrega la población urbana y rural de los 87 municipios y suma el total departamental', function (): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);

    $response = $this->getJson('/api/public/population')->assertOk()->assertJsonCount(87, 'data.municipalities');
    $municipalities = collect($response->json('data.municipalities'));

    expect(array_keys($municipalities->first()))->toBe(['id', 'name', 'region_id', 'censuses']);
    foreach ($response->json('data.censuses') as $index => $census) {
        $rows = $municipalities->pluck('censuses.'.$index);

        expect($rows->pluck('year')->unique()->all())->toBe([$census['year']])
            ->and($rows->sum('urban'))->toBe($census['areas']['urban']['population'])
            ->and($rows->sum('rural'))->toBe($census['areas']['rural']['population'])
            ->and($rows->sum('population'))->toBe($census['population']);
    }
    expect($municipalities->pluck('censuses.2')->where('urban', '>', 0)->count())->toBe(39);
});

it('conserva en el total departamental a los municipios eliminados lógicamente', function (): void {
    $census = Census::factory()->create();
    $municipality = Municipality::factory()->create();
    CensusPopulation::factory()->for($census)->for($municipality)->create(['area' => 'rural', 'age_from' => 65, 'population' => 40]);
    $municipality->delete();

    $this->getJson(route('public.population.show'))
        ->assertOk()
        ->assertJsonPath('data.censuses.0.population', 40)
        ->assertJsonPath('data.censuses.0.areas.urban', ['population' => 0, 'percentage' => 0])
        ->assertJsonPath('data.censuses.0.age_groups.2.population', 40)
        ->assertJsonPath('data.regions.0.growth', null);
});

it('responde vacío cuando todavía no se cargaron los censos', function (): void {
    $this->getJson('/api/public/population')
        ->assertOk()
        ->assertJsonPath('data', ['censuses' => [], 'regions' => [], 'municipalities' => []]);
});

it('entrega sexo y edades de los 87 municipios y suman los del departamento', function (): void {
    $this->seed([TerritoryCatalogSeeder::class, PopulationSeeder::class]);

    $response = $this->getJson('/api/public/population/municipalities')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonCount(87, 'data');
    $municipalities = collect($response->json('data'));
    $summary = $this->getJson('/api/public/population')->json('data');

    expect(array_keys($municipalities->first()))->toBe(['id', 'official_code', 'censuses']);
    foreach ($summary['censuses'] as $index => $census) {
        $rows = $municipalities->pluck('censuses.'.$index);

        expect($rows->pluck('year')->unique()->all())->toBe([$census['year']]);
        foreach (['urban', 'rural'] as $area) {
            foreach (['men', 'women'] as $sex) {
                expect($rows->pluck("{$area}.{$sex}")->flatten()->sum())->toBe($census['profile'][$area][$sex]);
            }
        }
        foreach ($census['age_pyramid'] as $position => $group) {
            foreach (['men', 'women'] as $sex) {
                expect($rows->sum("urban.{$sex}.{$position}") + $rows->sum("rural.{$sex}.{$position}"))->toBe($group[$sex]['population']);
            }
        }
    }
    foreach ($summary['municipalities'] as $municipality) {
        $own = $municipalities->firstWhere('id', $municipality['id']);

        foreach ($municipality['censuses'] as $index => $census) {
            foreach (['urban', 'rural'] as $area) {
                expect(array_sum($own['censuses'][$index][$area]['men']) + array_sum($own['censuses'][$index][$area]['women']))->toBe($census[$area]);
            }
        }
    }
});

it('entrega con ceros los grupos de edad sin personas y refleja una corrección al instante', function (): void {
    $census = Census::factory()->create();
    $municipality = Municipality::factory()->create();
    $row = CensusPopulation::factory()->for($census)->for($municipality)->create(['area' => 'rural', 'sex' => 'female', 'age_from' => 95, 'population' => 4]);
    $empty = array_fill(0, 20, 0);

    $this->getJson(route('public.population.municipalities'))
        ->assertOk()
        ->assertJsonPath('data', [[
            'id' => $municipality->id,
            'official_code' => $municipality->official_code,
            'censuses' => [[
                'year' => $census->year,
                'urban' => ['men' => $empty, 'women' => $empty],
                'rural' => ['men' => $empty, 'women' => array_replace($empty, [19 => 4])],
            ]],
        ]]);

    $row->update(['population' => 9]);
    $this->getJson(route('public.population.municipalities'))->assertJsonPath('data.0.censuses.0.rural.women.19', 9);
});

it('entrega una lista vacía de municipios cuando todavía no se cargaron los censos', function (): void {
    $this->getJson(route('public.population.municipalities'))->assertOk()->assertJsonPath('data', []);
});
