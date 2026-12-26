<?php

namespace Tests\Feature;

use App\Console\Commands\JalankanServerDemo;
use Database\Seeders\UiDemoSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\CreatesApplication;
use Tests\TestCase;

class DataDemoTampilanTest extends TestCase
{
    public function test_the_demo_seeder_refuses_any_other_database(): void
    {
        $awal = DB::table('users')->count();

        try {
            $this->app->make(UiDemoSeeder::class)->run();
            $this->fail('Seeder demo berjalan di database yang bukan database demo.');
        } catch (RuntimeException $galat) {
            $this->assertStringContainsString('Data demo ditolak', $galat->getMessage());
        }

        $this->assertSame($awal, DB::table('users')->count());
    }

    public function test_the_demo_commands_refuse_production(): void
    {
        $this->app['env'] = 'production';
        $database = DB::connection()->getDatabaseName();

        $this->artisan('wms:demo-pulihkan')->assertFailed();
        $this->artisan('wms:demo-server')->assertFailed();

        $this->assertSame($database, DB::connection()->getDatabaseName());
        $this->app['env'] = 'testing';
    }

    public function test_the_demo_database_is_never_a_test_database_and_the_server_only_points_to_it(): void
    {
        $this->assertFalse(CreatesApplication::namaDatabaseUji(UiDemoSeeder::DATABASE));
        $this->assertSame(UiDemoSeeder::DATABASE, JalankanServerDemo::lingkungan()['DB_DATABASE']);
        $this->assertSame(['', ''], [JalankanServerDemo::lingkungan()['DB_URL'], JalankanServerDemo::lingkungan()['DATABASE_URL']]);
    }
}
