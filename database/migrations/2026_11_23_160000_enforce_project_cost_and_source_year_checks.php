<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE projects
                ADD CONSTRAINT projects_total_cost_bob_not_nan_check
                    CHECK (total_cost_bob IS NULL OR total_cost_bob <> 'NaN'::numeric),
                ADD CONSTRAINT projects_source_year_check
                    CHECK (source_year IS NULL OR source_year BETWEEN 1900 AND 2100)
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE projects
                DROP CONSTRAINT projects_total_cost_bob_not_nan_check,
                DROP CONSTRAINT projects_source_year_check
            SQL);
    }
};
