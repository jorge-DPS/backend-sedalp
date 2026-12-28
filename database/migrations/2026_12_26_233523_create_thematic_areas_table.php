<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('thematic_areas', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 80)->unique()->comment('Identifica la pantalla y la ruta de la temática. No debe cambiar una vez publicada.');
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE thematic_areas ADD CONSTRAINT thematic_areas_sort_order_check CHECK (sort_order >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('thematic_areas');
    }
};
