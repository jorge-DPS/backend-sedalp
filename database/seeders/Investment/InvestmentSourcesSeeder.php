<?php

namespace Database\Seeders\Investment;

use Illuminate\Database\Seeder;

class InvestmentSourcesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['GADLP', 'ABC'] as $code) {
            InvestmentSeedData::source($code, true);
        }
    }
}
