<?php

use App\Models\Content\ThematicArea;
use Database\Seeders\ThematicAreaSeeder;
use Illuminate\Database\QueryException;

it('muestra en el menú solo las temáticas publicadas y en su orden', function (): void {
    ThematicArea::factory()->published()->create(['slug' => 'segunda', 'sort_order' => 2]);
    ThematicArea::factory()->published()->create(['slug' => 'primera', 'sort_order' => 1]);
    ThematicArea::factory()->create(['slug' => 'borrador']);
    ThematicArea::factory()->create(['slug' => 'programada', 'published_at' => now()->addDay()]);

    $this->getJson(route('public.thematic-areas.index'))
        ->assertOk()
        ->assertJsonPath('data.*.slug', ['primera', 'segunda'])
        ->assertJsonStructure(['data' => [['id', 'name', 'slug', 'description']]])
        ->assertJsonMissingPath('data.0.published_at');
});

it('no muestra una temática inicial hasta que se publica', function (): void {
    $this->seed(ThematicAreaSeeder::class);

    $this->getJson('/api/public/thematic-areas')->assertOk()->assertJsonCount(0, 'data');

    ThematicArea::where('slug', 'poblacion')->sole()->update(['published_at' => now()]);

    $this->getJson('/api/public/thematic-areas')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'poblacion');
});

it('impide repetir el slug de una temática', function (): void {
    ThematicArea::factory()->create(['slug' => 'poblacion']);

    ThematicArea::factory()->create(['slug' => 'poblacion']);
})->throws(QueryException::class);
