<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class MigrasiNotaDiskonTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_discount_note_migration_refuses_a_taken_account_code_before_touching_the_schema(): void
    {
        DB::table('accounting_settings')->where('key', 'PPH23_DIBAYAR_DIMUKA')->delete();
        DB::table('wms_bagan_akun')->where('kode_akun', '1105')->update(['nama_akun' => 'Akun lain']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Kode akun 1105 sudah dipakai oleh Akun lain');

        (require database_path('migrations/2026_12_26_000005_create_nota_diskon_pembelian.php'))->up();
    }
}
