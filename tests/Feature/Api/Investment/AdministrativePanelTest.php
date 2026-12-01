<?php

use App\Enums\Auth\PermissionName;
use App\Models\Investment\Institution;
use App\Models\Investment\InterventionType;
use App\Models\Investment\Project;
use App\Models\Investment\ProjectBudget;
use App\Models\Investment\ProjectStatus;
use App\Models\Investment\StrategicAxis;
use App\Models\Territory\Municipality;
use App\Models\Territory\Province;
use App\Models\Territory\Region;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionName::INVESTMENT_PROJECTS_VIEW->value, PermissionName::INVESTMENT_BUDGETS_VIEW->value);
    $this->actingAs($user, 'api');
    $this->gadlp = Institution::factory()->create(['code' => 'GADLP']);
    $this->abc = Institution::factory()->create(['code' => 'ABC']);
    $this->delayed = ProjectStatus::factory()->create(['code' => 'paralizado_retrasado', 'traffic_light' => 'amber']);
});

it('compara instituciones y estados con todos los proyectos administrativos y solo publicados en público', function (): void {
    $execution = ProjectStatus::factory()->create(['code' => 'en_ejecucion', 'traffic_light' => 'amber']);
    $financing = ProjectStatus::factory()->create(['code' => 'gestion_financiamiento', 'traffic_light' => 'amber']);
    $pipeline = ProjectStatus::factory()->create(['code' => 'sin_inicio_cartera', 'traffic_light' => 'amber']);
    $gadlp = Project::factory()->for($this->gadlp);
    $abc = Project::factory()->for($this->abc);
    $project = $gadlp->for($this->delayed, 'projectStatus')->create([
        'total_cost_bob' => '100.25', 'project_condition' => 'new', 'condition_origin' => 'declared',
    ]);
    $publicGadlp = $gadlp->for($execution, 'projectStatus')->published()->create(['total_cost_bob' => '40.75']);
    $publicAbc = $abc->for($execution, 'projectStatus')->published()->create(['total_cost_bob' => '210.00']);
    $abc->for($financing, 'projectStatus')->create(['total_cost_bob' => '10.00']);
    $abc->for($pipeline, 'projectStatus')->create(['total_cost_bob' => '8.00']);
    $gadlp->for($this->delayed, 'projectStatus')->create(['total_cost_bob' => '1000.00'])->delete();
    Project::factory()->published()->for($execution, 'projectStatus')->create(['total_cost_bob' => '1000.00']);
    ProjectBudget::factory()->for($project)->reported('50.00')->create(['fiscal_year' => 2027]);
    ProjectBudget::factory()->for($publicGadlp)->reported('0.00')->create(['fiscal_year' => 2027]);
    ProjectBudget::factory()->for($publicAbc)->create(['fiscal_year' => 2027]);

    $filters = '?fiscal_year=2027';
    $this->getJson('/api/admin/investment/dashboard'.$filters)->assertOk()
        ->assertJsonPath('meta.coverage', 'available_administrative_records')
        ->assertJsonPath('data.project_count', 5)
        ->assertJsonPath('data.total_cost.known_amount_bob', '369.00')
        ->assertJsonPath('data.institutions.gadlp.project_count', 2)
        ->assertJsonPath('data.institutions.gadlp.total_cost.known_amount_bob', '141.00')
        ->assertJsonPath('data.institutions.gadlp.annual_budget.known_amount_bob', '50.00')
        ->assertJsonPath('data.institutions.gadlp.conditions.new_count', 1)
        ->assertJsonPath('data.institutions.gadlp.delayed_count', 1)
        ->assertJsonPath('data.institutions.abc.total_cost.known_amount_bob', '228.00')
        ->assertJsonPath('data.institutions.abc.annual_budget.unavailable_count', 1)
        ->assertJsonPath('data.institutions.abc.in_execution_count', 1)
        ->assertJsonPath('data.institutions.abc.financing_or_pipeline_count', 2);

    $distribution = $this->getJson('/api/admin/investment/distributions'.$filters)->assertOk()
        ->assertJsonPath('data.totals.project_count', 5)->assertJsonCount(4, 'data.project_statuses');
    $statuses = collect($distribution->json('data.project_statuses'))->keyBy('category.code');
    $running = $statuses['en_ejecucion'];
    expect($running['category']['traffic_light'])->toBe('amber')
        ->and($running['metrics']['institutions']['gadlp']['project_count'])->toBe(1)
        ->and($running['metrics']['institutions']['abc']['project_count'])->toBe(1)
        ->and($running['metrics']['total_cost']['known_amount_bob'])->toBe('250.75')
        ->and($statuses['paralizado_retrasado']['metrics']['project_count'])->toBe(1);

    $this->getJson('/api/public/investment/dashboard'.$filters)->assertOk()
        ->assertJsonPath('meta.coverage', 'available_published_records')
        ->assertJsonPath('data.project_count', 3)
        ->assertJsonPath('data.total_cost.known_amount_bob', '1250.75')
        ->assertJsonPath('data.annual_budget.known_amount_bob', '0.00')
        ->assertJsonMissingPath('data.institutions');
    $this->getJson('/api/public/investment/distributions'.$filters)->assertOk()
        ->assertJsonCount(1, 'data.project_statuses')->assertJsonMissingPath('data.totals');
});

it('calcula porcentajes por institución y filtro y distingue cero de información ausente', function (): void {
    $axis = StrategicAxis::factory()->create();
    $emptyAxis = StrategicAxis::factory()->create();
    $abcType = InterventionType::factory()->create();
    $unknownType = InterventionType::factory()->create();
    $province = Province::factory()->create();
    $gadlp = Project::factory()->for($this->gadlp);
    $abc = Project::factory()->for($this->abc);
    $reported = $gadlp->for($axis)->create();
    $zero = $gadlp->create();
    $unavailable = $gadlp->for($emptyAxis, 'strategicAxis')->create();
    $otherProvince = $gadlp->for($axis)->create();
    $abcReported = $abc->for($abcType)->for($axis)->create(['total_cost_bob' => '5.00']);
    $abcUnclassified = $abc->create(['total_cost_bob' => '1.00']);
    $abcUnknown = $abc->for($unknownType, 'interventionType')->create();
    $gadlpType = $gadlp->for($abcType)->create(['total_cost_bob' => '90.00']);
    foreach ([$reported, $zero, $unavailable, $abcReported, $abcUnclassified, $abcUnknown, $gadlpType] as $project) {
        $project->provinces()->attach($province);
    }
    ProjectBudget::factory()->for($reported)->reported('50.00')->create(['fiscal_year' => 2027]);
    ProjectBudget::factory()->for($zero)->reported('0.00')->create(['fiscal_year' => 2027]);
    ProjectBudget::factory()->for($unavailable)->create(['fiscal_year' => 2027]);
    ProjectBudget::factory()->for($otherProvince)->reported('150.00')->create(['fiscal_year' => 2027]);
    ProjectBudget::factory()->for($zero)->reported('0.00')->create(['fiscal_year' => 2028]);
    $url = '/api/admin/investment/distributions';
    $result = $this->getJson($url.'?fiscal_year=2027&province_id='.$province->id)->assertOk()->json('data');
    $axes = collect($result['strategic_axes'])->keyBy('category.id');
    $types = collect($result['intervention_types'])->keyBy('category.id');

    expect($axes[$axis->id]['participation_percentage'])->toBe('100.00')
        ->and($axes[$axis->id]['metrics']['project_count'])->toBe(1)
        ->and($axes['']['category']['name'])->toBe('Sin clasificación')
        ->and($axes['']['participation_percentage'])->toBe('0.00')
        ->and($axes[$emptyAxis->id]['participation_percentage'])->toBeNull()
        ->and($types[$abcType->id]['participation_percentage'])->toBe('83.33')
        ->and($types[$abcType->id]['metrics']['project_count'])->toBe(1)
        ->and($types['']['participation_percentage'])->toBe('16.67')
        ->and($types[$unknownType->id]['participation_percentage'])->toBeNull();

    $department = $this->getJson($url.'?fiscal_year=2027')->assertOk()->json('data.strategic_axes');
    $department = collect($department)->keyBy('category.id');
    expect($department['']['participation_percentage'])->toBe('0.00')
        ->and($department[$axis->id]['metrics']['annual_budget']['known_amount_bob'])->toBe('200.00');
    $zeroDenominator = $this->getJson($url.'?fiscal_year=2028')->assertOk()->json('data.strategic_axes');
    expect(collect($zeroDenominator)->pluck('participation_percentage')->all())->each->toBeNull();
});

it('consolida cada territorio sin duplicar proyectos y aplica todas las prioridades en orden', function (): void {
    [$blocked, $coverage, $followUp, $normal, $empty] = Province::factory()->count(5)->create()->all();
    $region = Region::factory()->create();
    $localMunicipalities = Municipality::factory()->count(2)->for($blocked)->for($region)->create();
    $otherMunicipality = Municipality::factory()->for($coverage)->for($region)->create();
    $delayed = Project::factory()->for($this->gadlp)->for($this->delayed, 'projectStatus')->state(['total_cost_bob' => '100.00']);
    $abc = Project::factory()->for($this->abc)->state(['total_cost_bob' => '10.00']);
    $multi = $delayed->create();
    $multi->provinces()->attach([$blocked->id, $coverage->id]);
    $multi->municipalities()->attach([...$localMunicipalities->modelKeys(), $otherMunicipality->id]);
    ProjectBudget::factory()->for($multi)->reported('9.00')->create(['fiscal_year' => 2027]);
    foreach ($delayed->count(2)->create() as $project) {
        $project->municipalities()->attach($localMunicipalities->first());
    }
    $abc->create()->provinces()->attach($coverage);
    $delayed->create()->provinces()->attach($followUp);
    foreach ($abc->count(5)->create() as $index => $project) {
        $project->provinces()->attach($index < 2 ? $followUp : $normal);
    }
    $abc->create();

    $url = '/api/admin/investment/territories';
    $query = '?fiscal_year=2027&province_id='.$blocked->id;
    $response = $this->getJson($url.'/provinces'.$query)->assertOk()
        ->assertJsonPath('meta.territorial_scope', 'department')
        ->assertJsonPath('unassigned.project_count', 1);
    $provinces = collect($response->json('data'))->keyBy('territory.id');
    expect($provinces[$blocked->id]['metrics']['project_count'])->toBe(3)
        ->and($provinces[$blocked->id]['metrics']['total_cost']['known_amount_bob'])->toBe('300.00')
        ->and($provinces[$blocked->id]['metrics']['annual_budget']['known_amount_bob'])->toBe('9.00')
        ->and($provinces[$blocked->id]['dialogue_priority'])->toBe('Destrabar obras')
        ->and($provinces[$coverage->id]['metrics']['project_count'])->toBe(2)
        ->and($provinces[$coverage->id]['dialogue_priority'])->toBe('Ampliar cobertura')
        ->and($provinces[$followUp->id]['dialogue_priority'])->toBe('Seguimiento')
        ->and($provinces[$normal->id]['dialogue_priority'])->toBe('Normal')
        ->and($provinces[$empty->id]['metrics']['has_registered_data'])->toBeFalse()
        ->and($provinces[$empty->id]['metrics']['total_cost']['known_amount_bob'])->toBeNull()
        ->and($provinces[$empty->id]['dialogue_priority'])->toBeNull();

    $filtered = $this->getJson($url.'/provinces'.$query.'&territorial_scope=filtered')->assertOk()
        ->assertJsonPath('meta.territorial_scope', 'filtered')->json('data');
    $filtered = collect($filtered)->keyBy('territory.id');
    expect($filtered[$coverage->id]['metrics']['project_count'])->toBe(1)
        ->and($filtered[$followUp->id]['metrics']['has_registered_data'])->toBeFalse();

    $this->getJson($url.'/regions')->assertOk()
        ->assertJsonPath('data.0.territory.id', $region->id)
        ->assertJsonPath('data.0.metrics.project_count', 3)
        ->assertJsonPath('data.0.metrics.total_cost.known_amount_bob', '300.00')
        ->assertJsonPath('unassigned.project_count', 8);
    $this->getJson($url.'/municipalities')->assertOk()
        ->assertJsonCount(3, 'data')->assertJsonPath('unassigned.project_count', 8);
    $this->getJson('/api/admin/investment/dashboard')->assertOk()
        ->assertJsonPath('data.project_count', 11)
        ->assertJsonPath('data.total_cost.known_amount_bob', '470.00');
    $this->getJson('/api/admin/investment/dashboard'.$query)->assertOk()->assertJsonPath('data.project_count', 3);
    $this->getJson($url.'/provinces?territorial_scope=invalid')->assertUnprocessable()->assertJsonValidationErrors('territorial_scope');
});
