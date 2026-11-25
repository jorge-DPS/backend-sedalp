<?php

use App\Enums\Auth\PermissionName;
use App\Models\Investment\Institution;
use App\Models\Investment\InterventionType;
use App\Models\Investment\ProjectStatus;
use App\Models\Investment\Sector;
use App\Models\Investment\StrategicAxis;
use App\Models\User;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate(PermissionName::INVESTMENT_CATALOGS_VIEW->value, 'api'));

    $this->actingAs($user, 'api');
});

it('devuelve los cinco catálogos de inversión disponibles en orden por nombre y con sus campos exactos', function (): void {
    $catalogs = [
        'institutions' => [Institution::class, ['code' => 'TEST-002'], ['code' => 'TEST-001']],
        'sectors' => [Sector::class, [], []],
        'strategic_axes' => [StrategicAxis::class, [], []],
        'intervention_types' => [InterventionType::class, [], []],
        'project_statuses' => [
            ProjectStatus::class,
            ['code' => 'TEST-002', 'traffic_light' => 'green'],
            ['code' => 'TEST-001', 'traffic_light' => 'red'],
        ],
    ];

    $expected = [];
    foreach ($catalogs as $key => [$model, $alfaFields, $zetaFields]) {
        $zeta = $model::factory()->create(['name' => 'Zeta', ...$zetaFields]);
        $alfa = $model::factory()->create(['name' => 'Alfa', ...$alfaFields]);
        $model::factory()->inactive()->create(['name' => 'Inactivo']);
        $model::factory()->create(['name' => 'Archivado', 'active' => true])->delete();

        $expected[$key] = [
            ['id' => $alfa->id, 'name' => 'Alfa', 'active' => true, ...$alfaFields],
            ['id' => $zeta->id, 'name' => 'Zeta', 'active' => true, ...$zetaFields],
        ];
    }

    $this->getJson('/api/admin/investment/catalogs')
        ->assertOk()
        ->assertExactJson(['data' => $expected]);
});

it('devuelve un arreglo vacío por cada catálogo cuando no hay registros', function (): void {
    $response = $this->getJson('/api/admin/investment/catalogs')->assertOk();

    // Decodificar como objetos permite distinguir [] de {} en el contrato JSON.
    $payload = json_decode($response->getContent(), flags: JSON_THROW_ON_ERROR);

    expect($payload)->toEqual((object) ['data' => (object) [
        'institutions' => [],
        'sectors' => [],
        'strategic_axes' => [],
        'intervention_types' => [],
        'project_statuses' => [],
    ]]);
});
