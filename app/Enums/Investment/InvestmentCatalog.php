<?php

namespace App\Enums\Investment;

use App\Models\Investment\Institution;
use App\Models\Investment\InterventionType;
use App\Models\Investment\ProjectStatus;
use App\Models\Investment\Sector;
use App\Models\Investment\StrategicAxis;
use Illuminate\Database\Eloquent\Model;

enum InvestmentCatalog: string
{
    case INSTITUTIONS = 'institutions';
    case SECTORS = 'sectors';
    case STRATEGIC_AXES = 'strategic_axes';
    case INTERVENTION_TYPES = 'intervention_types';
    case PROJECT_STATUSES = 'project_statuses';

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::INSTITUTIONS => Institution::class,
            self::SECTORS => Sector::class,
            self::STRATEGIC_AXES => StrategicAxis::class,
            self::INTERVENTION_TYPES => InterventionType::class,
            self::PROJECT_STATUSES => ProjectStatus::class,
        };
    }

    public function findEntry(string $entry): Model
    {
        $id = filter_var($entry, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        $model = $this->model();

        return $model::query()->findOrFail($id);
    }
}
