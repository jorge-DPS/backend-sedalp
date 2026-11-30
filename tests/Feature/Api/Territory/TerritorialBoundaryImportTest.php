<?php

use App\Enums\Territory\BoundaryLevel;
use App\Models\Territory\MapFeature;
use App\Models\Territory\MapLayer;
use App\Models\Territory\MapLayerVersion;
use App\Models\Territory\Municipality;
use App\Models\Territory\Province;
use App\Models\Territory\Region;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    $this->editor = User::factory()->create();
    $this->editor->givePermissionTo([
        'maps.view', 'maps.create', 'maps.update', 'maps.publish',
        'regions.view', 'regions.update', 'provinces.view', 'provinces.update', 'municipalities.view', 'municipalities.update',
    ]);
    $this->actingAs($this->editor, 'api');
});

function territoryShape(array $properties, int $x = -68): array
{
    $shell = [[$x, -16], [$x + 0.8, -16], [$x + 0.8, -15.2], [$x, -15.2], [$x, -16]];
    $hole = [[$x + 0.2, -15.8], [$x + 0.2, -15.4], [$x + 0.5, -15.4], [$x + 0.5, -15.8], [$x + 0.2, -15.8]];
    $island = [[$x + 0.85, -16], [$x + 0.95, -16], [$x + 0.95, -15.9], [$x + 0.85, -15.9], [$x + 0.85, -16]];

    return ['type' => 'Feature', 'properties' => $properties, 'geometry' => [
        'type' => 'MultiPolygon', 'coordinates' => [[$shell, $hole], [$island]],
    ]];
}

function territoryUpload(array ...$features): UploadedFile
{
    return UploadedFile::fake()->createWithContent('delimitaciones.geojson', json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_THROW_ON_ERROR));
}

it('versiona límites completos e individuales y conserva la publicación anterior', function (string $level): void {
    $catalog = BoundaryLevel::from($level)->model();
    $codeKey = $level === 'municipality' ? 'official_code' : 'code';
    $first = $catalog::factory()->create(['name' => 'Unidad inicial', $codeKey => '001104']);
    $second = $catalog::factory()->create(['name' => 'Unidad vecina']);
    $key = BoundaryLevel::from($level)->foreignKey();
    $public = '/api/public/'.$level.'-boundaries';
    $preview = '/api/admin/territorial-boundaries/preview';
    $import = '/api/admin/territorial-boundaries/import';
    $source = ['name' => $first->name, 'private' => 'source', 'color' => '#010203', 'source_properties' => 'origen'];
    $file = territoryUpload(territoryShape($source), territoryShape(['name' => $second->name], -67));

    $token = $this->postJson($preview, ['level' => $level, 'mode' => 'complete', 'file' => $file])->assertOk()
        ->assertJsonPath('data.can_confirm', true)->assertJsonPath('data.summary.automatic_count', 2)
        ->assertJsonPath('data.territories.0.color', $first->color)->json('data.token');
    expect($first->color)->not->toBe($second->color);
    $this->assertDatabaseCount('map_layers', 0);
    $this->assertDatabaseCount('map_features', 0);
    expect(Storage::disk('local')->allFiles())->toBe([]);

    $layer = $this->postJson($import, ['file' => $file, 'token' => $token])->assertCreated()
        ->assertJsonPath('data.publication_status', 'draft')->assertJsonPath('data.boundary_level', $level)->json('data');
    $this->getJson($public)->assertOk()->assertJsonCount(0, 'features');
    $url = '/api/admin/map-layers/'.$layer['id'].'/publication';
    $adminGeometry = '/api/admin/map-layers/'.$layer['id'].'/geojson';
    $initial = $layer['current_version']['id'];
    $response = $this->getJson($adminGeometry)->assertOk()->assertHeader('Content-Type', 'application/geo+json')
        ->assertJsonPath('type', 'FeatureCollection')->assertJsonPath('version_id', $initial)
        ->assertJsonCount(2, 'features')
        ->assertJsonPath('features.0.properties.'.$key, $first->id)
        ->assertJsonPath('features.0.properties.'.$codeKey, '001104')
        ->assertJsonPath('features.0.properties.name', $first->name)
        ->assertJsonPath('features.0.properties.color', $first->color)
        ->assertJsonPath('features.0.properties.private', 'source')
        ->assertJsonPath('features.0.properties.source_properties.color', '#010203')
        ->assertJsonPath('features.0.properties.source_properties.source_properties', 'origen');
    if ($first instanceof Municipality) {
        $response->assertJsonPaths([
            'features.0.properties.province_id' => $first->province_id,
            'features.0.properties.province_name' => $first->province->name,
            'features.0.properties.region_id' => $first->region_id,
            'features.0.properties.region_name' => $first->region->name,
        ]);
    }
    $this->putJson($url, ['category' => 'boundaries', 'expected_version_id' => $initial, 'expected_published_version_id' => null])->assertOk();

    $this->getJson($public)->assertOk()->assertJsonCount(2, 'features')->assertJsonPath('features.0.properties.'.$key, $first->id)
        ->assertJsonPath('features.0.properties.name', $first->name)
        ->assertJsonMissingPaths(['features.0.properties.private', 'features.0.properties.source_properties'])
        ->assertJsonCount(2, 'features.0.geometry.coordinates')->assertJsonCount(2, 'features.0.geometry.coordinates.0');
    expect(MapFeature::query()->where('map_layer_version_id', $initial)->where($key, $first->id)->sole()->properties['private'])->toBe('source');

    $crud = match ($level) {
        'region' => 'regions',
        'province' => 'provinces',
        'municipality' => 'municipalities',
    };
    $this->patchJson('/api/admin/'.$crud.'/'.$first->id, ['color' => '#xxxxxx'])->assertUnprocessable()->assertJsonValidationErrors('color');
    $this->patchJson('/api/admin/'.$crud.'/'.$first->id, ['color' => '#a1b2c3'])->assertOk()->assertJsonPath('data.color', '#A1B2C3');

    $changed = territoryUpload(territoryShape(['name' => $first->name, 'private' => 'origen nuevo'], -69));
    $token = $this->postJson($preview, ['level' => $level, 'mode' => 'individual', 'territory_id' => $first->id, 'file' => $changed])
        ->assertOk()->assertJsonPath('data.expected_version_id', $initial)
        ->assertJsonPath('data.territories.0.color', '#A1B2C3')->json('data.token');
    $updated = $this->postJson($import, ['file' => $changed, 'token' => $token])->assertCreated()
        ->assertJsonPath('data.publication_status', 'pending')->assertJsonPath('data.current_version.summary.feature_count', 2)
        ->assertJsonPath('data.published_version.id', $initial)->json('data.current_version.id');
    $this->postJson($import, ['file' => $changed, 'token' => $token])->assertConflict();
    $this->getJson($adminGeometry)->assertOk()->assertJsonPath('version_id', $updated)->assertJsonCount(2, 'features')
        ->assertJsonPath('features.0.properties.'.$key, $first->id)
        ->assertJsonPath('features.0.properties.color', '#A1B2C3')
        ->assertJsonPath('features.0.properties.source_properties.private', 'origen nuevo')
        ->assertJsonPath('features.0.geometry.coordinates.0.0.0.0', -69)
        ->assertJsonPath('features.1.properties.'.$key, $second->id)
        ->assertJsonPath('features.1.properties.source_properties.name', $second->name);
    $this->getJson($public)->assertOk()->assertJsonPath('features.0.geometry.coordinates.0.0.0.0', -68)
        ->assertJsonPath('features.0.properties.color', '#A1B2C3')->assertJsonPath('features.1.properties.color', $second->color);
    $this->getJson('/api/admin/territorial-boundaries/'.$level.'/'.$first->id)->assertOk()
        ->assertJsonPath('properties.'.$key, $first->id)->assertJsonPath('geometry.coordinates.0.0.0.0', -69);
    $this->putJson($url, ['category' => 'boundaries', 'expected_version_id' => $updated, 'expected_published_version_id' => $initial])->assertOk();
    $this->getJson($public)->assertOk()->assertJsonCount(2, 'features')->assertJsonPath('features.0.geometry.coordinates.0.0.0.0', -69)
        ->assertJsonPath('features.1.properties.'.$key, $second->id);
    $this->deleteJson($url, ['expected_version_id' => $updated, 'expected_published_version_id' => $updated])->assertOk();
    $this->getJson($public)->assertOk()->assertJsonCount(0, 'features');

    $this->postJson($preview, ['level' => $level, 'mode' => 'individual', 'territory_id' => $first->id, 'file' => $file])
        ->assertOk()->assertJsonPath('data.can_confirm', false)->assertJsonPath('data.token', null);
})->with(['region', 'province', 'municipality']);

it('proyecta todas las delimitaciones administrativas en una consulta y conserva las archivadas', function (): void {
    $layer = MapLayer::factory()->create(['kind' => 'boundary', 'category' => 'boundaries', 'boundary_level' => 'municipality', 'region_id' => null]);
    $version = MapLayerVersion::factory()->for($layer)->create();
    $municipalities = Municipality::factory()->count(3)->create();
    foreach ($municipalities as $index => $municipality) {
        MapFeature::factory()->for($version)->create([
            'municipality_id' => $municipality->id,
            'position' => $index + 1,
            'properties' => [],
            'geom' => 'SRID=4326;POLYGON((-68 -16,-67 -16,-67 -15,-68 -16))',
        ]);
    }
    $layer->forceFill(['published_version_id' => $version->id, 'published_at' => now(), 'published_by' => $this->editor->id])->save();
    $municipalities[1]->update(['active' => false]);
    $municipalities[2]->delete();

    $url = '/api/admin/map-layers/'.$layer->id.'/geojson';
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $response = $this->getJson($url)->assertOk()->assertJsonCount(3, 'features');
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $projectionQueries = array_filter($queries, fn (array $query): bool => preg_match('/"(map_features|municipalities|regions|provinces)"/', $query['query']) === 1);
    expect($projectionQueries)->toHaveCount(1)
        ->and(json_decode($response->getContent())->features[0]->properties->source_properties)->toBeInstanceOf(stdClass::class);
    $response->assertJsonPath('features.2.properties.municipality_id', $municipalities[2]->id);

    $this->putJson('/api/admin/map-layers/'.$layer->id.'/publication', [
        'category' => 'boundaries', 'expected_version_id' => $version->id, 'expected_published_version_id' => $version->id,
    ])->assertUnprocessable()->assertJsonPath('message', 'La versión contiene territorios archivados. Actualice la delimitación.');
    expect($layer->refresh()->published_version_id)->toBe($version->id);

    $this->actingAs(User::factory()->create(), 'api')->getJson($url)->assertForbidden();
    $this->getJson('/api/public/municipality-boundaries')->assertOk()->assertJsonCount(1, 'features')
        ->assertJsonPath('features.0.properties.municipality_id', $municipalities[0]->id)
        ->assertJsonMissingPath('features.0.properties.source_properties');
});

it('mantiene las propiedades originales en el GeoJSON de capas temáticas', function (): void {
    $properties = ['name' => 'Estación local', 'height' => 1234];
    $file = territoryUpload(['type' => 'Feature', 'properties' => $properties, 'geometry' => [
        'type' => 'Point', 'coordinates' => [-68, -16],
    ]]);
    $layer = $this->postJson('/api/admin/map-layers', ['name' => 'Estaciones', 'kind' => 'overlay', 'file' => $file])
        ->assertCreated()->json('data');

    $response = $this->getJson('/api/admin/map-layers/'.$layer['id'].'/geojson')->assertOk()
        ->assertJsonPath('version_id', $layer['current_version']['id'])
        ->assertJsonPath('features.0.geometry.type', 'Point')
        ->assertJsonMissingPaths(['features.0.properties.color', 'features.0.properties.source_properties']);
    expect($response->json('features.0.properties'))->toEqualCanonicalizing($properties);
});

it('valida códigos literales, equivalencias, conflictos y resoluciones manuales', function (): void {
    $first = Municipality::factory()->create(['name' => 'Ancoraimes', 'official_code' => '020202']);
    $second = Municipality::factory()->create(['name' => 'Sica Sica']);
    $ambiguousA = Municipality::factory()->create(['name' => 'Villa Nueva']);
    $ambiguousB = Municipality::factory()->create(['name' => 'Villa Nueva']);
    $preview = '/api/admin/territorial-boundaries/preview';
    $options = ['level' => 'municipality', 'mode' => 'complete', 'name_attribute' => 'm'];
    $file = territoryUpload(
        territoryShape(['m' => 'Villa Ancoraimes', 'C_UT' => '020202', 'PROVINCIA' => 'Provincia discrepante']),
        territoryShape(['m' => 'Sicasica'], -67),
        territoryShape(['m' => 'VILLA NUEVA'], -66),
        territoryShape(['m' => 'Nombre desconocido'], -65),
    );

    $this->postJson($preview, $options + ['file' => $file])->assertOk()
        ->assertJsonPath('data.can_confirm', false)->assertJsonCount(1, 'data.issues.ambiguous')
        ->assertJsonCount(1, 'data.issues.unmatched')->assertJsonCount(2, 'data.issues.missing')
        ->assertJsonPath('data.territories.0.source_code', '020202')
        ->assertJsonPath('data.territories.0.territory_id', $first->id)
        ->assertJsonPath('data.territories.1.territory_id', $second->id);

    $this->postJson($preview, $options + ['file' => $file, 'matches' => [3 => $ambiguousA->id, 4 => $ambiguousB->id]])
        ->assertOk()->assertJsonPath('data.can_confirm', true)->assertJsonPath('data.summary.manual_count', 2)
        ->assertJsonPath('data.territories.2.status', 'manual')->assertJsonCount(1, 'data.issues.territorial_discrepancies');
    $this->postJson($preview, $options + ['file' => $file, 'matches' => [1 => $second->id, 3 => $ambiguousA->id, 4 => $ambiguousB->id]])
        ->assertOk()->assertJsonPath('data.issues.invalid_matches.0.reason', 'automatic_match_exists')->assertJsonPath('data.token', null);

    $contradictory = territoryUpload(territoryShape(['m' => $second->name, 'C_UT' => '020202']));
    $this->postJson($preview, ['level' => 'municipality', 'mode' => 'individual', 'name_attribute' => 'm', 'territory_id' => $second->id, 'file' => $contradictory])
        ->assertOk()->assertJsonCount(1, 'data.issues.conflicts')->assertJsonPath('data.can_confirm', false);

    $duplicates = territoryUpload(territoryShape(['m' => $second->name]), territoryShape(['m' => $second->name], -67));
    $this->postJson($preview, $options + ['file' => $duplicates])
        ->assertOk()->assertJsonCount(1, 'data.issues.duplicates')->assertJsonPath('data.can_confirm', false);
});

it('rechaza un archivo diferente, una revisión vencida y a usuarios sin permisos de nivel', function (): void {
    $region = Region::factory()->create();
    $file = territoryUpload(territoryShape(['name' => $region->name]));
    $options = ['level' => 'region', 'mode' => 'complete', 'file' => $file];
    $preview = '/api/admin/territorial-boundaries/preview';
    $import = '/api/admin/territorial-boundaries/import';

    $token = $this->postJson($preview, $options)->assertOk()->json('data.token');
    $this->postJson($import, ['file' => territoryUpload(territoryShape(['name' => $region->name], -69)), 'token' => $token])
        ->assertUnprocessable()->assertJsonValidationErrors('file');
    $other = User::factory()->create();
    $other->givePermissionTo('maps.create');
    $this->actingAs($other, 'api')->postJson($preview, $options)->assertForbidden();
    $this->postJson($import, ['file' => $file, 'token' => $token])->assertUnprocessable()->assertJsonValidationErrors('token');
    $this->actingAs($this->editor, 'api');
    $region->update(['name' => 'Nombre distinto al revisado']);
    $this->postJson($import, ['file' => $file, 'token' => $token])->assertConflict();
    expect(Storage::disk('local')->allFiles())->toBe([]);
    $this->travel(21)->minutes();
    $this->postJson($import, ['file' => $file, 'token' => $token])->assertUnprocessable()->assertJsonValidationErrors('token');
});

it('informa geometrías inválidas y controla por separado los recursos de delimitaciones', function (): void {
    $region = Region::factory()->create();
    $preview = '/api/admin/territorial-boundaries/preview';
    $file = territoryUpload(territoryShape(['name' => $region->name]));
    $options = ['level' => 'region', 'mode' => 'complete'];
    config(['maps.max_positions' => 10]);

    $this->postJson('/api/admin/map-layers/preview', ['file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->postJson($preview, $options + ['file' => $file])->assertOk()->assertJsonPath('data.can_confirm', true);
    $bad = territoryShape(['name' => $region->name]);
    $bad['geometry'] = ['type' => 'Polygon', 'coordinates' => [[[-68, -16], [-67, -15], [-68, -15], [-67, -16], [-68, -16]]]];
    $this->postJson($preview, $options + ['file' => territoryUpload($bad)])
        ->assertOk()->assertJsonPath('data.can_confirm', false)->assertJsonPath('data.issues.invalid_geometries.0.position', 1);
    $bad['geometry'] = ['type' => 'Polygon', 'coordinates' => []];
    $this->postJson($preview, $options + ['file' => territoryUpload($bad)])
        ->assertOk()->assertJsonPath('data.issues.invalid_geometries.0.position', 1);
    $this->postJson($preview, $options + ['file' => UploadedFile::fake()->createWithContent('falso.zip', 'Rar!')])
        ->assertUnprocessable()->assertJsonValidationErrors('file');
    config(['maps.max_territorial_positions' => 10]);
    $this->postJson($preview, $options + ['file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('prevalece sobre el límite regional anterior al publicar de forma atómica', function (): void {
    $region = Region::factory()->create();
    $legacy = MapLayer::factory()->create(['kind' => 'boundary', 'category' => 'boundaries', 'region_id' => $region->id]);
    $legacyVersion = MapLayerVersion::factory()->for($legacy)->create();
    MapFeature::factory()->for($legacyVersion)->create(['geom' => 'SRID=4326;POLYGON((-68 -16,-67 -16,-67 -15,-68 -16))']);
    $legacy->forceFill(['published_version_id' => $legacyVersion->id, 'published_at' => now(), 'published_by' => $this->editor->id])->save();

    $file = territoryUpload(territoryShape(['name' => $region->name]));
    $token = $this->postJson('/api/admin/territorial-boundaries/preview', ['file' => $file, 'level' => 'region', 'mode' => 'complete'])->assertOk()->json('data.token');
    $layer = $this->postJson('/api/admin/territorial-boundaries/import', ['file' => $file, 'token' => $token])->assertCreated()->json('data');
    $this->getJson('/api/admin/regions/'.$region->id.'/boundary')->assertOk()->assertJsonPath('geometry.type', 'MultiPolygon');
    $this->getJson('/api/public/region-boundaries')->assertOk()->assertJsonCount(1, 'features')->assertJsonPath('features.0.properties.layer_id', $legacy->id);
    $this->putJson('/api/admin/map-layers/'.$layer['id'].'/publication', [
        'category' => 'boundaries', 'expected_version_id' => $layer['current_version']['id'], 'expected_published_version_id' => null,
    ])->assertOk();
    $this->getJson('/api/public/region-boundaries')->assertOk()->assertJsonCount(1, 'features')->assertJsonPath('features.0.properties.layer_id', $layer['id']);
    $this->getJson('/api/public/map-layers/'.$legacy->id.'/geojson')->assertNotFound();
    expect($legacy->fresh()->published_version_id)->toBeNull()->and($legacyVersion->features()->count())->toBe(1);
});

it('exige en PostGIS que una geometría versionada identifique un territorio del nivel de la capa', function (): void {
    $layer = MapLayer::factory()->create(['kind' => 'boundary', 'category' => 'boundaries', 'boundary_level' => 'province', 'region_id' => null]);
    $version = MapLayerVersion::factory()->for($layer)->create();
    $region = Region::factory()->create();
    $province = Province::factory()->create();
    $geometry = 'SRID=4326;POLYGON((-68 -16,-67 -16,-67 -15,-68 -16))';

    expect(fn () => DB::transaction(fn () => MapFeature::factory()->for($version)->create(['region_id' => $region->id, 'geom' => $geometry])))
        ->toThrow(QueryException::class);
    $feature = MapFeature::factory()->for($version)->create(['province_id' => $province->id, 'geom' => $geometry]);
    expect(fn () => DB::transaction(fn () => MapFeature::factory()->for($version)->create(['province_id' => $province->id, 'geom' => $geometry, 'position' => 2])))
        ->toThrow(QueryException::class)
        ->and($feature->fresh()->province_id)->toBe($province->id);
});
