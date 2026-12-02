<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['regions', 'provinces', 'municipalities'] as $catalog) {
            Schema::table($catalog, fn (Blueprint $table) => $table->string('color', 7)->nullable());
            DB::statement("ALTER TABLE {$catalog} ADD CONSTRAINT {$catalog}_color_check CHECK (color ~ '^#[0-9A-Fa-f]{6}$')");
        }

        Schema::table('map_layers', fn (Blueprint $table) => $table->string('boundary_level', 12)->nullable());
        DB::statement('ALTER TABLE map_layers DROP CONSTRAINT map_layers_kind_check');
        DB::statement("ALTER TABLE map_layers ADD CONSTRAINT map_layers_kind_check CHECK (
            (boundary_level IS NULL AND (kind = 'overlay' OR (kind = 'boundary' AND region_id IS NOT NULL)))
            OR (boundary_level IS NOT NULL AND boundary_level IN ('region','province','municipality') AND kind = 'boundary' AND region_id IS NULL)
        )");
        DB::statement('CREATE UNIQUE INDEX map_layers_boundary_level_unique ON map_layers (boundary_level) WHERE boundary_level IS NOT NULL');

        Schema::table('map_features', function (Blueprint $table): void {
            foreach (['region', 'province', 'municipality'] as $level) {
                $key = $level.'_id';
                $table->foreignId($key)->nullable()->constrained()->restrictOnDelete();
                $table->index($key);
                $table->unique(['map_layer_version_id', $key], 'map_features_version_'.$level.'_unique');
            }
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION enforce_map_feature_boundary() RETURNS trigger AS $$
            DECLARE level text;
            BEGIN
                SELECT layer.boundary_level INTO level
                FROM map_layer_versions AS version
                JOIN map_layers AS layer ON layer.id = version.map_layer_id
                WHERE version.id = NEW.map_layer_version_id;

                IF level IS NULL AND num_nonnulls(NEW.region_id, NEW.province_id, NEW.municipality_id) = 0 THEN
                    RETURN NEW;
                END IF;

                IF num_nonnulls(NEW.region_id, NEW.province_id, NEW.municipality_id) = 1
                    AND ST_GeometryType(NEW.geom) IN ('ST_Polygon','ST_MultiPolygon')
                    AND ((level = 'region' AND NEW.region_id IS NOT NULL)
                      OR (level = 'province' AND NEW.province_id IS NOT NULL)
                      OR (level = 'municipality' AND NEW.municipality_id IS NOT NULL)) THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'map feature must identify the territory at its layer level' USING ERRCODE = '23514';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER map_features_boundary_guard
            BEFORE INSERT OR UPDATE OF map_layer_version_id, region_id, province_id, municipality_id, geom ON map_features
            FOR EACH ROW EXECUTE FUNCTION enforce_map_feature_boundary();

            CREATE OR REPLACE FUNCTION prevent_map_boundary_parent_change() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'a cartographic version cannot change its territorial level or parent layer' USING ERRCODE = '23514';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER map_layers_boundary_level_guard BEFORE UPDATE OF boundary_level ON map_layers
            FOR EACH ROW WHEN (OLD.boundary_level IS DISTINCT FROM NEW.boundary_level)
            EXECUTE FUNCTION prevent_map_boundary_parent_change();

            CREATE TRIGGER map_versions_parent_guard BEFORE UPDATE OF map_layer_id ON map_layer_versions
            FOR EACH ROW WHEN (OLD.map_layer_id IS DISTINCT FROM NEW.map_layer_id)
            EXECUTE FUNCTION prevent_map_boundary_parent_change();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('map_layers')->whereNotNull('boundary_level')->exists()) {
            throw new RuntimeException('Archive the territorial map versions before rolling back this migration.');
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER map_versions_parent_guard ON map_layer_versions;
            DROP TRIGGER map_layers_boundary_level_guard ON map_layers;
            DROP TRIGGER map_features_boundary_guard ON map_features;
            DROP FUNCTION prevent_map_boundary_parent_change();
            DROP FUNCTION enforce_map_feature_boundary();
            DROP INDEX map_layers_boundary_level_unique;
            ALTER TABLE map_layers DROP CONSTRAINT map_layers_kind_check;
            SQL);
        Schema::table('map_features', function (Blueprint $table): void {
            foreach (['region', 'province', 'municipality'] as $level) {
                $table->dropUnique('map_features_version_'.$level.'_unique');
                $table->dropConstrainedForeignId($level.'_id');
            }
        });
        Schema::table('map_layers', fn (Blueprint $table) => $table->dropColumn('boundary_level'));
        DB::statement("ALTER TABLE map_layers ADD CONSTRAINT map_layers_kind_check CHECK (kind IN ('boundary','overlay') AND (kind <> 'boundary' OR region_id IS NOT NULL))");

        foreach (['regions', 'provinces', 'municipalities'] as $catalog) {
            DB::statement("ALTER TABLE {$catalog} DROP CONSTRAINT {$catalog}_color_check");
            Schema::table($catalog, fn (Blueprint $table) => $table->dropColumn('color'));
        }
    }
};
