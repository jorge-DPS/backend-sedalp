<?php

namespace Database\Seeders\Investment;

use App\Models\Investment\Institution;
use App\Models\Investment\InterventionType;
use App\Models\Investment\InvestmentSource;
use App\Models\Investment\Project;
use App\Models\Investment\ProjectStatus;
use App\Models\Investment\Sector;
use App\Models\Investment\StrategicAxis;
use App\Models\Territory\Municipality;
use App\Models\Territory\Province;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RuntimeException;

final class InvestmentSeedData
{
    public static function read(string $file): array
    {
        $contents = file_get_contents(__DIR__.'/data/'.$file.'.json');
        if ($contents === false) {
            throw new RuntimeException('No se pudo leer el conjunto: '.$file);
        }
        return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    }

    private static function normalized(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }

    /** Resolve a single existing record without relying on hardcoded primary keys. */
    public static function named(string $model, string $name, bool $required = true): ?Model
    {
        $matches = $model::withTrashed()->get()->filter(fn (Model $item) => self::normalized($item->name) === self::normalized($name));
        if ($matches->count() > 1) {
            throw new RuntimeException("Nombre ambiguo en {$model}: {$name}");
        }
        $item = $matches->first();
        if ($item && ($item->trashed() || ! $item->active)) {
            throw new RuntimeException("Registro inactivo o eliminado: {$model} / {$name}");
        }
        if (! $item && $required) {
            throw new RuntimeException("Falta el registro de catálogo: {$model} / {$name}");
        }
        return $item;
    }

    public static function institution(string $code): Institution
    {
        $matches = Institution::withTrashed()->whereRaw('upper(code) = ?', [$code])->get();
        if ($matches->count() !== 1 || $matches->first()->trashed() || ! $matches->first()->active) {
            throw new RuntimeException("Institución ausente, ambigua o inactiva: {$code}");
        }
        return $matches->first();
    }

    public static function sourceDefinition(string $code): array
    {
        return match ($code) {
            'GADLP' => [
                'title' => 'POA 2027 GADLP — base estratégica de proyectos',
                'source_type' => 'POA',
                'fiscal_year' => 2027,
                'document_reference' => 'BD_GADLP_POA2027 — BD Estrategica Proyectos GADLP ABC 2027 (1).xlsx',
                'notes' => 'Datos de la base consolidada recibida, no verificados contra los documentos primarios. Sector, tipo y nombre corto cruzados con DISTRIB según Listas!B32. Fuente de financiamiento asumida como departamental según Listas!B36. Año de referencia POA 2027; fecha de emisión no acreditada.',
            ],
            'ABC' => [
                'title' => 'Agenda ABC mayo 2026 — base estratégica La Paz',
                'source_type' => 'Agenda ABC',
                'fiscal_year' => null,
                'document_reference' => 'BD_ABC_LaPaz — BD Estrategica Proyectos GADLP ABC 2027 (1).xlsx',
                'notes' => 'Fuente de referencia: Agenda ABC mayo 2026. Datos de la base consolidada, no verificados contra el documento primario. Cobertura territorial inferida y pendiente de validación con Regional ABC La Paz (Listas!B34); condición inferida (B35); presupuesto 2027 no informado (B33).',
            ],
            default => throw new RuntimeException('Institución no prevista: '.$code),
        };
    }

    public static function source(string $code, bool $create = false): InvestmentSource
    {
        $institution = self::institution($code);
        $definition = self::sourceDefinition($code);
        $matches = InvestmentSource::query()->where('institution_id', $institution->id)->where('title', $definition['title'])->get();
        if ($matches->count() > 1) {
            throw new RuntimeException('Fuente duplicada: '.$definition['title']);
        }
        if ($matches->isNotEmpty()) {
            $source = $matches->first();
            if ($source->document_reference !== $definition['document_reference']) {
                throw new RuntimeException('Fuente existente con otra referencia: '.$definition['title']);
            }
            return $source;
        }
        if (! $create) {
            throw new RuntimeException('Ejecute InvestmentSourcesSeeder primero.');
        }
        return InvestmentSource::create(['institution_id' => $institution->id, ...$definition]);
    }

    /** Load only new records; preserve existing administrative changes and publication. */
    public static function projects(string $code, string $file): array
    {
        $institution = self::institution($code);
        $source = self::source($code);
        $created = 0;
        $skipped = 0;
        $seen = [];
        foreach (self::read($file) as $row) {
            $attributes = $row['project'];
            $identifier = $attributes['source_code'];
            if (isset($seen[$identifier])) {
                throw new RuntimeException('Código duplicado en datos: '.$identifier);
            }
            $seen[$identifier] = true;
            $matches = Project::withTrashed()->where('institution_id', $institution->id)
                ->where('source_code', $identifier)->where('source_year', $attributes['source_year'])->get();
            if ($matches->count() > 1) {
                throw new RuntimeException('Clave de origen duplicada: '.$identifier);
            }
            if ($matches->isNotEmpty()) {
                $existing = $matches->first();
                if ($existing->trashed() || (int) $existing->primary_investment_source_id !== (int) $source->id) {
                    throw new RuntimeException('Proyecto preexistente incompatible o eliminado: '.$identifier.'. No se sobrescribió.');
                }
                // Preserve any changes made through the administration, including budgets and pivots.
                $skipped++;
                continue;
            }
            $catalogs = $row['catalogs'];
            $provinceIds = [];
            foreach ($row['provinces'] as $name) {
                $provinceIds[] = self::named(Province::class, $name)->id;
            }
            $municipalityIds = [];
            foreach ($row['municipalities'] as $beneficiary) {
                $municipality = self::named(Municipality::class, $beneficiary['name']);
                $province = self::named(Province::class, $beneficiary['province']);
                if ((int) $municipality->province_id !== (int) $province->id) {
                    throw new RuntimeException("Provincia del municipio incompatible: {$identifier} / {$beneficiary['name']}");
                }
                $municipalityIds[] = $municipality->id;
            }
            $project = Project::create([
                ...$attributes,
                'institution_id' => $institution->id,
                'primary_investment_source_id' => $source->id,
                'sector_id' => self::named(Sector::class, $catalogs['sector'])->id,
                'strategic_axis_id' => self::named(StrategicAxis::class, $catalogs['strategic_axis'])->id,
                'intervention_type_id' => self::named(InterventionType::class, $catalogs['intervention_type'])->id,
                'project_status_id' => self::named(ProjectStatus::class, $catalogs['project_status'])->id,
                'main_province_id' => self::named(Province::class, $row['main_province'])->id,
                'published_at' => now(),
            ]);
            // Explicit source coverage is kept separate from municipality-derived coverage.
            $project->provinces()->sync(array_values(array_unique($provinceIds)));
            $project->municipalities()->sync(array_values(array_unique($municipalityIds)));
            $project->budgets()->create([
                ...$row['budget'],
                'investment_source_id' => $source->id,
                'source_reference' => $attributes['source_reference'],
                'funding_source' => $code === 'GADLP' ? $attributes['funding_source'] : null,
                'notes' => $code === 'ABC' ? 'Presupuesto 2027 no informado en la fuente (N/D); no equivale a cero.' : 'Importe informado en el POA 2027 de la base consolidada.',
            ]);
            $created++;
        }
        return ['created' => $created, 'skipped' => $skipped];
    }
}
