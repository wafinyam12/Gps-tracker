<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MySqlPersistentConnectionTest extends TestCase
{
    public static function persistenceSettings(): array
    {
        return [
            'enabled' => ['true', true],
            'explicitly disabled' => ['false', false],
            'disabled by default' => [null, false],
        ];
    }

    #[DataProvider('persistenceSettings')]
    public function test_mysql_connection_reuse_follows_the_environment_setting(?string $setting, bool $reuse): void
    {
        $previousEnv = $_ENV['DB_PERSISTENT'] ?? null;
        $previousServer = $_SERVER['DB_PERSISTENT'] ?? null;
        $previousProcess = getenv('DB_PERSISTENT');
        $connectionName = 'persistence_probe';

        try {
            if ($setting === null) {
                unset($_ENV['DB_PERSISTENT'], $_SERVER['DB_PERSISTENT']);
                putenv('DB_PERSISTENT');
            } else {
                $_ENV['DB_PERSISTENT'] = $_SERVER['DB_PERSISTENT'] = $setting;
                putenv('DB_PERSISTENT='.$setting);
            }
            $database = require config_path('database.php');
            config(['database.connections.'.$connectionName => $database['connections']['mysql']]);
            $first = (int) DB::connection($connectionName)->selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;

            DB::purge($connectionName);

            $second = (int) DB::connection($connectionName)->selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;
            if ($reuse) {
                $this->assertSame($first, $second, 'The persistent PDO connection should be reused after a Laravel disconnect.');
            } else {
                $this->assertNotSame($first, $second, 'The default/disabled configuration should create a fresh connection.');
            }
        } finally {
            DB::purge($connectionName);
            if ($previousEnv === null) {
                unset($_ENV['DB_PERSISTENT']);
            } else {
                $_ENV['DB_PERSISTENT'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['DB_PERSISTENT']);
            } else {
                $_SERVER['DB_PERSISTENT'] = $previousServer;
            }
            putenv($previousProcess === false ? 'DB_PERSISTENT' : 'DB_PERSISTENT='.$previousProcess);
        }
    }
}
