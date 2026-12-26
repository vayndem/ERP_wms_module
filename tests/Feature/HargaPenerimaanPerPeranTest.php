<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class HargaPenerimaanPerPeranTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_receipt_prices_reach_super_admin_purchasing_and_accounting_only(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 7, 13579);
        $peran = [
            User::ROLE_SUPER_ADMIN => true, User::ROLE_PURCHASING => true, User::ROLE_ACCOUNTING => true, User::ROLE_WAREHOUSE => false,
        ];
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        foreach ($peran as $jenis => $lihat) {
            $this->actingAs($this->pengguna($jenis));

            $daftar = $this->getJson(route('penerimaan-barang.index', ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => $lpb->id_lpb]]), $ajax)->assertOk();
            $rinci = $this->getJson(route('penerimaan-barang.show', $lpb->id))->assertOk();
            foreach ([$daftar, $rinci] as $jawaban) {
                $lihat
                    ? $this->assertStringContainsString('13579', $jawaban->getContent(), 'peran ' . $jenis)
                    : $this->assertDoesNotMatchRegularExpression('/13579|"harga"|95053/', $jawaban->getContent(), 'peran ' . $jenis);
            }

            $this->assertSame($lihat, $this->get(route('penerimaan-barang.index'))->assertOk()->viewData('financial'), 'peran ' . $jenis);
            $cetak = $this->get(route('penerimaan-barang.show', $lpb->id))->assertOk();
            $lihat ? $cetak->assertSee('Harga Satuan')->assertSee('13.579') : $cetak->assertDontSee('Harga Satuan')->assertDontSee('13.579');
        }

        $this->actingAs($this->pengguna(User::ROLE_PRODUCTION))->getJson(route('penerimaan-barang.show', $lpb->id))->assertForbidden();
    }
}
