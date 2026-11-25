<?php

use App\Models\Investment\Project;
use App\Models\Territory\Province;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('revierte y vuelve a ejecutar las migraciones de inversión sin modificar las provincias existentes', function (): void {
    expect(DB::connection()->getDriverName())->toBe('pgsql');

    $province = Province::factory()->create();
    $tables = ['institutions', 'sectors', 'strategic_axes', 'intervention_types', 'project_statuses', 'projects', 'project_provinces', 'project_municipalities', 'investment_sources', 'project_budgets', 'project_budget_revisions'];
    $sourceMigration = require database_path('migrations/2026_11_04_180318_add_primary_investment_source_id_to_projects_table.php');
    $historyMigration = require database_path('migrations/2026_11_05_202629_add_source_history_to_project_budget_revisions_table.php');
    $publicationMigration = require database_path('migrations/2026_11_09_201511_add_published_at_to_projects_table.php');
    $projectChecksMigration = require database_path('migrations/2026_11_23_160000_enforce_project_cost_and_source_year_checks.php');
    $schemas = [];
    $migrations = [];

    foreach ($tables as $table) {
        $schemas[$table] = [
            'columns' => Schema::getColumns($table),
            'indexes' => Schema::getIndexes($table),
            'foreign_keys' => Schema::getForeignKeys($table),
        ];
        $paths = glob(database_path('migrations/*_create_'.$table.'_table.php'));

        expect($paths)->toHaveCount(1);
        $migrations[] = require $paths[0];
    }

    $projectChecksMigration->down();
    $publicationMigration->down();
    $historyMigration->down();
    $sourceMigration->down();

    foreach (array_reverse($migrations) as $migration) {
        $migration->down();
    }

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeFalse();
    }

    $this->assertModelExists($province);

    foreach ($migrations as $migration) {
        $migration->up();
    }

    $sourceMigration->up();
    $historyMigration->up();
    $publicationMigration->up();
    $projectChecksMigration->up();

    foreach ($tables as $table) {
        expect([
            'columns' => Schema::getColumns($table),
            'indexes' => Schema::getIndexes($table),
            'foreign_keys' => Schema::getForeignKeys($table),
        ])->toBe($schemas[$table]);
    }

    $this->assertModelExists($province);
});

it('rechaza datos preexistentes incompatibles y aplica ambas restricciones cuando los datos son válidos', function (array $changes, string $constraint): void {
    $migration = require database_path('migrations/2026_11_23_160000_enforce_project_cost_and_source_year_checks.php');
    $original = ['total_cost_bob' => '12.50', 'source_year' => 2027];
    $project = Project::factory()->create($original);
    $query = DB::table('projects')->where('id', $project->id);
    $checks = DB::table('pg_constraint')->whereRaw("conrelid = 'projects'::regclass")
        ->whereIn('conname', ['projects_total_cost_bob_not_nan_check', 'projects_source_year_check']);

    $migration->down();
    $query->update($changes);

    expect(fn () => DB::transaction(fn () => $migration->up()))->toThrow(function (QueryException $exception) use ($constraint): void {
        expect($exception->getCode())->toBe('23514')
            ->and($exception->getPrevious()->getMessage())->toContain($constraint);
    });
    expect($checks->count())->toBe(0);
    $this->assertDatabaseHas('projects', ['id' => $project->id, ...$original, ...$changes]);

    $query->update($original);
    $migration->up();

    expect($checks->where('convalidated', true)->count())->toBe(2);
    $this->assertDatabaseHas('projects', ['id' => $project->id, ...$original]);
})->with([
    'costo NaN' => [['total_cost_bob' => 'NaN'], 'projects_total_cost_bob_not_nan_check'],
    'año fuera de rango' => [['source_year' => 2101], 'projects_source_year_check'],
]);
