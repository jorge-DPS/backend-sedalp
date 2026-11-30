<?php

use App\Enums\Territory\BoundaryLevel;
use App\Models\Territory\MapFeature;
use App\Models\Territory\Municipality;
use App\Models\Territory\Region;
use App\Models\User;
use App\Services\Territory\MapFileService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\Territory\TerritoryCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

it('importa y publica los tres archivos territoriales reales contra el catálogo sembrado', function (): void {
    $directory = getenv('SIMRED_BOUNDARY_ARCHIVE_DIR');
    $this->seed([RolesAndPermissionsSeeder::class, TerritoryCatalogSeeder::class]);
    $user = User::factory()->create();
    $user->givePermissionTo(['maps.create', 'maps.update', 'maps.view', 'maps.publish', 'regions.update', 'provinces.update', 'municipalities.update']);
    $this->actingAs($user, 'api');
    Storage::fake('local');
    $original = getenv('SIMRED_BOUNDARY_MUNICIPAL_ORIGINAL');
    if ($original && is_file($original)) {
        $this->post('/api/admin/territorial-boundaries/preview', [
            'level' => 'municipality', 'mode' => 'complete', 'file' => new UploadedFile($original, basename($original), null, null, true),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    $files = [
        'region' => ['ADM_006_Limites_Regionales.zip', 7, 111831],
        'province' => ['ADM_003_Provincias_Departamento_de_La_Paz.zip', 20, 133092],
        'municipality' => ['ADM_007_Municipios_La_Paz_ZIP_corregido.zip', 87, 215828],
    ];
    $publicVersions = [];
    foreach ($files as $level => [$filename, $count, $positions]) {
        $path = $directory.DIRECTORY_SEPARATOR.$filename;
        expect(is_readable($path))->toBeTrue();
        $file = fn (): UploadedFile => new UploadedFile($path, $filename, null, null, true);

        if ($level === 'region') {
            $region = Region::query()->where('name', 'REGIÓN AMAZÓNICA')->sole();
            $this->post('/api/admin/map-layers', [
                'name' => 'Prueba de integridad regional', 'kind' => 'boundary', 'region_id' => $region->id, 'file' => $file(),
            ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
            $this->assertDatabaseCount('region_boundaries', 0);
        }
        if ($level === 'municipality') {
            expect(fn () => app(MapFileService::class)->read($file()))
                ->toThrow(ValidationException::class, 'La capa supera el límite de coordenadas permitido.');
        }
        $report = $this->post('/api/admin/territorial-boundaries/preview', ['level' => $level, 'mode' => 'complete', 'file' => $file()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.summary.source_srid', 32719)
            ->assertJsonPath('data.summary.srid', 4326)->assertJsonPath('data.summary.feature_count', $count)
            ->assertJsonPath('data.summary.position_count', $positions)->json('data');
        expect(array_filter(Arr::except($report['issues'], ['territorial_discrepancies'])))->toBe([])
            ->and($report['summary']['automatic_count'])->toBe($count)
            ->and($report['token'])->toBeString();

        $draft = $this->post('/api/admin/territorial-boundaries/import', ['file' => $file(), 'token' => $report['token']], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.boundary_level', $level)
            ->assertJsonPath('data.current_version.summary.feature_count', $count)
            ->assertJsonPath('data.current_version.summary.position_count', $positions)->json('data');
        $public = '/api/public/'.$level.'-boundaries';
        $this->getJson($public)->assertOk()->assertJsonCount(0, 'features');
        $this->putJson('/api/admin/map-layers/'.$draft['id'].'/publication', [
            'category' => 'boundaries', 'expected_version_id' => $draft['current_version']['id'], 'expected_published_version_id' => null,
        ])->assertOk()->assertJsonPath('data.publication_status', 'published');
        $publicVersions[$level] = $draft['current_version']['id'];

        $published = $this->getJson($public)->assertOk()->assertJsonCount($count, 'features')->json('features');
        expect(array_unique(array_column(array_column($published, 'properties'), $level.'_id')))->toHaveCount($count);
        if ($level === 'municipality') {
            $ayoAyo = Municipality::query()->where('name', 'Ayo Ayo')->firstOrFail();
            $feature = MapFeature::query()->where('municipality_id', $ayoAyo->id)->sole();
            $admin = $this->getJson('/api/admin/map-layers/'.$draft['id'].'/geojson')->assertOk()
                ->assertJsonPath('version_id', $draft['current_version']['id'])->assertJsonCount($count, 'features');
            $adminAyoAyo = collect($admin->json('features'))->firstWhere('properties.municipality_id', $ayoAyo->id)['properties'];
            expect($feature->properties['C_UT'])->toBe('021303')
                ->and($adminAyoAyo['name'])->toBe('Ayo Ayo')
                ->and($adminAyoAyo['source_properties']['C_UT'])->toBe('021303')
                ->and($adminAyoAyo['province_name'])->toBe('AROMA')
                ->and($adminAyoAyo['color'])->toBe($ayoAyo->color)
                ->and(Municipality::query()->whereNotNull('official_code')->count())->toBe(0)
                ->and(collect($report['territories'])->firstWhere('name', 'Ayo Ayo')['source_code'])->toBe('021303');
            $territories = collect($published)->pluck('properties')->keyBy('name');
            expect($report['issues']['territorial_discrepancies'])->toBe([])
                ->and($territories['Cajuata']['province_name'])->toBe('INQUISIVI')
                ->and($territories['Cajuata']['region_name'])->toBe('REGIÓN YUNGAS')
                ->and($territories['Copacabana']['province_name'])->toBe('MANCO KAPAC')
                ->and($territories['Copacabana']['region_name'])->toBe('REGIÓN ALTIPLANO NORTE');
            if (getenv('SIMRED_BOUNDARY_SPATIAL_REPORT') === '1') {
                $comparison = compareBoundaryArchiveDiscrepancies($report['issues']['territorial_discrepancies'], $publicVersions);
                fwrite(STDERR, json_encode($comparison, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL);
                fwrite(STDERR, json_encode([
                    'summary' => $report['summary'],
                    'admin_properties' => Arr::only($adminAyoAyo, ['municipality_id', 'name', 'color', 'official_code', 'province_id', 'province_name', 'region_id', 'region_name'])
                        + ['source_properties' => Arr::only($adminAyoAyo['source_properties'], ['C_UT', 'MUN_TIOC'])],
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL);
            }
        }
        unset($report, $published);
    }
})->skip(fn (): bool => ! is_dir(getenv('SIMRED_BOUNDARY_ARCHIVE_DIR') ?: ''), 'Configure SIMRED_BOUNDARY_ARCHIVE_DIR con los ZIP territoriales originales y el ZIP municipal corregido.');

/** @param list<array<string, mixed>> $issues
 * @param  array<string, int>  $versions
 * @return list<array<string, mixed>>
 */
function compareBoundaryArchiveDiscrepancies(array $issues, array $versions): array
{
    return array_map(function (array $issue) use ($versions): array {
        $level = BoundaryLevel::from($issue['level']);
        $key = $level->foreignKey();
        $sources = $issue['level'] === 'region' ? [$issue['source_name'], 'REGIÓN '.$issue['source_name']] : [$issue['source_name']];
        $source = ($level->model())::query()->whereIn(DB::raw('lower(name)'), array_map(mb_strtolower(...), $sources))->sole();
        $municipal = MapFeature::query()->where('map_layer_version_id', $versions['municipality'])->where('municipality_id', $issue['territory_id'])->sole();
        $parents = MapFeature::query()->where('map_layer_version_id', $versions[$level->value])
            ->whereIn($key, [$source->id, $issue['catalog_id']])->get(['id', $key])->keyBy($key);
        $overlap = function (int $parentId) use ($municipal): float {
            $ratio = DB::selectOne('SELECT CASE WHEN ST_Intersects(m.geom, p.geom)
                THEN 100 * ST_Area(ST_CollectionExtract(ST_Intersection(m.geom, p.geom), 3)::geography)
                / NULLIF(ST_Area(m.geom::geography), 0) ELSE 0 END AS ratio
                FROM map_features AS m CROSS JOIN map_features AS p WHERE m.id = ? AND p.id = ?', [$municipal->id, $parentId]);

            return round((float) $ratio->ratio, 4);
        };

        return [
            'municipality' => Municipality::findOrFail($issue['territory_id'])->name,
            'level' => $level->value,
            'shapefile_parent' => $issue['source_name'],
            'catalog_parent' => $issue['catalog_name'],
            'shapefile_overlap_pct' => $overlap($parents[$source->id]->id),
            'catalog_overlap_pct' => $overlap($parents[$issue['catalog_id']]->id),
        ];
    }, $issues);
}
