<?php

namespace Database\Seeders;

use Database\Seeders\Investment\InvestmentSeeder;
use Database\Seeders\Municipal\MunicipalAuthorities2026Seeder;
use Database\Seeders\Population\PopulationSeeder;
use Database\Seeders\Territory\TerritoryCatalogSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            // Seguridad y administración
            RolesAndPermissionsSeeder::class,
            PositionSeeder::class,
            SuperAdminSeeder::class,

            // Contenido institucional
            SiteContentPermissionsSeeder::class,
            SiteContentSeeder::class,

            // Catálogo territorial
            TerritoryCatalogSeeder::class,

            // Autoridades municipales
            MunicipalAuthorities2026Seeder::class,

            // Inversiones
            InvestmentSeeder::class,

            // Temáticas
            ThematicAreaSeeder::class,
            PopulationSeeder::class,
        ]);
    }
}
