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
        ->assertJsonPath('data', ['censuses' => [], 'regions' => []]);
});
