<?php

namespace App\Console\Commands;

use App\Models\Pelanggan;
use App\Services\PlafonKreditService;
use Illuminate\Console\Command;

class PeriksaPlafonKredit extends Command
{
    protected $signature = 'wms:periksa-plafon';

    protected $description = 'Daftar pelanggan yang eksposurnya (termasuk PPN) melewati plafon kredit. Hanya membaca.';

    public function handle(PlafonKreditService $plafon): int
    {
        $lewat = collect($plafon->eksposurBanyak(Pelanggan::where('plafon_kredit', '>', 0)->orderBy('nama')->get()))
            ->filter(fn (array $isi) => $isi['total'] > $isi['plafon'] + 0.005);

        $rupiah = fn (float $nilai) => number_format($nilai, 2, ',', '.');
        $this->table(
            ['Pelanggan', 'Plafon', 'Piutang', 'Terkirim belum faktur', 'Dipesan belum kirim', 'Eksposur', 'Lewat'],
            $lewat->map(fn (array $isi) => [
                $isi['pelanggan']->nama,
                $rupiah($isi['plafon']),
                $rupiah($isi['piutang']),
                $rupiah($isi['terkirim_belum_faktur']),
                $rupiah($isi['dipesan_belum_kirim']),
                $rupiah($isi['total']),
                $rupiah($isi['total'] - $isi['plafon']),
            ])->values()->all()
        );
        $this->info($lewat->count() . ' pelanggan melewati plafon.');

        return self::SUCCESS;
    }
}
