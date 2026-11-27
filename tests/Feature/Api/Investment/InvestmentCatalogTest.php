<?php

use App\Enums\Auth\PermissionName;
use App\Models\Investment\Institution;
use App\Models\Investment\InterventionType;
use App\Models\Investment\Project;
use App\Models\Investment\ProjectStatus;
use App\Models\Investment\Sector;
use App\Models\Investment\StrategicAxis;
use App\Models\User;
use Illuminate\Support\Facades\Event;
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

it('crea, consulta y desactiva o reactiva entradas de cada catálogo', function (string $catalog, array $fields): void {
    auth('api')->user()->givePermissionTo([
        Permission::findOrCreate(PermissionName::INVESTMENT_CATALOGS_CREATE->value, 'api'),
        Permission::findOrCreate(PermissionName::INVESTMENT_CATALOGS_UPDATE->value, 'api'),
    ]);

    $url = '/api/admin/investment/catalogs/'.$catalog;
    $data = ['name' => 'Catálogo de prueba', ...$fields];
    $id = $this->postJson($url, $data)
        ->assertCreated()->assertJsonPath('data.active', true)->json('data.id');
    $entryUrl = "$url/$id";

    $this->getJson($entryUrl)->assertOk()->assertExactJson(['data' => ['id' => $id, 'active' => true, ...$data]]);
    $this->patchJson($entryUrl, [...$data, 'active' => false])
        ->assertOk()->assertJsonPath('data.active', false);
    $this->getJson('/api/admin/investment/catalogs')->assertOk()->assertJsonCount(0, 'data.'.$catalog);
    $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.active', false);
    $this->putJson($entryUrl, ['active' => true])->assertOk()->assertJsonPath('data.active', true);
    $this->getJson('/api/admin/investment/catalogs')->assertOk()->assertJsonPath('data.'.$catalog.'.0.id', $id);
    $this->deleteJson($entryUrl)->assertMethodNotAllowed();
})->with([
    'instituciones' => ['institutions', ['code' => 'TEST-01']],
    'sectores' => ['sectors', []],
    'ejes estratégicos' => ['strategic_axes', []],
    'tipos de intervención' => ['intervention_types', []],
    'estados' => ['project_statuses', ['code' => 'TEST-01', 'traffic_light' => 'amber']],
]);

it('valida los campos habilitados y mantiene reservados los identificadores históricos', function (): void {
    auth('api')->user()->givePermissionTo([
        Permission::findOrCreate(PermissionName::INVESTMENT_CATALOGS_CREATE->value, 'api'),
        Permission::findOrCreate(PermissionName::INVESTMENT_CATALOGS_UPDATE->value, 'api'),
    ]);

    $status = ProjectStatus::factory()->create(['name' => 'Estado archivado', 'code' => 'HIST']);
    $status->delete();
    $statusUrl = '/api/admin/investment/catalogs/project_statuses';
    $this->postJson($statusUrl, ['name' => $status->name, 'code' => $status->code, 'traffic_light' => 'blue'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'code', 'traffic_light']);
    $this->patchJson("$statusUrl/$status->id", ['active' => true])->assertNotFound();
    $this->getJson($statusUrl)->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/admin/investment/catalogs/institutions', ['name' => 'Institución de prueba', 'active' => 'yes'])
        ->assertUnprocessable()->assertJsonValidationErrors(['code', 'active']);

    Sector::factory()->create(['name' => 'Nombre ya registrado']);
    $sector = Sector::factory()->create();
    $this->patchJson('/api/admin/investment/catalogs/sectors/'.$sector->id, ['name' => 'Nombre ya registrado'])
        ->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->getJson('/api/admin/investment/catalogs/users')->assertNotFound();
    $this->getJson($statusUrl.'/9999999999999999999999')->assertNotFound();
});

it('conserva proyectos publicados al desactivar una institución e impide asignarla a proyectos nuevos', function (): void {
    $user = auth('api')->user();
    $user->givePermissionTo([
        Permission::findOrCreate(PermissionName::INVESTMENT_CATALOGS_UPDATE->value, 'api'),
        Permission::findOrCreate(PermissionName::INVESTMENT_PROJECTS_CREATE->value, 'api'),
    ]);
    $institution = Institution::factory()->create();
    $project = Project::factory()->published()->for($institution)->create();

    $this->patchJson('/api/admin/investment/catalogs/institutions/'.$institution->id, ['active' => false])
        ->assertOk()->assertJsonPath('data.active', false);
    $this->postJson('/api/admin/investment/projects', ['institution_id' => $institution->id, 'name' => 'Proyecto ficticio'])
        ->assertUnprocessable()->assertJsonValidationErrors('institution_id');
    $this->getJson('/api/public/investment/projects/'.$project->id)
        ->assertOk()->assertJsonPath('data.institution.id', $institution->id);
    $this->getJson('/api/public/investment/dashboard?institution_id='.$institution->id)
        ->assertOk()->assertJsonPath('data.project_count', 1);
});

it('mantiene independientes los permisos de alta, modificación y lectura de catálogos', function (): void {
    $url = '/api/admin/investment/catalogs/sectors';
    $sector = Sector::factory()->create();

    $this->getJson($url)->assertOk();
    $this->postJson($url, ['name' => 'Sector de prueba'])->assertForbidden();
    $this->patchJson("$url/$sector->id", ['active' => false])->assertForbidden();

    $writer = User::factory()->create();
    $writer->givePermissionTo(Permission::findOrCreate(PermissionName::INVESTMENT_CATALOGS_CREATE->value, 'api'));
    $this->actingAs($writer, 'api')->postJson($url, ['name' => 'Sector de prueba'])->assertCreated();
    $this->patchJson("$url/$sector->id", ['active' => false])->assertForbidden();
    $this->getJson($url)->assertForbidden();
});

it('aplica el estado solicitado aunque cambie el catálogo después de la primera lectura', function (): void {
    auth('api')->user()->givePermissionTo(Permission::findOrCreate(PermissionName::INVESTMENT_CATALOGS_UPDATE->value, 'api'));
    $sector = Sector::factory()->create();
    $event = 'eloquent.retrieved: '.Sector::class;
    $changed = false;

    Event::listen($event, function (Sector $retrieved) use ($sector, &$changed): void {
        if (! $changed && $retrieved->is($sector)) {
            $changed = true;
            Sector::query()->whereKey($sector->id)->update(['active' => false]);
        }
    });

    try {
        $this->patchJson('/api/admin/investment/catalogs/sectors/'.$sector->id, ['active' => true])
            ->assertOk()->assertJsonPath('data.active', true);
    } finally {
        Event::forget($event);
    }

    expect($changed)->toBeTrue()
        ->and($sector->fresh()->active)->toBeTrue();
});
