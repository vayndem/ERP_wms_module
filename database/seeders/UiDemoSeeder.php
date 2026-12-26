<?php

namespace Database\Seeders;

use App\Models\Aset;
use App\Models\BaganAkun;
use App\Models\Bahan;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\Gudang;
use App\Models\KategoriAset;
use App\Models\NotaDiskonPembelian;
use App\Models\Pelanggan;
use App\Models\PemeriksaanConsider;
use App\Models\PenerimaanBarang;
use App\Models\PermintaanPersetujuan;
use App\Models\PesananPembelian;
use App\Models\PesananPenjualan;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Models\Supplier;
use App\Models\SuratJalan;
use App\Models\TransferGudang;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UiDemoSeeder extends Seeder
{
    public const DATABASE = 'wms_ui_demo';

    private const TEKS_PANJANG = 'Keterangan sangat panjang untuk memeriksa pembungkusan teks: barang diterima dengan kemasan penyok, sebagian lembaran lembap, warna tidak seragam dengan contoh yang disetujui, sehingga dikembalikan kepada pemasok setelah diperiksa bersama petugas gudang dan bagian pembelian.';

    private User $admin;

    private User $akuntan;

    private User $manajer;

    public static function pastikanDatabaseDemo(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Data demo ditolak: aplikasi berjalan sebagai production.');
        }

        $nama = (string) DB::selectOne('SELECT DATABASE() AS nama')->nama;

        if ($nama !== self::DATABASE) {
            throw new RuntimeException("Data demo ditolak: database aktif '{$nama}', hanya '" . self::DATABASE . "' yang boleh.");
        }
    }

    public function run(): void
    {
        self::pastikanDatabaseDemo();
        $this->lewatiCsrf();

        $this->admin = User::where('type', User::ROLE_SUPER_ADMIN)->firstOrFail();
        $this->akuntan = User::where('type', User::ROLE_ACCOUNTING)->firstOrFail();
        $this->manajer = User::where('type', User::ROLE_ACCOUNTING_MANAGER)->firstOrFail();

        [$supplier, $bahans, $gudang] = $this->master();
        $pembelian = $this->pembelian($supplier, $bahans, $gudang);
        $this->returDanPembalikan($pembelian);
        $this->notaDiskon($pembelian);
        $this->ppnImpor($supplier, $bahans, $gudang);
        $this->penjualan($bahans, $gudang);
        $this->revisiPesanan($supplier, $bahans, $gudang);
        $this->pemeriksaanConsider($bahans, $gudang);
        $this->pelepasanAset();

        $this->command?->call('wms:pengingat-harian');
    }

    private function master(): array
    {
        $panjang = 'PT. Pemasok Dengan Nama Sangat Panjang Sekali Untuk Menguji Pembungkusan Kolom Tabel dan Judul Dokumen Cetak Nusantara Sejahtera Abadi';

        $this->kirim('POST', route('supplier.store'), ['nama' => $panjang, 'alamat' => 'Kawasan Industri Terpadu Blok C-17 Kavling 221-225, Jalan Raya Lintas Timur Kilometer 34, Kelurahan Sukamaju, Kecamatan Cikarang Selatan, Kabupaten Bekasi, Jawa Barat 17530', 'telp' => '021-89001234', 'up' => 'Bagian Penjualan', 'pembayaran' => 'KREDIT 45 HARI']);
        $this->kirim('POST', route('supplier.store'), ['nama' => 'PT. Pemasok Belum Ada Transaksi', 'alamat' => '-', 'telp' => '-', 'pembayaran' => 'CASH']);
        $this->kirim('POST', route('gudangs.store'), ['kode' => 'GDG-KOSONG', 'nama' => 'Gudang Kosong Belum Ada Stok', 'jenis' => Gudang::NORMAL, 'aktif' => 1, 'boleh_penerimaan' => 1, 'boleh_npk' => 1, 'boleh_transfer' => 1, 'boleh_opname' => 1]);

        $contoh = Bahan::where('nama', 'Kertas Karton Dupleks 350gr')->firstOrFail();
        $bahans = [];
        foreach ([
            'Kertas Ivory Lapis Dua Sisi 310 gsm Ukuran 79 x 109 cm Serat Panjang untuk Kemasan Makanan Premium',
            'Lem Panas Jilid Buku',
            'Plastik Laminasi Doff 30 Mikron',
            'Bahan Belum Pernah Dipakai',
        ] as $nama) {
            $bahan = $contoh->replicate(['deleted_at', 'kode', 'kode_barang', 'barcode']);
            $bahan->fill(['nama' => $nama, 'stok_onhand' => 0, 'stok_onpurchase' => 0])->save();
            $bahans[] = $bahan;
        }

        return [Supplier::where('nama', $panjang)->firstOrFail(), $bahans, Gudang::where('kode', 'GDG-UTAMA')->firstOrFail()];
    }

    private function pesan(Supplier $supplier, array $baris, Gudang $gudang, int $hariLalu, array $lain = []): PesananPembelian
    {
        $this->kirim('POST', route('pembelian.store'), $lain + [
            'tanggal' => today()->subDays($hariLalu)->toDateString(),
            'supplier_id' => $supplier->id,
            'gudang_id' => $gudang->id,
            'is_ppn' => 1,
            'details' => array_map(fn (array $b) => ['bahan_id' => $b[0]->id, 'jumlah' => $b[1], 'harga' => $b[2]], $baris),
        ]);

        return PesananPembelian::latest('id')->firstOrFail();
    }

    private function beli(Supplier $supplier, array $baris, Gudang $gudang, string $nomor, int $hariLalu, array $faktur = []): array
    {
        $po = $this->pesan($supplier, $baris, $gudang, $hariLalu);
        $tanggal = today()->subDays($hariLalu)->toDateString();

        $this->kirim('POST', route('penerimaan-barang.store'), [
            'tanggal' => $tanggal,
            'no_po' => $po->no_po,
            'no_sj' => "SJ-{$nomor}",
            'details' => array_map(fn (array $b) => ['id_bahan' => $b[0]->id, 'id_kategori' => $b[0]->kategori, 'jumlah_barang_diterima' => $b[1]], $baris),
        ]);
        $lpb = PenerimaanBarang::with('details')->where('no_po', $po->no_po)->firstOrFail();

        $this->kirim('POST', route('faktur-pembelian.store'), $faktur + [
            'no_invoice' => "INV-DEMO-{$nomor}",
            'lpb_ids' => [$lpb->id],
            'kode_supplier' => $supplier->id,
            'tanggal' => $tanggal,
            'is_ppn' => 1,
            'diskon_di_faktur_pajak' => 0,
        ], $this->akuntan);
        $dokumen = FakturPembelian::where('no_invoice', "INV-DEMO-{$nomor}")->firstOrFail();
        $this->kirim('POST', route('faktur-pembelian.approve', $dokumen->id), [], $this->manajer);

        return ['lpb' => $lpb, 'faktur' => $dokumen->fresh()];
    }

    private function pembelian(Supplier $supplier, array $bahans, Gudang $gudang): array
    {
        [$ivory, $lem, $plastik] = $bahans;

        return [
            'menunggu' => $this->beli($supplier, [[$ivory, 100, 18500], [$lem, 40, 42000]], $gudang, 'A', 20),
            'disetujui' => $this->beli($supplier, [[$plastik, 80, 27500]], $gudang, 'B', 19),
            'ditolak' => $this->beli($supplier, [[$lem, 60, 41000]], $gudang, 'C', 18),
            'dibalik' => $this->beli($supplier, [[$ivory, 50, 18750]], $gudang, 'D', 17),
            'antrean' => $this->beli($supplier, [[$plastik, 90, 27000]], $gudang, 'E', 16),
            'diskon' => $this->beli($supplier, [[$ivory, 400, 18000], [$plastik, 300, 26500], [$lem, 200, 40000]], $gudang, 'F', 15),
            'bersih' => $this->beli($supplier, [[$ivory, 500, 18250], [$lem, 300, 40500], [$plastik, 200, 26000]], $gudang, 'G', 14),
        ];
    }

    private function retur(PenerimaanBarang $lpb, float $jumlah, string $alasan): ReturPembelian
    {
        $this->kirim('POST', route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->subDays(5)->toDateString(),
            'alasan' => $alasan,
            'details' => $lpb->details->map(fn ($d) => ['lpb_detail_id' => $d->id, 'jumlah_retur' => $jumlah])->values()->all(),
        ]);

        return ReturPembelian::latest('id')->firstOrFail();
    }

    private function nota(string $rute, $retur, string $status, string $nomor, array $lain = []): void
    {
        $this->kirim('POST', route($rute, $retur), $lain + [
            'status_nota' => $status,
            'nomor_nota_retur' => $nomor,
            'tanggal_nota_retur' => today()->subDays(3)->toDateString(),
        ], $this->akuntan);
    }

    private function ajukanBalik(string $rute, $dokumen, string $alasan): PermintaanPersetujuan
    {
        $this->kirim('POST', route($rute, $dokumen), ['reason' => $alasan], $this->akuntan);

        return PermintaanPersetujuan::latest('id')->firstOrFail();
    }

    private function returDanPembalikan(array $pembelian): void
    {
        $this->retur($pembelian['menunggu']['lpb'], 5, self::TEKS_PANJANG);
        $this->nota('retur-pembelian.nota-retur', $this->retur($pembelian['disetujui']['lpb'], 8, 'Ukuran tidak sesuai pesanan'), 'DISETUJUI', 'NR-DEMO-002');
        $this->nota('retur-pembelian.nota-retur', $this->retur($pembelian['ditolak']['lpb'], 6, 'Kemasan rusak saat diterima'), 'DITOLAK', 'NR-DEMO-003', ['alasan_tolak_nota' => 'Pemasok menolak karena melewati batas waktu klaim.']);

        $dibalik = $this->retur($pembelian['dibalik']['lpb'], 4, 'Salah hitung jumlah cacat');
        $this->kirim('POST', route('permintaan-persetujuan.approve', $this->ajukanBalik('wms-control.retur-pembelian.reverse', $dibalik, 'Retur dicatat dua kali oleh petugas.')), [], $this->manajer);

        $antrean = $this->retur($pembelian['antrean']['lpb'], 10, 'Menunggu keputusan pembalikan');
        $this->ajukanBalik('wms-control.retur-pembelian.reverse', $antrean, self::TEKS_PANJANG);

        $belumDitagih = fn (PesananPembelian $po) => PenerimaanBarang::where('no_po', $po->no_po)->firstOrFail();
        $po = $this->pesan(Supplier::findOrFail($pembelian['bersih']['faktur']->kode_supplier), [[Bahan::findOrFail($pembelian['bersih']['lpb']->details->first()->id_bahan), 25, 18500]], Gudang::findOrFail($pembelian['bersih']['lpb']->gudang_id), 4);
        $this->kirim('POST', route('penerimaan-barang.store'), [
            'tanggal' => today()->subDays(4)->toDateString(),
            'no_po' => $po->no_po,
            'no_sj' => 'SJ-ANTREAN',
            'details' => $po->details->map(fn ($d) => ['id_bahan' => $d->bahan_id, 'id_kategori' => Bahan::findOrFail($d->bahan_id)->kategori, 'jumlah_barang_diterima' => $d->jumlah])->all(),
        ]);
        $this->ajukanBalik('wms-control.penerimaan-barang.reverse', $belumDitagih($po), 'Surat jalan pemasok salah, menunggu persetujuan.');

        $npk = \App\Models\PemakaianBarang::where('status', \App\Models\PemakaianBarang::POSTED)->latest('id')->firstOrFail();
        $this->ajukanBalik('wms-control.pemakaian-barang.reverse', $npk, 'Pemakaian dicatat pada pesanan yang keliru.');
    }

    private function notaDiskon(array $pembelian): void
    {
        $faktur = $pembelian['diskon']['faktur'];
        $buat = function (string $nomor, string $jenis, int $nilai, array $lain = []) use ($faktur): NotaDiskonPembelian {
            $this->kirim('POST', route('faktur-pembelian.nota-diskon', $faktur->id), $lain + [
                'nomor' => $nomor,
                'tanggal' => today()->subDays(2)->toDateString(),
                'jenis' => $jenis,
                'nilai' => $nilai,
                'alasan' => 'Potongan harga susulan dari pemasok',
            ], $this->akuntan);

            return NotaDiskonPembelian::where('nomor', $nomor)->firstOrFail();
        };
        $setujui = fn (NotaDiskonPembelian $nota) => $this->kirim('POST', route('nota-diskon-pembelian.setujui', $nota), [], $this->manajer);

        $setujui($buat('ND-DEMO-SETUJU', NotaDiskonPembelian::TANPA_FP, 250000));
        $setujui($buat('ND-DEMO-FPPENGGANTI', NotaDiskonPembelian::FP_PENGGANTI, 100000, ['no_faktur_pajak_pengganti' => '01100025000000001', 'tanggal_faktur_pajak_pengganti' => today()->subDays(2)->toDateString()]));
        $setujui($buat('ND-DEMO-POTONGPPH', NotaDiskonPembelian::POTONG_PPH, 200000, ['pph' => 4000, 'nomor_bukti_potong' => 'BP-DEMO-001']));

        $dibalik = $buat('ND-DEMO-DIBALIK', NotaDiskonPembelian::TANPA_FP, 75000);
        $setujui($dibalik);
        $this->kirim('POST', route('nota-diskon-pembelian.balik', $dibalik), ['alasan' => 'Nilai potongan salah diketik'], $this->manajer);

        $this->kirim('POST', route('nota-diskon-pembelian.batal', $buat('ND-DEMO-BATAL', NotaDiskonPembelian::TANPA_FP, 50000)), [], $this->akuntan);
        $buat('ND-DEMO-MENUNGGU-DENGAN-NOMOR-YANG-SANGAT-PANJANG', NotaDiskonPembelian::TANPA_FP, 125000);
    }

    private function ppnImpor(Supplier $supplier, array $bahans, Gudang $gudang): void
    {
        $impor = $this->beli($supplier, [[$bahans[2], 100, 32000]], $gudang, 'IMPOR', 10, ['is_ppn' => 0, 'mata_uang_asing' => 'USD', 'kurs' => 16000, 'nilai_asing' => 200]);

        $this->kirim('POST', route('faktur-pembelian.ppn-impor', $impor['faktur']), [
            'tanggal' => today()->subDays(9)->toDateString(),
            'nomor_pib' => 'PIB-DEMO-000123',
            'jumlah' => 352000,
            'coa_kas_bank_id' => $this->kasBank(),
        ], User::where('type', User::ROLE_FINANCE)->firstOrFail());
    }

    private function penjualan(array $bahans, Gudang $gudang): void
    {
        [$ivory, $lem, $plastik] = $bahans;
        $pelanggan = [];
        foreach ([
            'DEMO-PJG' => 'PT Percetakan Dengan Nama Pelanggan Yang Luar Biasa Panjang untuk Menguji Tata Letak Kartu Piutang, Faktur Penjualan, dan Surat Jalan Cetak',
            'DEMO-LUNAS' => 'CV Pelanggan Punya Saldo',
            'DEMO-KOSONG' => 'Toko Belum Pernah Belanja',
        ] as $kode => $nama) {
            $this->kirim('POST', route('pelanggan.store'), ['kode' => $kode, 'nama' => $nama, 'alamat' => self::TEKS_PANJANG, 'termin_hari' => 30, 'plafon_kredit' => 500000000, 'is_active' => 1]);
            $pelanggan[$kode] = Pelanggan::where('kode', $kode)->firstOrFail();
        }

        $pesan = function (Pelanggan $pembeli, array $baris, int $ppn = 1) use ($gudang): PesananPenjualan {
            $this->kirim('POST', route('pesanan-penjualan.store'), [
                'tanggal' => today()->subDays(8)->toDateString(),
                'pelanggan_id' => $pembeli->id,
                'gudang_id' => $gudang->id,
                'is_ppn' => $ppn,
                'keterangan' => 'Pesanan data demo',
                'details' => array_map(fn (array $b) => ['bahan_id' => $b[0]->id, 'jumlah' => $b[1], 'harga_satuan' => $b[2]], $baris),
            ]);

            return PesananPenjualan::with('details')->latest('id')->firstOrFail();
        };
        $kirim = function (PesananPenjualan $pesanan): SuratJalan {
            $this->kirim('POST', route('pesanan-penjualan.kirim', $pesanan), [
                'tanggal' => today()->subDays(7)->toDateString(),
                'nomor_kendaraan' => 'D 1234 AB',
                'pengirim' => 'Sopir Demo',
                'details' => $pesanan->details->map(fn ($d) => ['pesanan_penjualan_detail_id' => $d->id, 'jumlah' => $d->jumlah])->all(),
            ]);

            return SuratJalan::with('details')->latest('id')->firstOrFail();
        };
        $posting = function (SuratJalan $sj): SuratJalan {
            $this->kirim('POST', route('surat-jalan.post', $sj), []);

            return $sj->fresh('details');
        };
        $tagih = function (SuratJalan $sj): FakturPenjualan {
            $this->kirim('POST', route('surat-jalan.faktur', $sj), ['tanggal' => today()->subDays(6)->toDateString()], $this->akuntan);

            return FakturPenjualan::latest('id')->firstOrFail();
        };
        $sahkan = function (FakturPenjualan $faktur): FakturPenjualan {
            $this->kirim('POST', route('faktur-penjualan.post', $faktur), [], $this->akuntan);

            return $faktur->fresh();
        };
        $bayar = fn (FakturPenjualan $faktur, float $jumlah) => $this->kirim('POST', route('faktur-penjualan.bayar', $faktur), [
            'tanggal' => today()->subDays(4)->toDateString(), 'coa_kas_bank_id' => $this->kasBank(), 'jumlah' => $jumlah, 'referensi' => 'TRF-DEMO',
        ]);
        $retur = function (SuratJalan $sj, float $jumlah, string $alasan): ReturPenjualan {
            $this->kirim('POST', route('surat-jalan.retur', $sj), [
                'tanggal' => today()->subDays(3)->toDateString(),
                'alasan' => $alasan,
                'details' => $sj->details->map(fn ($d) => ['surat_jalan_detail_id' => $d->id, 'jumlah' => $jumlah])->all(),
            ]);

            return ReturPenjualan::latest('id')->firstOrFail();
        };

        $sjRinci = $posting($kirim($pesan($pelanggan['DEMO-PJG'], [[$ivory, 60, 25000], [$lem, 30, 55000], [$plastik, 40, 36000]])));
        $fakturRinci = $sahkan($tagih($sjRinci));
        $this->kirim('POST', route('faktur-penjualan.nomor-pajak', $fakturRinci), ['no_faktur_pajak' => '01000025000000101', 'tanggal_faktur_pajak' => today()->subDays(6)->toDateString()], $this->akuntan);
        $bayar($fakturRinci, 1000000);
        $retur($sjRinci, 3, self::TEKS_PANJANG);
        $this->nota('retur-penjualan.nota-retur', $retur($sjRinci, 2, 'Barang salah warna menurut pelanggan'), 'DISETUJUI', 'NRJ-DEMO-002');
        $this->nota('retur-penjualan.nota-retur', $retur($sjRinci, 1, 'Selisih jumlah saat diterima'), 'DITOLAK', 'NRJ-DEMO-003', ['alasan_tolak_nota' => 'Nota retur pelanggan tidak ditandatangani.']);

        $sjLunas = $posting($kirim($pesan($pelanggan['DEMO-LUNAS'], [[$ivory, 40, 26000]], 0)));
        $fakturLunas = $sahkan($tagih($sjLunas));
        $bayar($fakturLunas, (float) $fakturLunas->sisa_tagihan);
        $retur($sjLunas, 10, 'Pelanggan mengembalikan sisa barang yang sudah dibayar');

        $sahkan($tagih($posting($kirim($pesan($pelanggan['DEMO-LUNAS'], [[$lem, 15, 56000]])))));
        $tagih($posting($kirim($pesan($pelanggan['DEMO-PJG'], [[$plastik, 12, 36500]]))));
        $posting($kirim($pesan($pelanggan['DEMO-PJG'], [[$ivory, 8, 25500]])));
        $kirim($pesan($pelanggan['DEMO-LUNAS'], [[$lem, 5, 56500]]));
        $pesan($pelanggan['DEMO-PJG'], [[$plastik, 7, 37000]]);
    }

    private function revisiPesanan(Supplier $supplier, array $bahans, Gudang $gudang): void
    {
        $po = $this->pesan($supplier, [[$bahans[0], 120, 18600]], $gudang, 3, ['notes' => self::TEKS_PANJANG]);

        $this->kirim('GET', route('pembelian.cetak', $po->no_po), []);
        $this->kirim('PUT', route('pembelian.update', $po->no_po), [
            'tanggal' => $po->tanggal instanceof \DateTimeInterface ? $po->tanggal->format('Y-m-d') : substr((string) $po->tanggal, 0, 10),
            'supplier_id' => $supplier->id,
            'gudang_id' => $gudang->id,
            'is_ppn' => 1,
            'notes' => self::TEKS_PANJANG,
            'details' => [['bahan_id' => $bahans[0]->id, 'jumlah' => 150, 'harga' => 18400]],
        ]);
    }

    private function pemeriksaanConsider(array $bahans, Gudang $gudang): void
    {
        $consider = Gudang::where('jenis', Gudang::CONSIDER)->firstOrFail();
        $rusak = Gudang::where('jenis', Gudang::RUSAK)->firstOrFail();
        $this->kirim('POST', route('transfer-gudangs.store'), [
            'tanggal' => today()->subDays(2)->toDateString(),
            'gudang_asal_id' => $gudang->id,
            'gudang_tujuan_id' => $consider->id,
            'keterangan' => 'Barang diragukan mutunya',
            'details' => [['bahan_id' => $bahans[0]->id, 'jumlah' => 20]],
        ]);
        $transfer = TransferGudang::latest('id')->firstOrFail();
        foreach (['submit', 'confirm', 'receive'] as $langkah) {
            $this->kirim('POST', route("transfer-gudangs.{$langkah}", $transfer), []);
        }

        foreach ([[10, 8, 2, true], [5, 5, 0, false]] as [$diperiksa, $baik, $buruk, $konfirmasi]) {
            $this->kirim('POST', route('pemeriksaan-considers.store'), [
                'tanggal' => today()->subDay()->toDateString(),
                'gudang_consider_id' => $consider->id,
                'gudang_baik_id' => $gudang->id,
                'gudang_rusak_id' => $rusak->id,
                'catatan' => self::TEKS_PANJANG,
                'details' => [['bahan_id' => $bahans[0]->id, 'jumlah_diperiksa' => $diperiksa, 'jumlah_baik' => $baik, 'jumlah_rusak' => $buruk, 'alasan' => 'Tepi lembaran lembap']],
            ]);
            if ($konfirmasi) {
                $this->kirim('POST', route('pemeriksaan-considers.confirm', PemeriksaanConsider::latest('id')->firstOrFail()), []);
            }
        }
    }

    private function pelepasanAset(): void
    {
        $this->kirim('POST', route('aset.store'), [
            'kategori_aset_id' => KategoriAset::firstOrFail()->id,
            'name' => 'Mesin Potong Kertas Hidrolik Lama Ukuran Besar Bekas Cabang Utara yang Sudah Tidak Dapat Diperbaiki',
            'condition' => 'RUSAK',
            'acquisition_date' => today()->subDays(20)->toDateString(),
            'acquisition_type' => 'CASH',
            'acquisition_credit_coa_id' => $this->kasBank(),
            'acquisition_cost' => 7500000,
            'residual_value' => 0,
        ]);
        $this->kirim('POST', route('aset.dispose', Aset::latest('id')->firstOrFail()), [
            'disposal_date' => today()->subDay()->toDateString(),
            'disposal_type' => 'WRITE_OFF',
            'reason' => 'Rusak berat dan tidak ekonomis diperbaiki.',
        ]);
    }

    private function kasBank(): int
    {
        return (int) BaganAkun::where('is_cash_bank', 1)->where('is_active', 1)->where('is_postable', 1)->value('id');
    }

    private function lewatiCsrf(): void
    {
        $lewat = new class
        {
            public function handle($request, \Closure $next)
            {
                return $next($request);
            }
        };

        foreach ([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, 'Illuminate\Foundation\Http\Middleware\PreventRequestForgery', 'App\Http\Middleware\VerifyCsrfToken'] as $kelas) {
            app()->instance($kelas, $lewat);
        }
    }

    private function kirim(string $metode, string $url, array $data, ?User $pelaku = null): void
    {
        Auth::setUser($pelaku ?? $this->admin);
        session()->flush();

        $permintaan = Request::create($url, $metode, $data, [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $jawaban = app(\Illuminate\Contracts\Http\Kernel::class)->handle($permintaan);

        $galat = session('errors')?->all() ?: array_filter([session('error')]);

        if ($jawaban->getStatusCode() >= 400 || $galat) {
            throw new RuntimeException("Data demo gagal di {$metode} {$url} ({$jawaban->getStatusCode()}): " . ($galat ? implode('; ', $galat) : mb_substr((string) $jawaban->getContent(), 0, 600)));
        }
    }
}
