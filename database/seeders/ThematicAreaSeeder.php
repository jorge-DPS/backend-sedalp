<?php

namespace Database\Seeders;

use App\Models\Content\ThematicArea;
use Illuminate\Database\Seeder;

class ThematicAreaSeeder extends Seeder
{
    public function run(): void
    {
        // Cada temática se publica cuando su pantalla ya puede mostrar datos.
        // firstOrCreate conserva el nombre, el orden y la publicación que ya se hayan editado.
        ThematicArea::firstOrCreate(['slug' => 'poblacion'], [
            'name' => 'Población',
            'description' => 'Población de los censos 2001, 2012 y 2024 por departamento, región, provincia y municipio.',
            'sort_order' => 1,
        ]);

        ThematicArea::firstOrCreate(['slug' => 'educacion'], [
            'name' => 'Educación',
            'sort_order' => 2,
        ]);
    }
}
