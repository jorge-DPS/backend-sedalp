<?php

namespace Database\Seeders\Investment;

use Illuminate\Database\Seeder;

class AbcProjects2026Seeder extends Seeder
{
    public function run(): void
    {
        $result = InvestmentSeedData::projects('ABC', 'abc');
        $this->command?->info('ABC: '.$result['created'].' nuevos; '.$result['skipped'].' existentes conservados.');
    }
}
