<?php

namespace App\Services;

use App\Models\PembalikanDokumen;
use App\Models\PpnImpor;
use App\Models\BuktiPotong;
use App\Models\PembayaranFaktur;
use Illuminate\Support\Carbon;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\NotaDiskonPembelian;
use App\Models\AccountingSetting;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class LaporanPajakDjpService
{
    public const TEMPLATE_FAKTUR = 'Sample Faktur PK Template v.1.4.xml';
    public const CONVERTER_FAKTUR = 'ConverterEfakturCoretax v1.6 (23/01/2026)';

    public function __construct(private BuktiPotongService $bukti) {}

    public function fakturKeluaran(string $masa): Collection
    {
        [$tahun, $bulan] = $this->pecahMasa($masa);

        if ($bulan < 1 || $bulan > 12) {
            return collect();
        }

        [$awal, $akhir] = $this->bukti->rentang($masa);

        return FakturPenjualan::with(['pelanggan', 'details.bahan'])
            ->whereNotIn('status', [FakturPenjualan::DRAFT, FakturPenjualan::VOID])
            ->whereBetween('tanggal', [$awal, $akhir])
            ->orderBy('tanggal')
            ->get()
            ->map(fn (FakturPenjualan $faktur) => [
                'id' => $faktur->id,
                'nomor_faktur' => $faktur->nomor,
                'nomor_faktur_pajak' => $faktur->no_faktur_pajak,
                'tanggal' => $faktur->tanggal?->toDateString(),
                'masa_pajak' => (int) $bulan,
                'tahun_pajak' => (int) $tahun,
                'npwp_pembeli' => $faktur->pelanggan?->npwp,
                'nama_pembeli' => $faktur->pelanggan?->nama,
                'alamat_pembeli' => $faktur->pelanggan?->alamat,
                'dpp' => round((float) $faktur->total_dpp, 2),
                'ppn' => round((float) $faktur->total_ppn, 2),
                'tarif_ppn' => round((float) $faktur->tarif_ppn, 2),
                'jumlah_baris' => $faktur->details->count(),
                'baris' => $faktur->details->map(fn ($detail) => [
                    'nama_barang' => $detail->bahan?->nama,
                    'jumlah' => round((float) $detail->jumlah, 6),
                    'harga_satuan' => round((float) $detail->harga_satuan, 2),
                    'total_harga' => round((float) $detail->total_harga, 2),
                ])->all(),
                'siap_lapor' => $faktur->is_ppn && !empty($faktur->no_faktur_pajak) && !empty($faktur->pelanggan?->npwp),
                'catatan' => $this->catatanKesiapan($faktur),
            ]);
    }

    public function buktiPotong(string $masa, ?Collection $pembayaranBerpph = null): Collection
    {
        $pembayaran = $pembayaranBerpph ?? $this->bukti->pembayaranBerpph($masa);

        $buktiPerPembayaran = BuktiPotong::whereIn('pembayaran_id', $pembayaran->pluck('id'))
            ->whereIn('status', [BuktiPotong::DRAFT, BuktiPotong::DITERBITKAN])
            ->get()
            ->keyBy('pembayaran_id');

        return $pembayaran->map(function (PembayaranFaktur $bayar) use ($buktiPerPembayaran) {
            $faktur = $bayar->invoice;
            $supplier = $faktur->supplier;
            $bukti = $buktiPerPembayaran->get($bayar->id);
            $tarif = (float) $faktur->tarif_pph;
            $potongan = round((float) $bayar->potongan_pph, 2);
            $tanggal = Carbon::parse($bayar->tanggal_pembayaran);

            $masalah = $bukti ? $this->bukti->masalahPenerbitan($bukti) : [];

            return [
                'nomor_invoice' => $faktur->no_invoice,
                'nomor_pembayaran' => $bayar->payment_number,
                'tanggal' => $tanggal->toDateString(),
                'masa_pajak' => (int) $tanggal->format('n'),
                'tahun_pajak' => (int) $tanggal->format('Y'),
                'npwp_lawan_transaksi' => $bukti?->penerima_npwp ?? $supplier?->npwp,
                'nama_lawan_transaksi' => $bukti?->penerima_nama ?? $supplier?->nama,
                'jenis_pph' => $faktur->jenis_pph,
                'dasar_pengenaan' => $tarif > 0 ? round($potongan / ($tarif / 100), 2) : round((float) $faktur->dasar_pph, 2),
                'tarif' => round($tarif, 4),
                'pph_dipotong' => $potongan,
                'bukti_id' => $bukti?->id,
                'status_bukti' => $bukti?->status,
                'nomor_bukti_djp' => $bukti?->nomor_bukti_djp,
                'siap_lapor' => $bukti !== null && $masalah === [],
                'catatan' => match (true) {
                    $bukti === null => 'Belum ada bukti potong; jalankan sinkronisasi di halaman Bukti Potong.',
                    $masalah !== [] => implode(' ', $masalah),
                    default => null,
                },
            ];
        })->values();
    }

    public function ringkasan(string $masa, ?Collection $pembayaranBerpph = null): array
    {
        $faktur = $this->fakturKeluaran($masa);
        $bupot = $this->buktiPotong($masa, $pembayaranBerpph);

        return [
            'masa' => $masa,
            'faktur' => $faktur,
            'bupot' => $bupot,
            'total_dpp' => round((float) $faktur->sum('dpp'), 2),
            'total_ppn' => round((float) $faktur->sum('ppn'), 2),
            'total_pph' => round((float) $bupot->sum('pph_dipotong'), 2),
            'faktur_belum_siap' => $faktur->where('siap_lapor', false)->count(),
            'fakturTanpaNomor' => $this->fakturTanpaNomor($masa),
            'ppnMasukan' => $this->ppnMasukan($masa),
        ] + $this->returKeluaran($masa, $faktur) + [
            'bupot_belum_siap' => $bupot->where('siap_lapor', false)->count(),
        ];
    }

    public function xmlFakturKeluaran(string $masa, ?string $npwpPenjual = null): string
    {
        $faktur = $this->fakturKeluaran($masa);

        $dokumen = new \DOMDocument('1.0', 'UTF-8');
        $dokumen->formatOutput = true;

        $root = $dokumen->createElement('FakturKeluaranBulk');
        $root->setAttribute('masaPajak', (string) $this->pecahMasa($masa)[1]);
        $root->setAttribute('tahunPajak', (string) $this->pecahMasa($masa)[0]);
        $root->setAttribute('npwpPenjual', (string) ($npwpPenjual ?? config('app.npwp_perusahaan', '')));
        $root->setAttribute('skemaAcuan', self::TEMPLATE_FAKTUR);
        $dokumen->appendChild($root);

        foreach ($faktur as $baris) {
            $node = $dokumen->createElement('FakturKeluaran');

            foreach ([
                'NomorFakturPajak' => $baris['nomor_faktur_pajak'],
                'TanggalFaktur' => $baris['tanggal'],
                'NpwpPembeli' => $baris['npwp_pembeli'],
                'NamaPembeli' => $baris['nama_pembeli'],
                'AlamatPembeli' => $baris['alamat_pembeli'],
                'JumlahDpp' => number_format($baris['dpp'], 2, '.', ''),
                'JumlahPpn' => number_format($baris['ppn'], 2, '.', ''),
                'ReferensiInternal' => $baris['nomor_faktur'],
            ] as $nama => $nilai) {
                $node->appendChild($dokumen->createElement($nama, htmlspecialchars((string) $nilai, ENT_XML1)));
            }

            $daftarBaris = $dokumen->createElement('DetailTransaksi');

            foreach ($baris['baris'] as $detail) {
                $item = $dokumen->createElement('Barang');

                foreach ([
                    'Nama' => $detail['nama_barang'],
                    'Jumlah' => number_format($detail['jumlah'], 6, '.', ''),
                    'HargaSatuan' => number_format($detail['harga_satuan'], 2, '.', ''),
                    'HargaTotal' => number_format($detail['total_harga'], 2, '.', ''),
                ] as $nama => $nilai) {
                    $item->appendChild($dokumen->createElement($nama, htmlspecialchars((string) $nilai, ENT_XML1)));
                }

                $daftarBaris->appendChild($item);
            }

            $node->appendChild($daftarBaris);
            $root->appendChild($node);
        }

        return $dokumen->saveXML();
    }

    public function returKeluaran(string $masa, Collection $faktur): array
    {
        [$awal, $akhir] = $this->bukti->rentang($masa);

        $retur = ReturPenjualan::with(['faktur', 'pelanggan'])
            ->where('status', ReturPenjualan::POSTED)
            ->whereNotNull('faktur_penjualan_id')
            ->where('total_ppn', '>', 0)
            ->whereBetween('tanggal', [$awal, $akhir])
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $dilaporkan = collect();
        $tertahan = collect();

        foreach ($retur as $item) {
            $alasan = $this->alasanTertahan($item);
            $baris = [
                'id' => $item->id,
                'nomor' => $item->nomor,
                'tanggal' => $item->tanggal->toDateString(),
                'nomor_faktur' => $item->faktur?->nomor,
                'pihak' => $item->pelanggan?->nama,
                'nomor_nota_retur' => $item->nomor_nota_retur,
                'tanggal_nota_retur' => $item->tanggal_nota_retur?->toDateString(),
                'status_nota' => $item->status_nota,
                'dpp' => -round((float) $item->total_dpp, 2),
                'ppn' => -round((float) $item->total_ppn, 2),
            ];
            $alasan === null ? $dilaporkan->push($baris) : $tertahan->push($baris + ['alasan' => $alasan]);
        }

        $ppnFaktur = round((float) $faktur->sum('ppn'), 2);
        $ppnSpt = round($ppnFaktur + (float) $dilaporkan->sum('ppn'), 2);
        $ppnBuku = $this->ppnKeluaranBuku($awal, $akhir);

        return [
            'returDilaporkan' => $dilaporkan,
            'returBelumBisaDilaporkan' => $tertahan,
            'total_dpp_retur' => round((float) $dilaporkan->sum('dpp'), 2),
            'total_ppn_retur' => round((float) $dilaporkan->sum('ppn'), 2),
            'total_dpp_setelah_retur' => round((float) $faktur->sum('dpp') + (float) $dilaporkan->sum('dpp'), 2),
            'total_ppn_setelah_retur' => $ppnSpt,
            'rekonsiliasiPpnKeluaran' => [
                'ppn_faktur' => $ppnFaktur,
                'ppn_retur_dilaporkan' => round((float) $dilaporkan->sum('ppn'), 2),
                'ppn_spt' => $ppnSpt,
                'ppn_buku_besar' => $ppnBuku,
                'selisih' => round($ppnSpt - $ppnBuku, 2),
                'penjelasan' => $this->penjelasanSelisih($faktur, $dilaporkan, $awal, $akhir),
            ],
        ];
    }

    private function alasanTertahan(ReturPenjualan|ReturPembelian $retur): ?string
    {
        if ($retur->status_nota === $retur::NOTA_TIDAK_PERLU && $retur->ppn_journal_id !== null) {
            return null;
        }

        return match (true) {
            $retur->status_nota === $retur::NOTA_DITOLAK => "Nota retur ditolak: {$retur->alasan_tolak_nota}",
            $retur->status_nota !== $retur::NOTA_DISETUJUI => $retur->nomor_nota_retur ? 'Nota retur belum disetujui.' : 'Belum ada nota retur.',
            $retur->tanggal_nota_retur->format('Y-m') !== $retur->tanggal->format('Y-m') => 'Masa nota retur berbeda dengan masa retur.',
            default => null,
        };
    }

    private function jurnalPpnKeluaran(string $awal, string $akhir)
    {
        $akun = AccountingSetting::where('key', AccountingSetting::PPN_KELUARAN)->value('coa_id');

        return DB::table('wms_jurnal_detail as d')
            ->join('wms_jurnal as j', 'j.id', '=', 'd.jurnal_id')
            ->whereIn('j.status', ['POSTED', 'REVERSED'])
            ->whereIn('j.sumber_transaksi', ['FAKTUR_PENJUALAN', 'RETUR_PENJUALAN', 'NOTA_RETUR_PENJUALAN'])
            ->whereBetween('j.tanggal', [$awal, $akhir])
            ->where('d.coa_id', $akun);
    }

    private function ppnKeluaranBuku(string $awal, string $akhir): float
    {
        return round((float) $this->jurnalPpnKeluaran($awal, $akhir)
            ->selectRaw('COALESCE(SUM(d.kredit - d.debit), 0) saldo')
            ->value('saldo'), 2);
    }

    private function penjelasanSelisih(Collection $faktur, Collection $dilaporkan, string $awal, string $akhir): array
    {
        $buku = $this->jurnalPpnKeluaran($awal, $akhir)
            ->groupBy('j.sumber_transaksi', 'j.reff_id')
            ->selectRaw('j.sumber_transaksi sumber, j.reff_id, MIN(j.tanggal) tanggal, SUM(d.kredit - d.debit) ppn')
            ->get()
            ->groupBy(fn ($baris) => ($baris->sumber === 'FAKTUR_PENJUALAN' ? 'F' : 'R') . ':' . $baris->reff_id);
        $spt = $faktur->keyBy(fn ($baris) => 'F:' . $baris['id'])
            ->union($dilaporkan->keyBy(fn ($baris) => 'R:' . $baris['id']));

        $beda = $spt->keys()->merge($buku->keys())->unique()
            ->map(fn (string $kunci) => [
                'kunci' => $kunci,
                'ppn_spt' => round((float) ($spt[$kunci]['ppn'] ?? 0), 2),
                'ppn_buku' => round((float) ($buku[$kunci] ?? collect())->sum('ppn'), 2),
            ])
            ->filter(fn (array $baris) => abs($baris['ppn_spt'] - $baris['ppn_buku']) >= 0.005);
        if ($beda->isEmpty()) {
            return [];
        }

        $idDari = fn (string $awalan) => $beda->pluck('kunci')->filter(fn ($kunci) => str_starts_with($kunci, $awalan))->map(fn ($kunci) => (int) substr($kunci, 2));
        $dokumenFaktur = FakturPenjualan::whereIn('id', $idDari('F:'))->get()->keyBy('id');
        $dokumenRetur = ReturPenjualan::whereIn('id', $idDari('R:'))->get()->keyBy('id');

        return $beda->map(function (array $baris) use ($buku, $dokumenFaktur, $dokumenRetur) {
            [$jenis, $id] = explode(':', $baris['kunci']);
            $retur = $jenis === 'R' ? $dokumenRetur->get((int) $id) : null;
            $diBuku = $buku->get($baris['kunci']);

            return [
                'jenis' => $jenis === 'F' ? 'Faktur' : 'Retur',
                'nomor' => ($retur ?? $dokumenFaktur->get((int) $id))?->nomor,
                'tanggal_jurnal' => $diBuku ? substr((string) $diBuku->min('tanggal'), 0, 10) : null,
                'ppn_spt' => $baris['ppn_spt'],
                'ppn_buku' => $baris['ppn_buku'],
                'selisih' => round($baris['ppn_spt'] - $baris['ppn_buku'], 2),
                'alasan' => match (true) {
                    $retur !== null && $diBuku !== null => $this->alasanTertahan($retur) ?? 'Retur bertanggal di masa lain, jurnal PPN-nya jatuh di masa ini.',
                    $retur !== null => 'PPN retur dijurnal di masa lain karena masa ini terkunci saat nota disetujui.',
                    $diBuku !== null => 'Faktur dijurnal di masa ini tetapi tidak dilaporkan di masa ini (dibatalkan atau bertanggal di masa lain).',
                    default => 'Faktur dilaporkan di masa ini tetapi PPN-nya tidak dijurnal di masa ini.',
                },
            ];
        })->values()->all();
    }

    public function fakturTanpaNomor(string $masa): Collection
    {
        [$awal, $akhir] = $this->bukti->rentang($masa);

        $penjualan = FakturPenjualan::with('pelanggan')
            ->whereNotIn('status', [FakturPenjualan::DRAFT, FakturPenjualan::VOID])
            ->where('is_ppn', true)
            ->where(fn ($query) => $query->whereNull('no_faktur_pajak')->orWhere('no_faktur_pajak', ''))
            ->whereBetween('tanggal', [$awal, $akhir])
            ->orderBy('tanggal')
            ->get()
            ->map(fn (FakturPenjualan $faktur) => [
                'jenis' => 'PENJUALAN',
                'nomor' => $faktur->nomor,
                'tanggal' => $faktur->tanggal?->toDateString(),
                'pihak' => $faktur->pelanggan?->nama,
                'ppn' => round((float) $faktur->total_ppn, 2),
                'terlambat' => $faktur->status_nomor_pajak === 'TERLAMBAT',
            ]);

        $pembelian = $this->pembelianBerPpn($awal, $akhir)
            ->with('supplier')
            ->where(fn ($query) => $query->whereNull('no_faktur_pajak')->orWhere('no_faktur_pajak', ''))
            ->get()
            ->map(fn (FakturPembelian $faktur) => [
                'jenis' => 'PEMBELIAN',
                'nomor' => $faktur->no_invoice,
                'tanggal' => \Illuminate\Support\Carbon::parse($faktur->tanggal)->toDateString(),
                'pihak' => $faktur->supplier?->nama,
                'ppn' => round((float) $faktur->ppn, 2),
                'terlambat' => $faktur->status_nomor_pajak === 'TERLAMBAT',
            ]);

        return $penjualan->concat($pembelian)->values();
    }

    public function ppnMasukan(string $masa): array
    {
        [$awal, $akhir] = $this->bukti->rentang($masa);
        $bernomor = 'no_faktur_pajak IS NOT NULL AND no_faktur_pajak <> \'\'';

        $pembelian = $this->pembelianBerPpn($awal, $akhir)->with('supplier')->get()->keyBy('id');
        $bernomor = fn (FakturPembelian $faktur) => filled($faktur->no_faktur_pajak);

        $retur = $this->returBerNota()
            ->whereBetween('tanggal', [$awal, $akhir])
            ->get()
            ->filter(fn (ReturPembelian $item) => $this->notaSemasa($item))
            ->values();
        $pembalikan = $this->pembalikanRetur($retur->pluck('id'));

        $barisRetur = $retur->flatMap(function (ReturPembelian $item) use ($pembalikan, $bernomor) {
            $dasar = [
                'nomor' => $item->no_retur,
                'nomor_faktur' => $item->invoice->no_invoice,
                'nomor_nota_retur' => $item->nomor_nota_retur,
                'bisa_dikreditkan' => $bernomor($item->invoice),
            ];
            $baris = [$dasar + ['tanggal' => $item->tanggal->toDateString(), 'keterangan' => 'Retur', 'ppn' => -round((float) $item->ppn, 2)]];
            $balik = $item->status === ReturPembelian::REVERSED ? $pembalikan->get($item->id) : null;
            if ($balik) {
                $baris[] = $dasar + [
                    'tanggal' => $balik->posted_at->toDateString(),
                    'keterangan' => 'Dibalik ' . $balik->posted_at->format('d/m/Y') . ', ' . $balik->reversalJournal?->no_jurnal,
                    'ppn' => round((float) $item->ppn, 2),
                ];
            }

            return $baris;
        })->values();

        $pengganti = NotaDiskonPembelian::where('status', NotaDiskonPembelian::DISETUJUI)
            ->where('jenis', NotaDiskonPembelian::FP_PENGGANTI)
            ->whereIn('faktur_pembelian_id', $pembelian->keys())
            ->get();

        $impor = PpnImpor::with('faktur')->where('status', PpnImpor::POSTED)
            ->whereBetween('tanggal', [$awal, $akhir])->orderBy('tanggal')->get()
            ->map(fn (PpnImpor $item) => [
                'tanggal' => $item->tanggal->toDateString(),
                'nomor_pib' => $item->nomor_pib,
                'nomor_faktur' => $item->faktur?->no_invoice,
                'ppn' => round((float) $item->jumlah, 2),
            ])
            ->concat(FakturPembelian::whereNotIn('status', [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL])
                ->where('ppn_impor', '>', 0)->whereBetween('tanggal', [$awal, $akhir])->orderBy('tanggal')->get()
                ->map(fn (FakturPembelian $faktur) => [
                    'tanggal' => \Illuminate\Support\Carbon::parse($faktur->tanggal)->toDateString(),
                    'nomor_pib' => null,
                    'nomor_faktur' => $faktur->no_invoice,
                    'ppn' => round((float) $faktur->ppn_impor, 2),
                ]))
            ->values();

        $bisa = (float) $pembelian->filter($bernomor)->sum('ppn');
        $belum = (float) $pembelian->reject($bernomor)->sum('ppn');
        $returBernomor = (float) $barisRetur->where('bisa_dikreditkan', true)->sum('ppn');
        $returBelum = (float) $barisRetur->where('bisa_dikreditkan', false)->sum('ppn');
        $ppnPengganti = (float) $pengganti->sum('ppn');
        $bisaBersih = round($bisa + $returBernomor - $ppnPengganti, 2);
        $belumBersih = round($belum + $returBelum, 2);
        $totalImpor = round((float) $impor->sum('ppn'), 2);
        $bedaWaktu = $this->bedaWaktuRetur($awal, $akhir);

        return [
            'bisa_dikreditkan' => round($bisa, 2),
            'belum_bisa_dikreditkan' => round($belum, 2),
            'retur' => round($returBernomor, 2),
            'retur_belum_bernomor' => round($returBelum, 2),
            'faktur_pengganti' => -round($ppnPengganti, 2),
            'bisa_dikreditkan_setelah_retur' => $bisaBersih,
            'belum_bisa_dikreditkan_setelah_retur' => $belumBersih,
            'impor' => $totalImpor,
            'total_masukan' => round($bisaBersih + $belumBersih + $totalImpor, 2),
            'beda_waktu' => $bedaWaktu,
            'peringatan' => $bedaWaktu === [] ? null : 'Bila SPT masa ini sudah dilaporkan, perlu dibetulkan.',
            'rincian' => [
                'faktur' => $pembelian->values()->map(fn (FakturPembelian $faktur) => [
                    'nomor' => $faktur->no_invoice,
                    'pihak' => $faktur->supplier?->nama,
                    'no_faktur_pajak' => $faktur->no_faktur_pajak,
                    'ppn' => round((float) $faktur->ppn, 2),
                    'bisa_dikreditkan' => $bernomor($faktur),
                ])->all(),
                'retur' => $barisRetur->all(),
                'faktur_pengganti' => $pengganti->map(fn (NotaDiskonPembelian $nota) => [
                    'nomor' => $nota->nomor,
                    'nomor_faktur' => $pembelian[$nota->faktur_pembelian_id]->no_invoice,
                    'no_faktur_pajak_pengganti' => $nota->no_faktur_pajak_pengganti,
                    'ppn' => -round((float) $nota->ppn, 2),
                ])->all(),
                'impor' => $impor->all(),
            ],
        ];
    }

    private function returBerNota()
    {
        return ReturPembelian::with('invoice')
            ->whereIn('status', [ReturPembelian::POSTED, ReturPembelian::REVERSED])
            ->where('status_nota', ReturPembelian::NOTA_DISETUJUI)
            ->whereHas('invoice');
    }

    private function notaSemasa(ReturPembelian $retur): bool
    {
        return $retur->tanggal->format('Y-m') === $retur->tanggal_nota_retur->format('Y-m');
    }

    private function pembalikanRetur(Collection $ids): Collection
    {
        return PembalikanDokumen::with('reversalJournal')->where('document_type', 'RETUR_PEMBELIAN')->whereIn('document_id', $ids)->get()->keyBy('document_id');
    }

    private function bedaWaktuRetur(string $awal, string $akhir): array
    {
        $pembalikan = PembalikanDokumen::where('document_type', 'RETUR_PEMBELIAN')->get()->keyBy('document_id');
        $masa = substr($awal, 0, 7);

        return $this->returBerNota()->where('status', ReturPembelian::REVERSED)->whereIn('id', $pembalikan->keys())->get()
            ->filter(fn (ReturPembelian $item) => $this->notaSemasa($item))
            ->map(function (ReturPembelian $item) use ($pembalikan, $masa) {
                $asal = $item->tanggal->format('Y-m');
                $dibalik = $pembalikan[$item->id]->posted_at->format('Y-m');
                if ($asal === $dibalik || ($masa !== $asal && $masa !== $dibalik)) {
                    return null;
                }

                return [
                    'nomor' => $item->no_retur,
                    'ppn' => round((float) ($masa === $asal ? -$item->ppn : $item->ppn), 2),
                    'keterangan' => $masa === $asal
                        ? 'Buku besar masa ini masih memuat retur yang baru dibalik pada ' . $pembalikan[$item->id]->posted_at->format('d/m/Y') . '.'
                        : 'Buku besar masa ini memuat pembalikan retur masa ' . $item->tanggal->format('m/Y') . '.',
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    private function pembelianBerPpn($awal, $akhir)
    {
        return FakturPembelian::whereNotIn('status', [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL])
            ->where('jenis_pajak', 'PPN')
            ->whereBetween('tanggal', [$awal, $akhir])
            ->orderBy('tanggal');
    }

    private function catatanKesiapan(FakturPenjualan $faktur): ?string
    {
        if (!$faktur->is_ppn) {
            return 'Faktur non-PPN; tidak dilaporkan sebagai faktur pajak keluaran.';
        }

        if (empty($faktur->no_faktur_pajak)) {
            return 'NSFP belum diisi.';
        }

        if (empty($faktur->pelanggan?->npwp)) {
            return 'NPWP pembeli belum diisi; Coretax memvalidasi identitas lawan transaksi.';
        }

        return null;
    }

    private function pecahMasa(string $masa): array
    {
        [$tahun, $bulan] = array_pad(explode('-', $masa), 2, null);

        return [(int) $tahun, (int) $bulan];
    }
}
