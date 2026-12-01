<?php

namespace Database\Seeders\Investment;

use App\Models\Investment\Institution;
use App\Models\Investment\InterventionType;
use App\Models\Investment\ProjectStatus;
use App\Models\Investment\Sector;
use App\Models\Investment\StrategicAxis;
use Illuminate\Database\Seeder;
use RuntimeException;

class InvestmentCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $data = InvestmentSeedData::read('catalogs');
        foreach ($data['institutions'] as $row) {
            $existing = Institution::withTrashed()->whereRaw('upper(code) = ?', [$row['code']])->get();
            if ($existing->isEmpty()) {
                if (InvestmentSeedData::named(Institution::class, $row['name'], false)) {
                    throw new RuntimeException('Institución con nombre existente y otro código: '.$row['name']);
                }
                Institution::create([...$row, 'active' => true]);
            } else {
                InvestmentSeedData::institution($row['code']);
            }
        }
        foreach (['sectors' => Sector::class, 'strategic_axes' => StrategicAxis::class, 'intervention_types' => InterventionType::class] as $key => $model) {
            foreach ($data[$key] as $name) {
                if (! InvestmentSeedData::named($model, $name, false)) {
                    $model::create(['name' => $name, 'active' => true]);
                }
            }
        }
        foreach ($data['project_statuses'] as $row) {
            $existing = InvestmentSeedData::named(ProjectStatus::class, $row['name'], false);
            if ($existing) {
                if ($existing->traffic_light !== $row['traffic_light']) {
                    throw new RuntimeException('Semáforo existente distinto al Excel: '.$row['name']);
                }
                continue; // Keep existing canonical code and ID.
            }
            if (ProjectStatus::withTrashed()->where('code', $row['code'])->exists()) {
                throw new RuntimeException('Código de estado ocupado: '.$row['code']);
            }
            ProjectStatus::create([...$row, 'active' => true]);
        }
    }
}
