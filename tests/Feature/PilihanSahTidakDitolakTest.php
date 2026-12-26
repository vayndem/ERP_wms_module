<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class PilihanSahTidakDitolakTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    private const HALAMAN = [
        'pembelian.index', 'penerimaan-jasa.index', 'pesanan-jasa.index', 'aset.index', 'jurnal.index',
        'bahan.index', 'faktur-pembelian.index', 'penerimaan-barang.index', 'pemakaian-barang.index',
        'faktur-penjualan.index', 'pesanan-penjualan.index', 'surat-jalan.index', 'data-pesanan.index',
        'bukti-potong.index', 'piutang-aging.index', 'request.index', 'user.index',
    ];

    public function test_every_choice_the_screens_offer_is_accepted(): void
    {
        $this->actingAs($this->superAdmin());
        $diuji = [];

        foreach (self::HALAMAN as $rute) {
            $alamat = route($rute);
            $dokumen = new DOMDocument();
            @$dokumen->loadHTML($this->get($alamat)->assertOk()->getContent());

            foreach ((new DOMXPath($dokumen))->query('//select') as $pilihan) {
                $nama = str_starts_with($model = $pilihan->getAttribute('x-model'), 'extraParams.')
                    ? substr($model, strlen('extraParams.'))
                    : ($this->dalamFormGet($pilihan) ? $pilihan->getAttribute('name') : '');

                if ($nama === '') {
                    continue;
                }

                foreach ($pilihan->getElementsByTagName('option') as $opsi) {
                    $kueri = [$nama => $opsi->getAttribute('value')];
                    $balasan = str_starts_with($model, 'extraParams.')
                        ? $this->withHeader('X-Requested-With', 'XMLHttpRequest')->getJson($alamat . '?' . http_build_query($kueri + ['draw' => 1, 'start' => 0, 'length' => 10]))
                        : $this->flushHeaders()->get($alamat . '?' . http_build_query($kueri));
                    $this->assertSame(200, $balasan->getStatusCode(), "{$rute} {$nama}={$kueri[$nama]}");
                    $diuji[$nama][] = $kueri[$nama];
                }
                $this->flushHeaders();
            }
        }

        $this->assertContains('0', $diuji['bulan']);
        $this->assertContains('01', $diuji['bulan']);
        $this->assertContains('all', $diuji['per_page']);
    }

    public function test_exports_and_half_typed_filters_are_accepted(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (['aset.index', 'penerimaan-jasa.index', 'pesanan-jasa.index'] as $rute) {
            $this->get(route($rute, ['per_page' => 'all']))->assertOk();
        }
        foreach (['asetperusahaan-report', 'penerimaan-jasa-report', 'pesanan-jasa-report'] as $laporan) {
            foreach (['pdf', 'excel'] as $jenis) {
                $this->get("/{$laporan}/{$jenis}?per_page=all")->assertOk();
            }
        }
        foreach (['bulan=0', 'bulan=09', 'bulan=12', 'tahun=2', 'tahun=20'] as $kueri) {
            $this->withHeader('X-Requested-With', 'XMLHttpRequest')->getJson(route('pembelian.index') . "?draw=1&start=0&length=10&{$kueri}")->assertOk();
            $this->flushHeaders()->get("/pembelian-report/excel?{$kueri}")->assertOk();
        }
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')->getJson(route('jurnal.index', ['draw' => 1, 'start' => 0, 'length' => 10, 'date_from' => '0002-12-01']))->assertOk();
        $this->flushHeaders();
        $this->get(route('financial-statements.pajak-penghasilan', ['tahun_pajak' => 2025, 'peredaran_bruto' => '']))->assertOk();
    }

    public function test_impossible_values_are_still_refused(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (['bulan=13', 'bulan=-1', 'bulan=abc', 'per_page=semua', 'tahun=abc', 'per_page[]=all', 'date_from=2026-02-30'] as $kueri) {
            $this->getJson(route('pembelian.index') . "?{$kueri}")->assertStatus(422);
        }
    }

    private function dalamFormGet(DOMElement $elemen): bool
    {
        for ($induk = $elemen->parentNode; $induk instanceof DOMElement; $induk = $induk->parentNode) {
            if ($induk->tagName === 'form') {
                return strtoupper($induk->getAttribute('method') ?: 'GET') === 'GET';
            }
        }

        return false;
    }
}
