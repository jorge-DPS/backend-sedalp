<?php

namespace Database\Seeders\Investment;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Initial, non-destructive load of the institutional workbook. */
class InvestmentSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            // Serialize this initial load and prevent concurrent inserts into its target tables.
            if (DB::connection()->getDriverName() !== 'pgsql') {
                throw new RuntimeException('Esta carga requiere PostgreSQL.');
            }
            DB::statement('LOCK TABLE institutions, sectors, strategic_axes, intervention_types, project_statuses, investment_sources, projects, project_provinces, project_municipalities, project_budgets IN SHARE ROW EXCLUSIVE MODE');
            $this->call([
                InvestmentCatalogSeeder::class,
                InvestmentSourcesSeeder::class,
                GadlpProjects2027Seeder::class,
                AbcProjects2026Seeder::class,
            ]);
        });
        $this->command?->info('Carga inicial confirmada. Los proyectos nuevos quedan publicados; los existentes se conservan sin cambios.');
    }
}
