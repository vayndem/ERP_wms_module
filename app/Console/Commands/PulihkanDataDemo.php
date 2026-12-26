<?php

namespace App\Console\Commands;

use App\Services\AccountingReconciliationService;
use Database\Seeders\UiDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PulihkanDataDemo extends Command
{
    protected $signature = 'wms:demo-pulihkan';
    protected $description = 'Buat ulang database demo tampilan (wms_ui_demo) beserta data dummy';

    public function handle(AccountingReconciliationService $rekonsiliasi): int
    {
        if ($this->laravel->environment('production')) {
            $this->error('Data demo ditolak: aplikasi berjalan sebagai production.');

            return self::FAILURE;
        }

        config(['mail.default' => 'log', 'queue.default' => 'sync', 'cache.default' => 'array', 'session.driver' => 'array']);
        $this->buatDatabaseBilaBelumAda();
        UiDemoSeeder::pastikanDatabaseDemo();

        $this->call('migrate:fresh', ['--force' => true, '--seed' => true]);
        $this->call('db:seed', ['--class' => UiDemoSeeder::class, '--force' => true]);

        $menyimpang = $rekonsiliasi->checks()->where('invalid', '>', 0)->pluck('key');
        if ($menyimpang->isNotEmpty()) {
            $this->error('Invarian menyimpang: ' . $menyimpang->implode(', '));

            return self::FAILURE;
        }

        $this->info('Data demo siap. ' . $rekonsiliasi->checks()->count() . ' invarian valid.');

        return self::SUCCESS;
    }

    private function buatDatabaseBilaBelumAda(): void
    {
        $koneksi = config('database.default');

        config(["database.connections.{$koneksi}.url" => null, "database.connections.{$koneksi}.database" => null]);
        DB::purge($koneksi);
        DB::statement('CREATE DATABASE IF NOT EXISTS `' . UiDemoSeeder::DATABASE . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        config(["database.connections.{$koneksi}.database" => UiDemoSeeder::DATABASE]);
        DB::purge($koneksi);
    }
}
