<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('census_populations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('census_id')->constrained()->restrictOnDelete();
            $table->foreignId('municipality_id')->index()->constrained()->restrictOnDelete();
            $table->string('area', 10);
            $table->string('sex', 10);
            $table->smallInteger('age_from')->comment('Edad inicial del grupo quinquenal: 20 es 20 a 24 años. 95 es 95 años o más.');
            $table->integer('population')->comment('Personas censadas. Una combinación sin fila equivale a 0 personas.');
            $table->timestamps();

            $table->unique(['census_id', 'municipality_id', 'area', 'sex', 'age_from'], 'census_populations_group_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE census_populations
                ADD CONSTRAINT census_populations_area_check CHECK (area IN ('urban', 'rural')),
                ADD CONSTRAINT census_populations_sex_check CHECK (sex IN ('male', 'female')),
                ADD CONSTRAINT census_populations_age_check CHECK (age_from BETWEEN 0 AND 95 AND age_from % 5 = 0),
                ADD CONSTRAINT census_populations_population_check CHECK (population >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('census_populations');
    }
};
