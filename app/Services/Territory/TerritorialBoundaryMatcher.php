<?php

namespace App\Services\Territory;

use App\Enums\Territory\BoundaryLevel;
use App\Models\Territory\Municipality;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TerritorialBoundaryMatcher
{
    private const ALIASES = [
        'province' => [
            'general jose manuel' => 'jose manuel pando',
            'general jose manuel pando' => 'jose manuel pando',
            'sur yungas' => 'sud yungas',
        ],
        'municipality' => [
            'villa ancoraimes' => 'ancoraimes',
            'sicasica' => 'sica sica',
            'puerto mayor de carabuco' => 'puerto carabuco',
            'puerto mayor de guaqui' => 'puerto guaqui',
            'jesus de machaka' => 'jesus de machaca',
            'la marka san andres de machaca' => 'san andres de machaca',
        ],
    ];

    /** @return Collection<int, Model> */
    public function catalog(BoundaryLevel $level, bool $lock = false): Collection
    {
        $query = ($level->model())::withTrashed()->orderBy('id');
        if ($level === BoundaryLevel::MUNICIPALITY) {
            $parent = function (BelongsTo $relation) use ($lock): void {
                if ($lock) {
                    $relation->orderBy('id')->sharedLock();
                }
            };
            $query->with(['region' => $parent, 'province' => $parent]);
        }

        return ($lock ? $query->sharedLock() : $query)->get()->keyBy('id');
    }

    /** @param array<string, mixed> $options
     * @param  array<string, mixed>  $collection
     * @param  Collection<int, Model>  $catalog
     * @return array<string, mixed>
     */
    public function analyze(BoundaryLevel $level, array $options, array $collection, Collection $catalog): array
    {
        [$catalog, $archivedCatalog] = $catalog->partition(fn (Model $record): bool => ! $record->trashed());
        $fields = $this->fields($collection['features']);
        $attributes = array_keys($fields);
        $recognizedNameFields = match ($level) {
            BoundaryLevel::REGION => ['reg', 'name', 'nombre'],
            BoundaryLevel::PROVINCE => ['provincia', 'name', 'nombre'],
            BoundaryLevel::MUNICIPALITY => ['mun_tioc', 'name', 'nombre'],
        };
        $nameAttribute = $options['name_attribute'] ?? $this->firstField($attributes, $recognizedNameFields);
        $nameFields = array_filter($attributes, fn (string $field): bool => $field !== $nameAttribute && in_array(strtolower($field), $recognizedNameFields, true));
        $recognizedCodeNames = $level === BoundaryLevel::MUNICIPALITY ? ['c_ut', 'official_code', 'code'] : ['code', 'codigo'];
        $codeAttribute = array_key_exists('code_attribute', $options) ? $options['code_attribute']
            : $this->firstField($attributes, $recognizedCodeNames);
        $codeFields = array_unique(array_filter([
            $codeAttribute,
            ...array_filter($attributes, fn (string $field): bool => in_array(strtolower($field), $recognizedCodeNames, true)),
        ], fn (?string $field): bool => $field !== null));
        $officialCode = $level === BoundaryLevel::MUNICIPALITY ? 'official_code' : 'code';
        $target = isset($options['territory_id']) ? (int) $options['territory_id'] : null;
        $manual = $options['matches'] ?? [];
        $issues = [
            'attributes' => [],
            'unmatched' => [],
            'ambiguous' => [],
            'conflicts' => [],
            'source_codes' => [],
            'duplicates' => [],
            'missing' => [],
            'invalid_matches' => [],
            'invalid_geometries' => $collection['invalid_geometries'],
            'territorial_discrepancies' => [],
        ];

        foreach (['name_attribute' => $nameAttribute, 'code_attribute' => $codeAttribute] as $field => $attribute) {
            if ($attribute !== null && ! array_key_exists($attribute, $fields)) {
                $issues['attributes'][$field] = 'El atributo seleccionado no está presente.';
            }
        }
        foreach ($manual as $position => $id) {
            if (! is_int($position) || $position < 1 || $position > count($collection['features']) || ! $catalog->has((int) $id)) {
                $issues['invalid_matches'][] = ['position' => $position, 'territory_id' => (int) $id];
            }
        }

        $territories = [];
        $positionsByTerritory = [];
        $positionsByCode = [];
        foreach ($collection['features'] as $index => $feature) {
            $position = $index + 1;
            $properties = (array) $feature['properties'];
            $name = $this->attribute($properties, $nameAttribute);
            $sourceCodes = [];
            foreach ($codeFields as $field) {
                $value = $properties[$field] ?? null;
                $sourceCode = $this->attribute($properties, $field);
                if (($value !== null && ! is_string($value) && ! is_int($value))
                    || ($sourceCode !== null && strcasecmp($field, 'C_UT') === 0 && ! preg_match('/\A[0-9]{6}\z/', $sourceCode))) {
                    $issues['source_codes'][] = ['code' => $sourceCode, 'positions' => [$position], 'reason' => 'invalid_format'];
                }
                if ($sourceCode !== null) {
                    $sourceCodes[] = $sourceCode;
                }
            }
            $sourceCodes = array_values(array_unique($sourceCodes));
            foreach ($sourceCodes as $code) {
                $positionsByCode[$code][] = $position;
            }
            $code = $sourceCodes[0] ?? null;
            $names = $this->byName($catalog, $level, $name);
            $nameMatches = collect([$names, ...array_map(fn (string $field): Collection => $this->byName($catalog, $level, $this->attribute($properties, $field)), $nameFields)]);
            $codes = $catalog->filter(fn (Model $record): bool => in_array($record->{$officialCode}, $sourceCodes, true));
            $archivedCode = $archivedCatalog->contains(fn (Model $record): bool => in_array($record->{$officialCode}, $sourceCodes, true));
            $recognizedCode = $codes->count() === 1 ? $codes->first() : null;
            $identity = $recognizedCode ?? ($names->count() === 1 ? $names->first() : null);
            $differentCode = fn (?Model $candidate): bool => $code !== null
                && $candidate?->{$officialCode} !== null && $candidate->{$officialCode} !== $code;
            $candidates = $codes->isNotEmpty() ? $codes : $names;
            $record = $candidates->count() === 1 ? $candidates->first() : null;
            $status = $record === null ? ($candidates->isEmpty() ? 'unmatched' : 'ambiguous') : 'automatic';
            $requested = isset($manual[$position]) ? $catalog->get((int) $manual[$position]) : null;
            $warnings = [];

            if ($archivedCode) {
                $warnings[] = 'archived_code';
                $status = 'conflicts';
            } elseif ($code !== null && $codes->isEmpty()) {
                $warnings[] = 'unknown_code';
            }
            if (count($sourceCodes) > 1 || $nameMatches->contains(fn (Collection $matches): bool => ($identity !== null && $matches->isNotEmpty() && ! $matches->has($identity->id))
                || ($matches->count() === 1 && $differentCode($matches->first())))) {
                $warnings[] = $code === null ? 'name_conflict' : 'code_conflict';
                $status = 'conflicts';
            }
            if ($requested !== null && $status !== 'conflicts') {
                if ($status === 'automatic' && $requested->id !== $record?->id) {
                    $issues['invalid_matches'][] = ['position' => $position, 'territory_id' => $requested->id, 'reason' => 'automatic_match_exists'];
                } elseif (($status === 'ambiguous' && ! $candidates->has($requested->id))
                    || $nameMatches->contains(fn (Collection $matches): bool => $matches->isNotEmpty() && ! $matches->has($requested->id))) {
                    $issues['invalid_matches'][] = ['position' => $position, 'territory_id' => $requested->id, 'reason' => 'not_a_candidate'];
                } elseif ($target === null || $record === null || $record->id === $target) {
                    $record = $requested;
                    if ($differentCode($record)) {
                        $warnings[] = 'code_conflict';
                        $status = 'conflicts';
                    } else {
                        $status = 'manual';
                    }
                }
            }
            if ($target !== null && $record !== null && $record->id !== $target) {
                $status = 'conflicts';
                $warnings[] = 'different_target';
            }
            if ($record !== null && $name !== null && $name !== $record->name) {
                $warnings[] = 'name_differs';
            }
            if ($record instanceof Municipality) {
                $warnings = [...$warnings, ...$this->discrepancies($record, $properties, $position, $issues['territorial_discrepancies'])];
            }
            if (isset($issues[$status])) {
                $issues[$status][] = ['position' => $position,
                    'candidate_ids' => $codes->keys()->merge($nameMatches->flatMap(fn (Collection $matches): array => $matches->keys()->all()))
                        ->unique()->values()->all()];
            } elseif ($record !== null) {
                $positionsByTerritory[$record->id][] = $position;
            }

            $territories[] = [
                'position' => $position,
                'status' => $status === 'conflicts' ? 'conflict' : $status,
                'source_name' => $name,
                'source_code' => $code,
                'territory_id' => $record?->id,
                'name' => $record?->name,
                'code' => $record?->{$officialCode},
                'color' => $record?->color,
                'warnings' => $warnings,
                'geometry' => $feature['geometry'],
            ];
        }

        $expected = $options['mode'] === 'complete' ? $catalog : $catalog->only([$target]);
        foreach ($expected->except(array_keys($positionsByTerritory)) as $record) {
            $issues['missing'][] = ['territory_id' => $record->id, 'name' => $record->name];
        }
        foreach ($positionsByTerritory as $id => $positions) {
            if (count($positions) > 1) {
                $issues['duplicates'][] = ['territory_id' => $id, 'positions' => $positions];
            }
        }
        foreach ($positionsByCode as $code => $positions) {
            if (count($positions) > 1) {
                $issues['source_codes'][] = ['code' => (string) $code, 'positions' => $positions, 'reason' => 'duplicate_code'];
            }
        }
        $singleTarget = $options['mode'] !== 'individual' || ($expected->count() === 1 && count($territories) === 1);
        $blocking = array_diff_key($issues, ['territorial_discrepancies' => true]);
        $counts = array_count_values(array_column($territories, 'status'));

        return [
            'level' => $level->value,
            'mode' => $options['mode'],
            'territory_id' => $target,
            'attributes' => $fields,
            'name_attribute' => $nameAttribute,
            'code_attribute' => $codeAttribute,
            'summary' => $collection['summary'] + [
                'unique_territory_count' => count($positionsByTerritory),
                'automatic_count' => $counts['automatic'] ?? 0,
                'manual_count' => $counts['manual'] ?? 0,
                'expected_count' => $expected->count(),
                'individual_target_valid' => $singleTarget,
            ],
            'issues' => $issues,
            'territories' => $territories,
            'can_confirm' => $singleTarget && array_filter($blocking) === [],
        ];
    }

    /** @param array<string, mixed> $properties
     * @param  list<array<string, mixed>>  $discrepancies
     * @return list<string>
     */
    private function discrepancies(Municipality $municipality, array $properties, int $position, array &$discrepancies): array
    {
        $warnings = [];
        foreach ([['PROVINCIA', BoundaryLevel::PROVINCE, $municipality->province], ['reg', BoundaryLevel::REGION, $municipality->region]] as [$field, $level, $parent]) {
            $source = $this->attribute($properties, $this->firstField(array_keys($properties), [$field]));
            if ($source !== null && $parent !== null && $this->normalize($level, $source) !== $this->normalize($level, $parent->name)) {
                $warnings[] = $level->value.'_differs';
                $discrepancies[] = ['position' => $position, 'territory_id' => $municipality->id, 'level' => $level->value,
                    'source_name' => $source, 'catalog_id' => $parent->id, 'catalog_name' => $parent->name];
            }
        }

        return $warnings;
    }

    /** @param Collection<int, Model> $catalog
     * @return Collection<int, Model>
     */
    private function byName(Collection $catalog, BoundaryLevel $level, ?string $name): Collection
    {
        if ($name === null) {
            return $catalog->take(0);
        }

        $exact = $catalog->whereStrict('name', $name);
        if ($exact->isNotEmpty()) {
            return $exact;
        }

        $normalized = $this->normalize($level, $name);

        return $catalog->filter(fn (Model $record): bool => $this->normalize($level, $record->name) === $normalized);
    }

    private function normalize(BoundaryLevel $level, string $name): string
    {
        $normalized = trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($name))));
        if ($level === BoundaryLevel::REGION) {
            return str_starts_with($normalized, 'region ') ? substr($normalized, 7) : $normalized;
        }

        return self::ALIASES[$level->value][$normalized] ?? $normalized;
    }

    /** @param list<string> $fields
     * @param  list<string>  $preferred
     */
    private function firstField(array $fields, array $preferred): ?string
    {
        foreach ($preferred as $name) {
            foreach ($fields as $field) {
                if (strcasecmp($name, $field) === 0) {
                    return $field;
                }
            }
        }

        return null;
    }

    /** @param array<string, mixed> $properties */
    private function attribute(array $properties, ?string $field): ?string
    {
        $value = $field === null ? null : ($properties[$field] ?? null);

        return (is_string($value) || is_int($value)) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /** @param list<array<string, mixed>> $features
     * @return array<string, list<string>>
     */
    private function fields(array $features): array
    {
        $fields = [];
        foreach ($features as $feature) {
            foreach ((array) $feature['properties'] as $name => $value) {
                $type = get_debug_type($value);
                $fields[(string) $name][$type] = $type;
            }
        }
        ksort($fields);

        return array_map(array_values(...), $fields);
    }
}
