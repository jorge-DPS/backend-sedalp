<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('censuses', function (Blueprint $table): void {
            $table->id();
            $table->smallInteger('year')->unique();
            $table->date('reference_date');
            $table->string('source', 200);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE censuses ADD CONSTRAINT censuses_year_check CHECK (year BETWEEN 1900 AND 2100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('censuses');
    }
};
