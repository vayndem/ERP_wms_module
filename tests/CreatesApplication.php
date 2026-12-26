<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use RuntimeException;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $this->pastikanDatabaseUji($app);

        return $app;
    }

    /**
     * PENGAMAN-DB-UJI: tes menghapus dan mengisi ulang database, jadi hanya boleh
     * berjalan di database yang namanya berakhiran uji/test/testing. Dipanggil
     * sebelum trait seperti RefreshDatabase menyentuh database.
     */
    private function pastikanDatabaseUji(Application $app): void
    {
        if ($app->configurationIsCached()) {
            throw new RuntimeException('Tes ditolak: config sedang di-cache, pengaturan database uji diabaikan.');
        }

        $connection = $app['db']->connection();
        $nama = $connection->getDriverName() === 'mysql'
            ? (string) $connection->selectOne('SELECT DATABASE() AS nama')->nama
            : (string) $connection->getDatabaseName();

        if (! self::namaDatabaseUji($nama)) {
            throw new RuntimeException("Tes ditolak: database '{$nama}' bukan database uji.");
        }
    }

    public static function namaDatabaseUji(string $nama): bool
    {
        if ($nama === 'wms_perf_uji') {
            return false;
        }

        return $nama === ':memory:' || preg_match('/(^|_)(uji|test|testing)\d*$/', $nama) === 1;
    }
}
