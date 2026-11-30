<?php

use App\Models\Territory\MapFeature;
use App\Models\Territory\MapLayer;
use App\Models\Territory\MapLayerVersion;
use App\Models\Territory\Region;
use App\Models\Territory\RegionBoundary;
use App\Models\User;
use App\Services\Territory\RegionBoundaryService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->mapUser = User::factory()->create();
    $this->mapUser->givePermissionTo('regions.view');
});

function regionBoundaryPart(array $properties, float $left = -68.2): array
{
    return ['type' => 'Feature', 'properties' => $properties, 'geometry' => [
        'type' => 'Polygon',
        'coordinates' => [[[$left, -16.6], [$left + 0.1, -16.6], [$left + 0.1, -16.5], [$left, -16.6]]],
    ]];
}

it('protege la geometría regional con autenticación y permisos', function () {
    $boundary = RegionBoundary::factory()->create();
    $path = '/api/admin/regions/'.$boundary->region_id.'/boundary';

    $this->getJson($path)->assertUnauthorized();
    $this->actingAs(User::factory()->create(), 'api')->getJson($path)->assertForbidden();
});

it('entrega un GeoJSON estándar sin exponer atributos originales', function () {
    $boundary = RegionBoundary::factory()->create();

    $this->actingAs($this->mapUser, 'api')
        ->getJson('/api/admin/regions/'.$boundary->region_id.'/boundary')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/geo+json')
        ->assertJsonPath('type', 'Feature')
        ->assertJsonPath('geometry.type', 'MultiPolygon')
        ->assertJsonPath('properties.region_id', $boundary->region_id)
        ->assertJsonMissingPath('data')
        ->assertJsonMissingPath('source_properties');

    $boundary->region->delete();

    $this->getJson('/api/admin/regions/'.$boundary->region_id.'/boundary')->assertNotFound();
});

it('devuelve 404 cuando la región aún no tiene límite', function () {
    $region = Region::factory()->create();

    $this->actingAs($this->mapUser, 'api')
        ->getJson('/api/admin/regions/'.$region->id.'/boundary')
        ->assertNotFound();
});

it('importa polígonos y exige una sustitución explícita', function () {
    $region = Region::factory()->create();
    $collection = [
        'type' => 'FeatureCollection',
        'features' => [[
            'type' => 'Feature',
            'properties' => ['reg' => $region->name, 'MUNICIPIO' => 'Viacha'],
            'geometry' => [
                'type' => 'Polygon',
                'coordinates' => [[[-68.2, -16.6], [-68.1, -16.6], [-68.1, -16.5], [-68.2, -16.6]]],
            ],
        ]],
    ];
    $service = app(RegionBoundaryService::class);
    $boundary = $service->import($region, $collection, 'reg_metro.shp', 32719);

    expect($service->find($region)->geometry['type'])->toBe('MultiPolygon')
        ->and($boundary->source_properties[0]['MUNICIPIO'])->toBe('Viacha');

    expect(fn () => $service->import($region, $collection, 'reg_metro.shp', 32719))
        ->toThrow(ValidationException::class);

    expect($service->import($region, $collection, 'replacement.shp', 32719, true)->id)->toBe($boundary->id);
    $this->assertDatabaseCount('region_boundaries', 1);
});

it('conserva varias partes con identidad inequívoca de una misma región', function (): void {
    $region = Region::factory()->create(['name' => 'REGIÓN NORTE', 'code' => 'RN']);
    $service = app(RegionBoundaryService::class);
    $boundary = $service->import($region, ['type' => 'FeatureCollection', 'features' => [
        regionBoundaryPart(['reg' => 'Norte']),
        regionBoundaryPart(['code' => 'RN'], -67.8),
    ]], 'partes.shp', 32719);

    expect($service->find($region)->geometry['coordinates'])->toHaveCount(2)
        ->and($boundary->source_properties)->toHaveCount(2);
});

it('rechaza partes sin identidad confiable o que pertenecen a otra región', function (array $parts): void {
    $region = Region::factory()->create(['name' => 'REGIÓN NORTE']);
    Region::factory()->create(['name' => 'REGIÓN SUR']);
    $features = array_map(fn (array $properties): array => regionBoundaryPart($properties), $parts);

    expect(fn () => app(RegionBoundaryService::class)->import(
        $region, ['type' => 'FeatureCollection', 'features' => $features], 'entrada.shp', 32719,
    ))->toThrow(ValidationException::class, 'no identifica de forma inequívoca');

    $this->assertDatabaseCount('region_boundaries', 0);
})->with([
    'otras regiones en el mismo archivo' => [[['reg' => 'Norte'], ['reg' => 'Sur']]],
    'archivo de otra región' => [[['reg' => 'Sur']]],
    'atributos contradictorios' => [[['reg' => 'Norte', 'name' => 'REGIÓN SUR']]],
    'sin atributos verificables' => [[[]]],
]);

it('protege un límite gestionado aunque se solicite reemplazarlo con el flujo heredado', function (): void {
    $region = Region::factory()->create();
    $layer = MapLayer::factory()->create(['kind' => 'boundary', 'category' => 'boundaries', 'boundary_level' => 'region']);
    $version = MapLayerVersion::factory()->for($layer)->create();
    MapFeature::factory()->for($version)->create([
        'region_id' => $region->id, 'geom' => 'SRID=4326;POLYGON((-68 -16,-67 -16,-67 -15,-68 -16))',
    ]);

    expect(fn () => app(RegionBoundaryService::class)->import($region, [
        'type' => 'FeatureCollection', 'features' => [regionBoundaryPart(['reg' => $region->name])],
    ], 'anterior.shp', 32719, true))->toThrow(ValidationException::class, 'Use la importación territorial versionada');
    $this->assertDatabaseCount('region_boundaries', 0);
    expect($version->features()->count())->toBe(1);
});

it('rechaza capas vacías o que no son polígonos', function (array $features) {
    $region = Region::factory()->create();

    expect(fn () => app(RegionBoundaryService::class)->import(
        $region, ['type' => 'FeatureCollection', 'features' => $features], 'invalid.shp', 4326,
    ))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('region_boundaries', 0);
})->with([
    'vacío' => [[]],
    'punto' => [[['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [-68, -16]]]]],
]);

it('rechaza un polígono que se cruza a sí mismo', function () {
    $region = Region::factory()->create();

    expect(fn () => app(RegionBoundaryService::class)->import($region, [
        'type' => 'FeatureCollection',
        'features' => [[
            'type' => 'Feature',
            'properties' => ['reg' => $region->name],
            'geometry' => [
                'type' => 'Polygon',
                'coordinates' => [[[-68.2, -16.6], [-68.1, -16.5], [-68.1, -16.6], [-68.2, -16.5], [-68.2, -16.6]]],
            ],
        ]],
    ], 'invalid.shp', 4326))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('region_boundaries', 0);
});

it('entrega todos los límites registrados en una colección sin incluir regiones eliminadas', function () {
    $first = RegionBoundary::factory()->create();
    $second = RegionBoundary::factory()->create();
    $deleted = RegionBoundary::factory()->create();
    $deleted->region->delete();
    Region::factory()->create();

    $this->getJson('/api/admin/region-boundaries')->assertUnauthorized();
    $this->actingAs(User::factory()->create(), 'api')->getJson('/api/admin/region-boundaries')->assertForbidden();
    $this->actingAs($this->mapUser, 'api')->getJson('/api/admin/region-boundaries')
        ->assertOk()->assertHeader('Content-Type', 'application/geo+json')
        ->assertJsonPath('type', 'FeatureCollection')
        ->assertJsonCount(2, 'features')
        ->assertJsonPath('features.0.properties.region_id', $first->region_id)
        ->assertJsonPath('features.1.properties.region_id', $second->region_id)
        ->assertJsonMissingPath('data')
        ->assertJsonMissingPath('features.0.source_properties');
});

it('incluye nuevos límites al actualizar la colección y responde con una colección vacía cuando no hay límites', function () {
    $this->actingAs($this->mapUser, 'api')->getJson('/api/admin/region-boundaries')
        ->assertOk()->assertJsonPath('features', []);
    $boundary = RegionBoundary::factory()->create();
    $this->getJson('/api/admin/region-boundaries')->assertOk()
        ->assertJsonCount(1, 'features')->assertJsonPath('features.0.properties.region_id', $boundary->region_id);
});
