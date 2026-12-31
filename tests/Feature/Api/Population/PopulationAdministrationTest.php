<?php

use App\Models\Population\Census;
use App\Models\Population\CensusMedianAge;
use App\Models\Population\CensusPopulation;
use App\Models\Territory\Municipality;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->user = User::factory()->create();
    $this->user->givePermissionTo(['population.view', 'population.create', 'population.update', 'population.delete']);
    $this->census = Census::factory()->create(['year' => 2024]);
    $this->municipality = Municipality::factory()->create(['official_code' => '020101']);
    $this->groupUrl = "/api/admin/population/censuses/{$this->census->id}/municipalities/{$this->municipality->id}/urban/male";
    $this->group = fn (int $age, int $population, array $extra = []) => CensusPopulation::factory()->create([
        'census_id' => $this->census->id, 'municipality_id' => $this->municipality->id,
        'area' => 'urban', 'sex' => 'male', 'age_from' => $age, 'population' => $population, ...$extra,
    ]);
    $this->byAge = [5, ...array_fill(0, 18, 0), 7];
});

it('exige sesión y el permiso de cada operación', function (string $method, string $path): void {
    $url = '/api/admin/population/'.strtr($path, ['{c}' => $this->census->id, '{m}' => $this->municipality->id]);

    $this->json($method, $url)->assertUnauthorized();
    $this->actingAs(User::factory()->create(), 'api')->json($method, $url)->assertForbidden();
})->with([
    ['GET', 'censuses'], ['POST', 'censuses'], ['GET', 'censuses/{c}'], ['PATCH', 'censuses/{c}'], ['DELETE', 'censuses/{c}'],
    ['GET', 'municipalities/{m}'], ['PUT', 'censuses/{c}/municipalities/{m}/urban/male'],
    ['DELETE', 'censuses/{c}/municipalities/{m}/urban/male'], ['POST', 'censuses/{c}/import'],
]);

it('da a los roles de consulta solo el permiso de ver', function (): void {
    $user = User::factory()->create()->assignRole('tecnico');

    $this->actingAs($user, 'api')->getJson('/api/admin/population/censuses')->assertOk();
    $this->putJson($this->groupUrl, ['by_age' => $this->byAge])->assertForbidden();
});

it('resume un censo por municipio y lo compara con el censo anterior', function (): void {
    ($this->group)(0, 10);
    ($this->group)(95, 5, ['area' => 'rural', 'sex' => 'female']);
    ($this->group)(0, 12, ['census_id' => Census::factory()->create(['year' => 2012])->id]);
    Census::factory()->create(['year' => 2001]);
    $empty = Municipality::factory()->create();

    $response = $this->actingAs($this->user, 'api')->getJson("/api/admin/population/censuses/{$this->census->id}")
        ->assertOk()
        ->assertJsonPath('data.population', 15)
        ->assertJsonCount(2, 'data.groups')
        ->assertJsonPath('data.groups.0.area', 'urban')
        ->assertJsonPath('data.groups.0.by_age.0', 10)
        ->assertJsonPath('data.groups.1.by_age.19', 5);

    $rows = collect($response->json('data.municipalities'))->keyBy('id');
    expect($rows)->toHaveCount(2)
        ->and($rows[$this->municipality->id])->toMatchArray(['population' => 15, 'urban' => 10, 'rural' => 5, 'men' => 10, 'women' => 5, 'previous_population' => 12])
        ->and($rows[$empty->id])->toMatchArray(['population' => 0, 'previous_population' => 0]);
});

it('no compara el primer censo', function (): void {
    ($this->group)(0, 10);

    $this->actingAs($this->user, 'api')->getJson("/api/admin/population/censuses/{$this->census->id}")
        ->assertOk()->assertJsonPath('data.municipalities.0.previous_population', null);
});

it('muestra un municipio en todos los censos', function (): void {
    ($this->group)(20, 8);
    Census::factory()->create(['year' => 2012]);

    $this->actingAs($this->user, 'api')->getJson("/api/admin/population/municipalities/{$this->municipality->id}")
        ->assertOk()
        ->assertJsonPath('data.municipality.id', $this->municipality->id)
        ->assertJsonPath('data.censuses.*.year', [2012, 2024])
        ->assertJsonPath('data.censuses.0.groups', [])
        ->assertJsonPath('data.censuses.1.groups.0.by_age.4', 8);
});

it('reemplaza solo el grupo editado y no guarda edades sin personas', function (): void {
    ($this->group)(0, 10);
    ($this->group)(5, 3);
    $other = ($this->group)(5, 3, ['sex' => 'female']);

    $this->actingAs($this->user, 'api')->putJson($this->groupUrl, ['by_age' => $this->byAge])
        ->assertOk()->assertJsonPath('data.population', 12);

    expect($this->census->populations()->where('sex', 'male')->orderBy('age_from')->pluck('population', 'age_from')->all())->toBe([0 => 5, 95 => 7]);
    $this->assertModelExists($other);
});

it('rechaza un grupo inválido sin cambiar los datos', function (array $byAge): void {
    ($this->group)(0, 10);

    $this->actingAs($this->user, 'api')->putJson($this->groupUrl, ['by_age' => $byAge])->assertUnprocessable();
    $this->assertDatabaseCount('census_populations', 1);
})->with([
    'faltan edades' => [[1, 2]],
    'negativo' => [[-1, ...array_fill(0, 19, 1)]],
    'decimal' => [[1.5, ...array_fill(0, 19, 1)]],
    'sin personas' => [array_fill(0, 20, 0)],
]);

it('elimina un grupo', function (): void {
    ($this->group)(0, 10);

    $this->actingAs($this->user, 'api')->deleteJson($this->groupUrl)->assertNoContent();
    $this->deleteJson($this->groupUrl)->assertNotFound();
    $this->assertDatabaseEmpty('census_populations');
});

it('administra censos y protege los que tienen información', function (): void {
    $this->actingAs($this->user, 'api');
    $payload = ['year' => 2036, 'reference_date' => '2036-05-01', 'source' => 'INE, Censo 2036'];

    $id = $this->postJson('/api/admin/population/censuses', $payload)->assertCreated()->assertJsonPath('data.population', 0)->json('data.id');
    $this->postJson('/api/admin/population/censuses', $payload)->assertUnprocessable()->assertJsonValidationErrors('year');
    $this->patchJson("/api/admin/population/censuses/{$id}", [...$payload, 'source' => 'INE'])->assertOk()->assertJsonPath('data.source', 'INE');
    $this->deleteJson("/api/admin/population/censuses/{$id}")->assertNoContent();

    CensusMedianAge::factory()->create(['census_id' => $this->census->id]);
    $this->deleteJson("/api/admin/population/censuses/{$this->census->id}")->assertConflict();
    $this->assertModelExists($this->census);
});

it('valida la carga masiva antes de guardarla', function (): void {
    ($this->group)(0, 10);
    $url = "/api/admin/population/censuses/{$this->census->id}/import";
    $row = ['line' => 2, 'code' => '020101', 'area' => 'urban', 'sex' => 'male', 'by_age' => $this->byAge];
    $rows = [$row, [...$row, 'sex' => 'female']];
    $this->actingAs($this->user, 'api');

    $this->postJson($url, ['dry_run' => true, 'rows' => $rows])->assertOk()
        ->assertJsonPath('data', ['total' => 2, 'created' => 1, 'updated' => 1, 'population' => 24, 'saved' => false]);
    expect($this->census->populations()->sum('population'))->toBe(10);

    $this->postJson($url, ['dry_run' => false, 'rows' => $rows])->assertOk()->assertJsonPath('data.saved', true);
    expect($this->census->populations()->sum('population'))->toBe(24);

    $this->postJson($url, ['dry_run' => false, 'rows' => [$row, $row, [...$row, 'code' => '999999']]])
        ->assertUnprocessable()->assertJsonValidationErrors(['rows.1.code', 'rows.2.code']);
});
