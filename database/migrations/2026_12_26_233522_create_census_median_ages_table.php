<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('census_median_ages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('census_id')->constrained()->restrictOnDelete();
            $table->foreignId('municipality_id')->index()->constrained()->restrictOnDelete();
            $table->string('area', 10);
            $table->string('sex', 10);
            $table->decimal('median_age', 4, 1)->comment('Publicada por el INE. No se puede obtener sumando ni promediando municipios.');
            $table->timestamps();

            $table->unique(['census_id', 'municipality_id', 'area', 'sex'], 'census_median_ages_group_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE census_median_ages
                ADD CONSTRAINT census_median_ages_area_check CHECK (area IN ('total', 'urban', 'rural')),
                ADD CONSTRAINT census_median_ages_sex_check CHECK (sex IN ('total', 'male', 'female')),
                ADD CONSTRAINT census_median_ages_median_age_check CHECK (median_age BETWEEN 0 AND 120)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('census_median_ages');
    }
};
