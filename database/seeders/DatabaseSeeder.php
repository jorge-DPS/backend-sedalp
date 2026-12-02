<?php

namespace Database\Seeders;

use Database\Seeders\Investment\InvestmentSeeder;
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
            \Database\Seeders\Territory\TerritoryCatalogSeeder::class,

            // Autoridades municipales
            \Database\Seeders\Municipal\MunicipalAuthorities2026Seeder::class,

            // Inversiones
            \Database\Seeders\Investment\InvestmentSeeder::class,
        ]);
    }
}
