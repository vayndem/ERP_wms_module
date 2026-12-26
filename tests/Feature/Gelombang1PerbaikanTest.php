<?php

namespace Tests\Feature;

use App\Exceptions\AturanBisnis;
use App\Exports\GenericTableExport;
use App\Models\Bahan;
use App\Models\BaganAkun;
use App\Models\PembayaranFaktur;
use App\Models\PesananPembelian;
use App\Models\StokGudang;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\DataGelombang1;
use Tests\TestCase;

class Gelombang1PerbaikanTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang1;

    public function test_mengubah_po_tidak_menghapus_catatan_barang_diterima(): void
    {
        $po = $this->poBaru([], 10, 4);
        $detail = $po->details()->firstOrFail();
        StokGudang::updateOrCreate(['gudang_id' => $po->gudang_id, 'bahan_id' => $detail->bahan_id], ['stok_dipesan' => 6]);

        $this->actingAs($this->superAdmin())->putJson(route('pembelian.update', $po->no_po), $this->isiPo($po, ['notes' => 'ubah catatan']))->assertOk();

        $this->assertEquals(4, $po->details()->sum('diterima'));
        $this->assertSame([$detail->id], $po->details()->pluck('id')->all());
        $this->assertEquals(6, StokGudang::where('gudang_id', $po->gudang_id)->where('bahan_id', $detail->bahan_id)->value('stok_dipesan'));
    }

    public function test_po_yang_sudah_diterima_tidak_bisa_dikurangi_di_bawah_penerimaan_atau_diganti_barangnya(): void
    {
        $po = $this->poBaru([], 10, 4);
        $detail = $po->details()->firstOrFail();
        $this->actingAs($this->superAdmin());
        $url = route('pembelian.update', $po->no_po);

        $this->putJson($url, $this->isiPo($po, [], ['jumlah' => 3]))->assertStatus(422);
        $this->putJson($url, $this->isiPo($po, [], ['harga' => 1]))->assertStatus(422);
        $this->putJson($url, $this->isiPo($po, [], ['bahan_id' => $this->bahanBaru()->id]))->assertStatus(422);

        $this->assertEquals(10, $po->details()->sum('jumlah'));
        $this->assertSame($detail->bahan_id, $po->details()->first()->bahan_id);
    }

    public function test_server_memberi_nomor_pembayaran_yang_berbeda_tanpa_dikirim_layar(): void
    {
        $faktur = $this->fakturPembelianBaru();
        $this->actingAs($this->pengguna(User::ROLE_FINANCE));

        $pertama = $this->postJson(route('pembayaran-faktur.store'), $this->isiBayar($faktur->id, 1000));
        $pertama->assertCreated();
        $kedua = $this->postJson(route('pembayaran-faktur.store'), $this->isiBayar($faktur->id, 1000))->assertCreated();

        $nomor = PembayaranFaktur::where('invoice_lpb_id', $faktur->id)->pluck('payment_number');
        $this->assertCount(2, $nomor->unique());
        $this->assertSame($kedua->json('data.payment_number'), $nomor->last());
    }

    public function test_nomor_pembayaran_yang_sudah_terpakai_dilewati(): void
    {
        $faktur = $this->fakturPembelianBaru();
        $this->actingAs($this->pengguna(User::ROLE_FINANCE));
        $this->postJson(route('pembayaran-faktur.store'), $this->isiBayar($faktur->id, 1000))->assertCreated();
        $pertama = PembayaranFaktur::where('invoice_lpb_id', $faktur->id)->firstOrFail();
        $urut = (int) substr($pertama->payment_number, -3);
        $pertama->forceFill(['payment_number' => substr($pertama->payment_number, 0, -3) . str_pad((string) ($urut + 1), 3, '0', STR_PAD_LEFT)])->saveQuietly();

        $this->postJson(route('pembayaran-faktur.store'), $this->isiBayar($faktur->id, 1000))->assertCreated();

        $this->assertCount(2, PembayaranFaktur::where('invoice_lpb_id', $faktur->id)->pluck('payment_number')->unique());
    }

    public function test_angka_uang_dengan_tiga_desimal_ditolak(): void
    {
        $faktur = $this->fakturPembelianBaru();
        $this->actingAs($this->pengguna(User::ROLE_FINANCE));

        foreach (['1.500', '1.500.000', '1,500'] as $nilai) {
            $this->postJson(route('pembayaran-faktur.store'), $this->isiBayar($faktur->id, $nilai))->assertStatus(422)->assertJsonValidationErrors('jumlah_pembayaran');
        }
        $this->assertSame(0, PembayaranFaktur::where('invoice_lpb_id', $faktur->id)->count());
    }

    public function test_daftar_master_bahan_tampil(): void
    {
        $this->actingAs($this->superAdmin())
            ->getJson(route('bahan.index', ['draw' => 1, 'start' => 0, 'length' => 10]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonStructure(['data' => [['nama', 'stok_onhand', 'stok_onpurchase']]]);
    }

    public function test_daftar_audit_login_tampil(): void
    {
        $admin = $this->superAdmin();
        app(\App\Services\UserAccountService::class)->catatLogin($admin, '127.0.0.1');

        $data = $this->actingAs($admin)
            ->getJson(route('user.login-audit', ['draw' => 1, 'start' => 0, 'length' => 100]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');

        $this->assertContains(e($admin->name), array_column($data, 'pengguna'));
    }

    public function test_semua_rincian_rekonsiliasi_bisa_dibuka(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (['stock', 'journal', 'invoice', 'grni', 'ap', 'ar', 'transit', 'wip'] as $cek) {
            $this->get(route('reconciliation.show', $cek))->assertOk();
        }
    }

    public function test_galat_database_tidak_tampil_ke_pengguna(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->post('/_uji/galat', fn() => \DB::select('select * from tabel_rahasia_uji'));
        Route::middleware('web')->post('/_uji/galat-ditangkap', function () {
            try {
                \DB::select('select * from tabel_rahasia_uji');
            } catch (QueryException $e) {
                throw $e;
            } catch (AturanBisnis $e) {
                return response($e->getMessage(), 422);
            }
        });

        foreach (['/_uji/galat', '/_uji/galat-ditangkap'] as $url) {
            $jawaban = $this->postJson($url)->assertStatus(500);
            $this->assertStringNotContainsString('tabel_rahasia_uji', $jawaban->getContent());
            $this->assertNotEmpty($jawaban->json('message'));
            $this->from('/')->post($url)->assertRedirect('/')->assertSessionHasErrors('database');
        }
    }

    public function test_pesanan_penjualan_tidak_menampilkan_galat_database(): void
    {
        $pesanan = \App\Models\PesananPenjualan::firstOrFail();
        $pesanan->forceFill(['status' => 'OPEN'])->save();
        $this->mock(\App\Services\PenjualanService::class)
            ->shouldReceive('buatSuratJalan')->once()->andThrow(new QueryException('mysql', 'select * from tabel_rahasia_uji', [], new \Exception('SQLSTATE rahasia')));

        $this->actingAs($this->superAdmin())->from('/')->post(route('pesanan-penjualan.kirim', $pesanan->id), [
            'tanggal' => today()->toDateString(),
            'details' => [['pesanan_penjualan_detail_id' => $pesanan->details()->firstOrFail()->id, 'jumlah' => 1]],
        ])->assertRedirect('/')->assertSessionHasErrors('database');

        $this->assertStringNotContainsString('rahasia', implode(' ', session('errors')->all()));
    }

    public function test_tanggal_dikirim_tanpa_jam_dan_tidak_mundur(): void
    {
        $admin = $this->superAdmin();
        $tarif = TaxRate::firstOrFail();
        $isi = ['tax_type' => $tarif->tax_type, 'rate' => $tarif->rate, 'effective_from' => '2025-01-01', 'effective_until' => '2025-12-31', 'is_active' => 0];

        $this->actingAs($admin)->put(route('tax-rate.update', $tarif->id), $isi)->assertSessionHasNoErrors();

        $json = $tarif->fresh()->toArray();
        $this->assertSame('2025-01-01', $json['effective_from']);
        $this->assertSame('2025-12-31', $json['effective_until']);
        $po = $this->poBaru(['tanggal' => '2026-03-01']);
        $baris = collect($this->getJson(route('pembelian.index', ['draw' => 1, 'start' => 0, 'length' => 100]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))->firstWhere('no_po', $po->no_po);
        $this->assertSame('2026-03-01', $baris['tanggal']);
    }

    public function test_teks_berawalan_sama_dengan_di_excel_tetap_teks(): void
    {
        $isi = Excel::raw(new GenericTableExport([['key' => 'nama', 'label' => 'Nama']], collect([['nama' => '=1+1']])), \Maatwebsite\Excel\Excel::XLSX);
        $berkas = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($berkas, $isi);
        $lembar = IOFactory::load($berkas)->getActiveSheet();
        unlink($berkas);

        $rumus = [];
        foreach ($lembar->getRowIterator() as $baris) {
            foreach ($baris->getCellIterator() as $sel) {
                if ($sel->getValue() === '=1+1') {
                    $rumus[] = $sel->getDataType();
                }
            }
        }
        $this->assertSame(['s'], $rumus);
    }

    private function isiPo(PesananPembelian $po, array $kepala = [], array $baris = []): array
    {
        $detail = $po->details()->firstOrFail();

        return $kepala + [
            'tanggal' => today()->toDateString(), 'supplier_id' => $po->supplier_id, 'gudang_id' => $po->gudang_id, 'is_ppn' => false,
            'details' => [$baris + ['bahan_id' => $detail->bahan_id, 'jumlah' => 10, 'harga' => 5000]],
        ];
    }

    private function isiBayar(int $faktur, $jumlah): array
    {
        return [
            'invoice_lpb_id' => $faktur, 'tanggal_pembayaran' => today()->toDateString(), 'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => BaganAkun::where('is_active', 1)->where('is_postable', 1)->where('is_cash_bank', 1)->value('id'),
            'jumlah_pembayaran' => $jumlah,
        ];
    }
}
