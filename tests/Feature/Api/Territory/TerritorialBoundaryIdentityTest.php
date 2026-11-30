<?php

use App\Models\Territory\Municipality;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    $user = User::factory()->create();
    $user->givePermissionTo(['maps.create', 'municipalities.update']);
    $this->actingAs($user, 'api');
});

function identityUpload(array ...$properties): UploadedFile
{
    $features = array_map(fn (array $attributes): array => [
        'type' => 'Feature',
        'properties' => $attributes,
        'geometry' => ['type' => 'Polygon', 'coordinates' => [[[-68, -17], [-67, -17], [-67, -16], [-68, -17]]]],
    ], $properties);

    return UploadedFile::fake()->createWithContent('identidades.geojson', json_encode([
        'type' => 'FeatureCollection', 'features' => $features,
    ], JSON_THROW_ON_ERROR));
}

it('mantiene bloqueado el conflicto reconocido al resolver manualmente o elegir otros atributos', function (string $mode, array $selection): void {
    $byCode = Municipality::factory()->create(['name' => 'Municipio Código', 'official_code' => '020101']);
    $byName = Municipality::factory()->create(['name' => 'Municipio Nombre', 'official_code' => '020102']);
    $attributes = ['MUN_TIOC' => $byName->name, 'C_UT' => '020101', 'alternate_name' => $byCode->name, 'alternate_code' => '020102'];
    $payload = ['level' => 'municipality', 'mode' => $mode];
    if ($mode === 'individual') {
        $target = $selection === [] ? $byCode : $byName;
        $payload['territory_id'] = $target->id;
        $payload['matches'] = [1 => $target->id];
        $payload['file'] = identityUpload($attributes);
    } else {
        $payload['matches'] = [1 => $byName->id];
        $payload['file'] = identityUpload($attributes, ['MUN_TIOC' => $byCode->name]);
    }

    $this->postJson('/api/admin/territorial-boundaries/preview', $payload + $selection)->assertOk()
        ->assertJsonPath('data.can_confirm', false)
        ->assertJsonPath('data.territories.0.status', 'conflict')
        ->assertJsonPath('data.issues.conflicts.0.position', 1)
        ->assertJsonPath('data.token', null);

    $this->assertDatabaseCount('map_layers', 0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'completa con manual' => ['complete', []],
    'individual con manual' => ['individual', []],
    'individual con código desactivado' => ['individual', ['code_attribute' => null]],
    'individual con otro código' => ['individual', ['code_attribute' => 'alternate_code']],
]);

it('conserva el conflicto del nombre reconocido aunque se seleccione un nombre alternativo', function (): void {
    $byCode = Municipality::factory()->create(['name' => 'Municipio Código', 'official_code' => '020101']);
    $byName = Municipality::factory()->create(['name' => 'Municipio Nombre', 'official_code' => '020102']);
    $this->postJson('/api/admin/territorial-boundaries/preview', [
        'level' => 'municipality', 'mode' => 'individual', 'territory_id' => $byCode->id, 'name_attribute' => 'alternate_name',
        'file' => identityUpload(['MUN_TIOC' => $byName->name, 'C_UT' => '020101', 'alternate_name' => $byCode->name]),
    ])->assertOk()->assertJsonPath('data.issues.conflicts.0.position', 1)->assertJsonPath('data.token', null);
});

it('rechaza seleccionar manualmente un municipio con código conocido diferente del archivo', function (): void {
    $selected = Municipality::factory()->create(['name' => 'Municipio Existente', 'official_code' => '020101']);
    $this->postJson('/api/admin/territorial-boundaries/preview', [
        'level' => 'municipality', 'mode' => 'individual', 'territory_id' => $selected->id, 'matches' => [1 => $selected->id],
        'file' => identityUpload(['MUN_TIOC' => 'Nombre desconocido', 'C_UT' => '020102']),
    ])->assertOk()->assertJsonPath('data.territories.0.status', 'conflict')->assertJsonPath('data.token', null);
});

it('conserva la contradicción con el código registrado del nombre reconocido aunque el código de origen sea desconocido', function (): void {
    $byName = Municipality::factory()->create(['name' => 'Nombre Reconocido', 'official_code' => '020101']);
    $alternative = Municipality::factory()->create(['name' => 'Nombre Alternativo', 'official_code' => null]);
    $this->postJson('/api/admin/territorial-boundaries/preview', [
        'level' => 'municipality', 'mode' => 'individual', 'territory_id' => $alternative->id, 'name_attribute' => 'alias',
        'file' => identityUpload(['MUN_TIOC' => $byName->name, 'C_UT' => '020102', 'alias' => $alternative->name]),
    ])->assertOk()->assertJsonPath('data.territories.0.status', 'conflict')->assertJsonPath('data.token', null);
});

it('detecta nombres reconocidos contradictorios en filas con columnas heterogéneas', function (): void {
    $first = Municipality::factory()->create(['name' => 'Municipio Inicial', 'official_code' => '020101']);
    Municipality::factory()->create(['name' => 'Municipio Segundo', 'official_code' => '020102']);
    $this->postJson('/api/admin/territorial-boundaries/preview', [
        'level' => 'municipality', 'mode' => 'complete',
        'file' => identityUpload(
            ['MUN_TIOC' => $first->name, 'C_UT' => '020101'],
            ['name' => $first->name, 'C_UT' => '020102'],
        ),
    ])->assertOk()->assertJsonPath('data.issues.conflicts.0.position', 2)->assertJsonPath('data.token', null);
});

it('no permite escoger otro territorio si un nombre reconocido identifica al primero sin código', function (): void {
    $named = Municipality::factory()->create(['name' => 'Identidad Reconocida']);
    $requested = Municipality::factory()->create(['name' => 'Identidad Alternativa']);
    $file = identityUpload(['name' => $named->name, 'alias' => 'Nombre desconocido']);
    $this->postJson('/api/admin/territorial-boundaries/preview', [
        'level' => 'municipality', 'mode' => 'individual', 'territory_id' => $requested->id,
        'name_attribute' => 'alias', 'matches' => [1 => $requested->id], 'file' => $file,
    ])->assertOk()->assertJsonPath('data.issues.invalid_matches.0.reason', 'not_a_candidate')->assertJsonPath('data.token', null);
});

it('bloquea un código reconocido de un territorio archivado aunque se indique otro municipio vigente', function (): void {
    $archived = Municipality::factory()->create(['name' => 'Municipio Archivado', 'official_code' => '020101']);
    $target = Municipality::factory()->create(['name' => 'Municipio Vigente', 'official_code' => null]);
    $archived->delete();

    $this->postJson('/api/admin/territorial-boundaries/preview', [
        'level' => 'municipality', 'mode' => 'individual', 'territory_id' => $target->id,
        'file' => identityUpload(['MUN_TIOC' => $target->name, 'C_UT' => '020101']),
    ])->assertOk()->assertJsonPath('data.territories.0.status', 'conflict')
        ->assertJsonPath('data.territories.0.warnings.0', 'archived_code')->assertJsonPath('data.token', null);
});

it('permite el código literal y las resoluciones manuales compatibles y vuelve a validar al confirmar', function (): void {
    $known = Municipality::factory()->create(['name' => 'Municipio Código', 'official_code' => '020101']);
    $first = Municipality::factory()->create(['name' => 'Nombre homónimo']);
    $second = Municipality::factory()->create(['name' => 'Nombre homónimo']);
    $preview = '/api/admin/territorial-boundaries/preview';
    $file = identityUpload(['MUN_TIOC' => 'Desconocido', 'C_UT' => '020101']);
    $this->postJson($preview, ['level' => 'municipality', 'mode' => 'individual', 'territory_id' => $known->id, 'file' => $file])
        ->assertOk()->assertJsonPath('data.can_confirm', true)->assertJsonPath('data.territories.0.source_code', '020101')
        ->assertJsonPath('data.territories.0.territory_id', $known->id);

    $ambiguous = identityUpload(['MUN_TIOC' => 'Nombre homónimo', 'C_UT' => '020102']);
    $payload = ['level' => 'municipality', 'mode' => 'individual', 'territory_id' => $first->id, 'file' => $ambiguous];
    $this->postJson($preview, $payload)->assertOk()
        ->assertJsonPath('data.issues.ambiguous.0.candidate_ids', [$first->id, $second->id])
        ->assertJsonPath('data.territories.0.warnings.0', 'unknown_code');
    $token = $this->postJson($preview, $payload + ['matches' => [1 => $first->id]])->assertOk()
        ->assertJsonPath('data.can_confirm', true)->assertJsonPath('data.territories.0.status', 'manual')->json('data.token');

    expect($first->fresh()->official_code)->toBeNull();
    $first->update(['official_code' => '020103']);
    $this->postJson('/api/admin/territorial-boundaries/import', ['file' => $ambiguous, 'token' => $token])->assertConflict();
    $this->assertDatabaseCount('map_layers', 0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});
