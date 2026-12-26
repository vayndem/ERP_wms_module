<?php

namespace App\Console\Commands;

use Database\Seeders\UiDemoSeeder;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class JalankanServerDemo extends Command
{
    private const PORT = 8894;

    protected $signature = 'wms:demo-server';
    protected $description = 'Jalankan server tampilan di port 8894 memakai database demo (wms_ui_demo)';

    public function handle(): int
    {
        if ($this->laravel->environment('production') || $this->laravel->configurationIsCached()) {
            $this->error('Server demo ditolak: aplikasi production atau konfigurasi sedang di-cache.');

            return self::FAILURE;
        }

        $alamat = '127.0.0.1:' . self::PORT;
        $proses = new Process(
            [PHP_BINARY, '-S', $alamat, base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
            public_path(),
            self::lingkungan(),
        );
        $proses->setTimeout(null);

        $this->info("Server demo: http://{$alamat} (database " . UiDemoSeeder::DATABASE . '). Hentikan dengan Ctrl+C.');

        return $proses->run(fn (string $jenis, string $keluaran) => $this->output->write($keluaran));
    }

    public static function lingkungan(): array
    {
        return [
            'DB_DATABASE' => UiDemoSeeder::DATABASE,
            'DB_URL' => '',
            'DATABASE_URL' => '',
            'APP_URL' => 'http://127.0.0.1:' . self::PORT,
            'SESSION_DRIVER' => 'file',
            'SESSION_COOKIE' => 'wms_demo_session',
            'CACHE_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'MAIL_MAILER' => 'log',
            'QUEUE_CONNECTION' => 'sync',
        ];
    }
}
