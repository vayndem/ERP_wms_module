<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class RincianPenerimaanPerPeranTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_the_receipt_list_sends_item_lines_as_a_list_to_every_role_and_hides_prices_from_the_warehouse(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 7, 1000);

        foreach ([User::ROLE_SUPER_ADMIN, User::ROLE_WAREHOUSE, User::ROLE_PURCHASING, User::ROLE_ACCOUNTING] as $peran) {
            $data = $this->actingAs($this->pengguna($peran))->getJson(route('penerimaan-barang.index', [
                'draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => $lpb->id_lpb],
            ]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
            $baris = collect($data)->firstWhere('id', $lpb->id);

            $this->assertIsArray($baris['details'], 'peran ' . $peran);
            $this->assertEquals(7, $baris['details'][0]['jumlah_barang_diterima']);
            $this->assertNotEmpty($baris['details'][0]['bahan']['nama']);

            if ($peran === User::ROLE_WAREHOUSE) {
                $this->assertArrayNotHasKey('harga', $baris['details'][0]);
            }
        }
    }
}
