<?php

namespace Database\Seeders\Investment;

use Illuminate\Database\Seeder;

class GadlpProjects2027Seeder extends Seeder
{
    public function run(): void
    {
        $result = InvestmentSeedData::projects('GADLP', 'gadlp');
        $this->command?->info('GADLP: '.$result['created'].' nuevos; '.$result['skipped'].' existentes conservados.');
    }
}
