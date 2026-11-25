<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    private static ?string $testSchema = null;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();

        if (! $this->app->environment('testing') || $connection->getDriverName() !== 'pgsql'
            || $connection->getDatabaseName() !== 'sedalp_testing') {
            throw new RuntimeException('Las pruebas con transacciones requieren PostgreSQL sedalp_testing.');
        }

        if (self::$testSchema === null) {
            $schema = 'simred_test_'.Str::lower(Str::random(16));
            $connection->statement('CREATE SCHEMA "'.$schema.'"');

            $pdo = $connection->getPdo();
            register_shutdown_function(static function () use ($pdo, $schema): void {
                $pdo->exec('DROP SCHEMA "'.$schema.'" CASCADE');
            });

            self::$testSchema = $schema;
        }

        $name = $connection->getName();
        config(["database.connections.{$name}.search_path" => [self::$testSchema, 'public']]);
        DB::purge($name);
    }

    protected function migrateDatabases(): void
    {
        $this->artisan('migrate', ['--no-interaction' => true])->assertExitCode(0);
    }
}
