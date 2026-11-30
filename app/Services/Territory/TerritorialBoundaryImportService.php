<?php

namespace App\Services\Territory;

use App\Enums\Territory\BoundaryLevel;
use App\Models\Territory\MapLayer;
use App\Models\Territory\MapLayerVersion;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

class TerritorialBoundaryImportService
{
    public function __construct(
        private readonly MapFileService $files,
        private readonly TerritorialBoundaryMatcher $matcher,
    ) {}

    /** @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function preview(UploadedFile $file, array $options, User $user): array
    {
        $level = BoundaryLevel::from($options['level']);
        $layer = $this->layer($level);
        $this->authorize($user, $level, $layer !== null);
        $versionId = $layer?->currentVersion()->first()?->id;

        $collection = $this->files->readTerritorial($file);
        $report = $this->matcher->analyze($level, $options, $collection, $this->matcher->catalog($level));

        return $report + [
            'source_filename' => $this->filename($file),
            'expected_version_id' => $versionId,
            'token' => $report['can_confirm'] ? Crypt::encryptString(json_encode([
                'purpose' => 'territorial-boundary-import',
                'user_id' => $user->id,
                'expires_at' => now()->addMinutes(20)->timestamp,
                'sha256' => $this->checksum($file),
                'source_filename' => $this->filename($file),
                'options' => $options,
                'version_id' => $versionId,
                'report_sha256' => $this->reportChecksum($report),
            ], JSON_THROW_ON_ERROR)) : null,
        ];
    }

    public function confirm(UploadedFile $file, string $token, User $user): MapLayer
    {
        $state = $this->reviewedState($token, $user);
        $options = $state['options'];
        $level = BoundaryLevel::from($options['level']);
        $layer = $this->layer($level);
        $this->authorize($user, $level, $layer !== null);
        $checksum = $this->checksum($file);
        if (! hash_equals($state['sha256'], $checksum) || $state['source_filename'] !== $this->filename($file)) {
            throw ValidationException::withMessages(['file' => 'El archivo es diferente al de la vista previa.']);
        }
        $this->requireCurrentVersion($layer, $state['version_id']);
        $collection = $this->files->readTerritorial($file);
        $path = $file->storeAs('maps/originals', Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), 'local');
        abort_unless(is_string($path), 503, 'No se pudo guardar el archivo original.');

        try {
            return DB::transaction(function () use ($level, $options, $state, $collection, $file, $path, $checksum, $user): MapLayer {
                DB::selectOne('SELECT pg_advisory_xact_lock(1702613, ?::int)', [array_search($level, BoundaryLevel::cases(), true)]);
                $layer = $this->layer($level, lock: true);
                $this->authorize($user, $level, $layer !== null);
                $previous = $this->requireCurrentVersion($layer, $state['version_id']);
                $report = $this->matcher->analyze($level, $options, $collection, $this->matcher->catalog($level, lock: true));
                abort_unless($report['can_confirm'] && hash_equals($state['report_sha256'], $this->reportChecksum($report)),
                    409, 'Cambió el catálogo o el resultado de validación. Genere una vista previa nueva.');

                if ($layer === null) {
                    $layer = new MapLayer([
                        'name' => match ($level) {
                            BoundaryLevel::REGION => 'Delimitaciones regionales',
                            BoundaryLevel::PROVINCE => 'Delimitaciones provinciales',
                            BoundaryLevel::MUNICIPALITY => 'Delimitaciones municipales',
                        },
                        'kind' => 'boundary',
                        'category' => 'boundaries',
                        'boundary_level' => $level,
                    ]);
                    $layer->created_by = $user->id;
                    $layer->save();
                }

                $version = $layer->versions()->create([
                    'number' => ($previous?->number ?? 0) + 1,
                    'uploaded_by' => $user->id,
                    'source_filename' => $this->filename($file),
                    'source_path' => $path,
                    'sha256' => $checksum,
                    'summary' => $report['summary'] + [
                        'mode' => $options['mode'],
                        'territory_id' => $report['territory_id'],
                        'name_attribute' => $report['name_attribute'],
                        'code_attribute' => $report['code_attribute'],
                        'territorial_discrepancies' => $report['issues']['territorial_discrepancies'],
                    ],
                ]);
                $this->storeFeatures($version, $previous, $level, $report, $collection['features']);

                return $layer->load(['region', 'currentVersion', 'publishedVersion']);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    private function authorize(User $user, BoundaryLevel $level, bool $updatesLayer): void
    {
        abort_unless($user->can($updatesLayer ? 'maps.update' : 'maps.create') && $user->can($level->permission()), 403);
    }

    /** @return array<string, mixed> */
    private function reviewedState(string $token, User $user): array
    {
        try {
            $state = json_decode(Crypt::decryptString($token), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            $state = null;
        }
        if (($state['purpose'] ?? null) !== 'territorial-boundary-import' || ($state['user_id'] ?? null) !== $user->id
            || ($state['expires_at'] ?? 0) <= now()->timestamp) {
            throw ValidationException::withMessages(['token' => 'La vista previa no es válida o venció. Revise nuevamente el archivo.']);
        }

        return $state;
    }

    private function layer(BoundaryLevel $level, bool $lock = false): ?MapLayer
    {
        $query = MapLayer::query()->where('boundary_level', $level->value);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function requireCurrentVersion(?MapLayer $layer, ?int $expected): ?MapLayerVersion
    {
        $version = $layer?->currentVersion()->first();
        abort_unless($version?->id === $expected, 409, 'La capa cambió. Genere una vista previa nueva.');

        return $version;
    }

    private function checksum(UploadedFile $file): string
    {
        $checksum = hash_file('sha256', $file->getPathname());
        abort_unless(is_string($checksum), 422, 'No se pudo leer el archivo.');

        return $checksum;
    }

    /** @param array<string, mixed> $report */
    private function reportChecksum(array $report): string
    {
        return hash('sha256', json_encode($report, JSON_THROW_ON_ERROR));
    }

    private function filename(UploadedFile $file): string
    {
        return Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 255, '');
    }

    /** @param array<string, mixed> $report
     * @param  list<array<string, mixed>>  $features
     */
    private function storeFeatures(MapLayerVersion $version, ?MapLayerVersion $previous, BoundaryLevel $level, array $report, array $features): void
    {
        $key = $level->foreignKey();

        foreach (array_chunk($report['territories'], 8) as $territories) {
            $rows = array_map(fn (array $territory): array => [
                'position' => $territory['position'],
                'id' => $territory['territory_id'],
                'properties' => (object) $features[$territory['position'] - 1]['properties'],
                'geometry' => $territory['geometry'],
            ], $territories);
            DB::insert("INSERT INTO map_features (map_layer_version_id, position, {$key}, properties, geom)
                SELECT ?, (item->>'position')::integer, (item->>'id')::bigint, item->'properties',
                    ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON((item->'geometry')::text), 4326))
                FROM jsonb_array_elements(?::jsonb) AS features(item)", [$version->id, json_encode($rows, JSON_THROW_ON_ERROR)]);
        }

        if ($previous !== null && $report['mode'] === 'individual') {
            DB::insert("INSERT INTO map_features (map_layer_version_id, position, {$key}, properties, geom)
                SELECT ?, row_number() OVER (ORDER BY position) + 1, {$key}, properties, geom
                FROM map_features WHERE map_layer_version_id = ? AND {$key} <> ?",
                [$version->id, $previous->id, $report['territory_id']]);
        }

        $metrics = $version->features()->reorder()
            ->selectRaw('count(*) AS feature_count, sum(ST_NPoints(geom)) AS position_count')->first();
        $version->update(['summary' => array_replace($version->summary, [
            'feature_count' => (int) $metrics->feature_count,
            'position_count' => (int) $metrics->position_count,
            'geometry_types' => ['MultiPolygon' => (int) $metrics->feature_count],
        ])]);
    }
}
