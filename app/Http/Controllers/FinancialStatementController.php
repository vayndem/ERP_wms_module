<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnis;
use Illuminate\Database\QueryException;
use App\Models\BaganAkun;
use App\Http\Requests\SimpanCatatanLaporanKeuanganRequest;
use App\Http\Requests\StorePerhitunganPajakPenghasilanRequest;
use App\Models\PerhitunganPajakPenghasilan;
use App\Services\CalkService;
use App\Services\FinancialStatementService;
use App\Services\PajakPenghasilanService;
use App\Services\RekonsiliasiFiskalService;
use App\Exports\FinancialStatementExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

class FinancialStatementController extends Controller
{
    public function __construct(
        private FinancialStatementService $statements,
        private RekonsiliasiFiskalService $fiskal,
        private PajakPenghasilanService $pph,
        private CalkService $calk,
    ) {}

    private function fiskalSections(array $data, bool $formatted): array
    {
        $uang = fn ($nilai) => $formatted ? 'Rp ' . \App\Support\Rupiah::angka($nilai) : (float) $nilai;
        $baris = fn ($rows, string $kolom) => collect($rows)->map(fn ($row) => [
            'nama_akun' => $row['kode_akun'] . ' — ' . $row['nama_akun'],
            'jumlah' => $uang($row[$kolom]),
        ]);

        return [
            ['label' => 'Laba (Rugi) Komersial', 'rows' => collect([[
                'nama_akun' => 'Laba komersial sebelum pajak',
                'jumlah' => $uang($data['laba_komersial']),
            ]]), 'subtotal' => null],
            ['label' => 'Koreksi Positif — Beda Tetap', 'rows' => $baris($data['beda_tetap_positif'], 'koreksi'),
                'subtotal' => ['nama_akun' => 'Subtotal', 'jumlah' => $uang($data['total_koreksi_positif'])]],
            ['label' => 'Koreksi Negatif — Beda Tetap', 'rows' => $baris($data['beda_tetap_negatif'], 'koreksi'),
                'subtotal' => ['nama_akun' => 'Subtotal', 'jumlah' => $uang($data['total_koreksi_negatif'])]],
            ['label' => 'Beda Waktu (menunggu jadwal penyusutan fiskal)', 'rows' => $baris($data['beda_waktu'], 'jumlah'),
                'subtotal' => ['nama_akun' => 'Koreksi diterapkan', 'jumlah' => $uang($data['total_koreksi_beda_waktu'])]],
        ];
    }

    public function pajakPenghasilan(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $tahun = (int) ($request->input('tahun_pajak') ?: today()->year);
        $peredaranBruto = (float) ($request->input('peredaran_bruto') ?: 0);
        $data = $this->pph->hitung($tahun, $peredaranBruto);
        $riwayat = PerhitunganPajakPenghasilan::with('jurnal')->orderByDesc('tahun_pajak')->limit(10)->get();
        $tersimpan = $riwayat->firstWhere('tahun_pajak', $tahun);

        return view('financial_statements.pajak-penghasilan', compact('tahun', 'peredaranBruto', 'data', 'riwayat', 'tersimpan'));
    }

    public function postingPajakPenghasilan(StorePerhitunganPajakPenghasilanRequest $request)
    {
        try {
            $perhitungan = $this->pph->posting(
                (int) $request->validated('tahun_pajak'),
                (float) $request->validated('peredaran_bruto'),
                $request->validated('posting_date'),
            );
        } catch (QueryException $exception) {
            throw $exception;
        } catch (AturanBisnis $exception) {
            return back()->withErrors($exception->getMessage())->withInput();
        }

        return redirect()
            ->route('financial-statements.pajak-penghasilan', [
                'tahun_pajak' => $perhitungan->tahun_pajak,
                'peredaran_bruto' => $perhitungan->peredaran_bruto,
            ])
            ->with('success', "Jurnal PPh Badan tahun {$perhitungan->tahun_pajak} diposting ({$perhitungan->jurnal->no_jurnal}).");
    }

    public function rekonsiliasiFiskal(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $from = $this->parseDate($request->input('from'), today()->startOfYear());
        $to = $this->parseDate($request->input('to'), today());
        $data = $this->fiskal->reconcile($from, $to);

        return view('financial_statements.rekonsiliasi-fiskal', compact('from', 'to', 'data'));
    }

    public function rekonsiliasiFiskalPdf(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $from = $this->parseDate($request->input('from'), today()->startOfYear());
        $to = $this->parseDate($request->input('to'), today());
        $data = $this->fiskal->reconcile($from, $to);

        return Pdf::loadView('reports.financial-statement-pdf', [
            'title' => 'Rekonsiliasi Fiskal ' . $from->format('d-m-Y') . ' s.d. ' . $to->format('d-m-Y'),
            'columns' => [
                ['key' => 'nama_akun', 'label' => 'Keterangan', 'align' => 'left'],
                ['key' => 'jumlah', 'label' => 'Jumlah', 'align' => 'right'],
            ],
            'sections' => $this->fiskalSections($data, true),
            'footer' => 'Laba (Rugi) Fiskal: Rp ' . \App\Support\Rupiah::angka($data['laba_fiskal']),
            'generatedAt' => now(),
        ])->stream('rekonsiliasi-fiskal.pdf');
    }

    public function rekonsiliasiFiskalExcel(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $from = $this->parseDate($request->input('from'), today()->startOfYear());
        $to = $this->parseDate($request->input('to'), today());
        $data = $this->fiskal->reconcile($from, $to);

        return Excel::download(
            new FinancialStatementExport(
                [['key' => 'nama_akun', 'label' => 'Keterangan'], ['key' => 'jumlah', 'label' => 'Jumlah']],
                $this->fiskalSections($data, false),
                'Laba (Rugi) Fiskal: ' . number_format($data['laba_fiskal'], 2, ',', '.')
            ),
            'rekonsiliasi-fiskal-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    public function neracaSaldo(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $asOf = $this->parseDate($request->input('as_of'), today());
        $data = $this->statements->trialBalance($asOf);

        return view('financial_statements.neraca-saldo', compact('asOf', 'data'));
    }

    public function neracaSaldoPdf(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $asOf = $this->parseDate($request->input('as_of'), today());
        $data = $this->statements->trialBalance($asOf);

        $rows = $data['rows']->map(fn ($row) => [
            'kode_akun' => $row['account']->kode_akun,
            'nama_akun' => $row['account']->nama_akun,
            'debit' => 'Rp ' . \App\Support\Rupiah::angka($row['debit']),
            'kredit' => 'Rp ' . \App\Support\Rupiah::angka($row['kredit']),
        ]);

        return Pdf::loadView('reports.financial-statement-pdf', [
            'title' => 'Neraca Saldo per ' . $asOf->format('d-m-Y'),
            'columns' => [
                ['key' => 'kode_akun', 'label' => 'Kode Akun', 'align' => 'left'],
                ['key' => 'nama_akun', 'label' => 'Nama Akun', 'align' => 'left'],
                ['key' => 'debit', 'label' => 'Debit', 'align' => 'right'],
                ['key' => 'kredit', 'label' => 'Kredit', 'align' => 'right'],
            ],
            'sections' => [
                ['label' => null, 'rows' => $rows, 'subtotal' => [
                    'nama_akun' => 'Total',
                    'debit' => 'Rp ' . \App\Support\Rupiah::angka($data['total_debit']),
                    'kredit' => 'Rp ' . \App\Support\Rupiah::angka($data['total_kredit']),
                ]],
            ],
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait')->stream('neraca-saldo.pdf');
    }

    public function neracaSaldoExcel(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $asOf = $this->parseDate($request->input('as_of'), today());
        $data = $this->statements->trialBalance($asOf);

        $rows = $data['rows']->map(fn ($row) => [
            'kode_akun' => $row['account']->kode_akun,
            'nama_akun' => $row['account']->nama_akun,
            'debit' => (float) $row['debit'],
            'kredit' => (float) $row['kredit'],
        ]);

        $columns = [
            ['key' => 'kode_akun', 'label' => 'Kode Akun'],
            ['key' => 'nama_akun', 'label' => 'Nama Akun'],
            ['key' => 'debit', 'label' => 'Debit'],
            ['key' => 'kredit', 'label' => 'Kredit'],
        ];
        $sections = [
            ['label' => null, 'rows' => $rows, 'subtotal' => [
                'nama_akun' => 'Total',
                'debit' => (float) $data['total_debit'],
                'kredit' => (float) $data['total_kredit'],
            ]],
        ];

        return Excel::download(new FinancialStatementExport($columns, $sections), 'neraca-saldo-' . $asOf->format('Ymd') . '.xlsx');
    }

    public function bukuBesar(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $accounts = BaganAkun::orderBy('kode_akun')->get();
        $from = $this->parseDate($request->input('from'), today()->startOfMonth());
        $to = $this->parseDate($request->input('to'), today());
        $account = null;
        $data = null;

        if ($request->filled('coa_id')) {
            $account = BaganAkun::find($request->integer('coa_id'));
            if ($account) {
                $data = $this->statements->generalLedger($account, $from, $to);
            }
        }

        return view('financial_statements.buku-besar', compact('accounts', 'account', 'from', 'to', 'data'));
    }

    public function bukuBesarPdf(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $account = BaganAkun::findOrFail($request->integer('coa_id'));
        $from = $this->parseDate($request->input('from'), today()->startOfMonth());
        $to = $this->parseDate($request->input('to'), today());
        $data = $this->statements->generalLedger($account, $from, $to);

        $rows = $data['rows']->map(fn ($row) => [
            'tanggal' => $row['tanggal']->format('d-m-Y'),
            'no_jurnal' => $row['no_jurnal'],
            'keterangan' => $row['keterangan'] ?: '-',
            'debit' => 'Rp ' . \App\Support\Rupiah::angka($row['debit']),
            'kredit' => 'Rp ' . \App\Support\Rupiah::angka($row['kredit']),
            'balance' => 'Rp ' . \App\Support\Rupiah::angka($row['balance']),
        ]);

        return Pdf::loadView('reports.financial-statement-pdf', [
            'title' => "Buku Besar {$account->kode_akun} - {$account->nama_akun}",
            'columns' => [
                ['key' => 'tanggal', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'no_jurnal', 'label' => 'No Jurnal', 'align' => 'left'],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'align' => 'left'],
                ['key' => 'debit', 'label' => 'Debit', 'align' => 'right'],
                ['key' => 'kredit', 'label' => 'Kredit', 'align' => 'right'],
                ['key' => 'balance', 'label' => 'Saldo', 'align' => 'right'],
            ],
            'sections' => [
                ['label' => 'Saldo Awal: Rp ' . \App\Support\Rupiah::angka($data['opening_balance']), 'rows' => $rows, 'subtotal' => [
                    'keterangan' => 'Saldo Akhir',
                    'balance' => 'Rp ' . \App\Support\Rupiah::angka($data['closing_balance']),
                ]],
            ],
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait')->stream('buku-besar.pdf');
    }

    public function bukuBesarExcel(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $account = BaganAkun::findOrFail($request->integer('coa_id'));
        $from = $this->parseDate($request->input('from'), today()->startOfMonth());
        $to = $this->parseDate($request->input('to'), today());
        $data = $this->statements->generalLedger($account, $from, $to);

        $rows = $data['rows']->map(fn ($row) => [
            'tanggal' => $row['tanggal']->format('d-m-Y'),
            'no_jurnal' => $row['no_jurnal'],
            'keterangan' => $row['keterangan'] ?: '-',
            'debit' => (float) $row['debit'],
            'kredit' => (float) $row['kredit'],
            'balance' => (float) $row['balance'],
        ]);

        $columns = [
            ['key' => 'tanggal', 'label' => 'Tanggal'],
            ['key' => 'no_jurnal', 'label' => 'No Jurnal'],
            ['key' => 'keterangan', 'label' => 'Keterangan'],
            ['key' => 'debit', 'label' => 'Debit'],
            ['key' => 'kredit', 'label' => 'Kredit'],
            ['key' => 'balance', 'label' => 'Saldo'],
        ];
        $sections = [
            ['label' => 'Saldo Awal: ' . \App\Support\Rupiah::angka($data['opening_balance']), 'rows' => $rows, 'subtotal' => [
                'keterangan' => 'Saldo Akhir',
                'balance' => (float) $data['closing_balance'],
            ]],
        ];

        return Excel::download(new FinancialStatementExport($columns, $sections), "buku-besar-{$account->kode_akun}-" . now()->format('Ymd') . '.xlsx');
    }

    public function labaRugi(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $from = $this->parseDate($request->input('from'), today()->startOfMonth());
        $to = $this->parseDate($request->input('to'), today());
        $data = $this->statements->incomeStatement($from, $to);

        return view('financial_statements.laba-rugi', compact('from', 'to', 'data'));
    }

    public function labaRugiPdf(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $from = $this->parseDate($request->input('from'), today()->startOfMonth());
        $to = $this->parseDate($request->input('to'), today());
        $data = $this->statements->incomeStatement($from, $to);

        $mapRows = fn ($rows) => $rows->map(fn ($row) => [
            'kode_akun' => $row['account']->kode_akun,
            'nama_akun' => $row['account']->nama_akun,
            'jumlah' => 'Rp ' . \App\Support\Rupiah::angka($row['amount']),
        ]);

        return Pdf::loadView('reports.financial-statement-pdf', [
            'title' => 'Laba Rugi periode ' . $from->format('d-m-Y') . ' s/d ' . $to->format('d-m-Y'),
            'columns' => [
                ['key' => 'kode_akun', 'label' => 'Kode Akun', 'align' => 'left'],
                ['key' => 'nama_akun', 'label' => 'Nama Akun', 'align' => 'left'],
                ['key' => 'jumlah', 'label' => 'Jumlah', 'align' => 'right'],
            ],
            'sections' => [
                ['label' => 'Pendapatan', 'rows' => $mapRows($data['pendapatan']), 'subtotal' => [
                    'nama_akun' => 'Total Pendapatan',
                    'jumlah' => 'Rp ' . \App\Support\Rupiah::angka($data['total_pendapatan']),
                ]],
                ['label' => 'Beban', 'rows' => $mapRows($data['beban']), 'subtotal' => [
                    'nama_akun' => 'Total Beban',
                    'jumlah' => 'Rp ' . \App\Support\Rupiah::angka($data['total_beban']),
                ]],
            ],
            'footer' => 'Laba (Rugi) Bersih: Rp ' . \App\Support\Rupiah::angka($data['laba_bersih']),
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait')->stream('laba-rugi.pdf');
    }

    public function labaRugiExcel(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $from = $this->parseDate($request->input('from'), today()->startOfMonth());
        $to = $this->parseDate($request->input('to'), today());
        $data = $this->statements->incomeStatement($from, $to);

        $mapRows = fn ($rows) => $rows->map(fn ($row) => [
            'kode_akun' => $row['account']->kode_akun,
            'nama_akun' => $row['account']->nama_akun,
            'jumlah' => (float) $row['amount'],
        ]);

        $columns = [
            ['key' => 'kode_akun', 'label' => 'Kode Akun'],
            ['key' => 'nama_akun', 'label' => 'Nama Akun'],
            ['key' => 'jumlah', 'label' => 'Jumlah'],
        ];
        $sections = [
            ['label' => 'Pendapatan', 'rows' => $mapRows($data['pendapatan']), 'subtotal' => [
                'nama_akun' => 'Total Pendapatan',
                'jumlah' => (float) $data['total_pendapatan'],
            ]],
            ['label' => 'Beban', 'rows' => $mapRows($data['beban']), 'subtotal' => [
                'nama_akun' => 'Total Beban',
                'jumlah' => (float) $data['total_beban'],
            ]],
        ];
        $footer = 'Laba (Rugi) Bersih: ' . \App\Support\Rupiah::angka($data['laba_bersih']);

        return Excel::download(new FinancialStatementExport($columns, $sections, $footer), 'laba-rugi-' . now()->format('Ymd') . '.xlsx');
    }

    private function arusKasData(Request $request): array
    {
        $from = $this->parseDate($request->input('from'), today()->startOfYear());
        $to = $this->parseDate($request->input('to'), today());

        return [$from, $to, $this->statements->cashFlow($from, $to)];
    }

    private function arusKasSections(array $data, bool $formatted): array
    {
        $label = [
            'OPERASI' => 'Arus Kas dari Aktivitas Operasi',
            'INVESTASI' => 'Arus Kas dari Aktivitas Investasi',
            'PENDANAAN' => 'Arus Kas dari Aktivitas Pendanaan',
        ];
        $uang = fn ($nilai) => $formatted ? 'Rp ' . \App\Support\Rupiah::angka($nilai) : (float) $nilai;

        return $data['sections']->map(fn ($section) => [
            'label' => $label[$section['kelompok']],
            'rows' => $section['rows']->map(fn ($row) => [
                'nama_akun' => $row['account']?->nama_akun ?? 'Tanpa akun lawan',
                'jumlah' => $uang($row['amount']),
            ]),
            'subtotal' => ['nama_akun' => 'Subtotal', 'jumlah' => $uang($section['subtotal'])],
        ])->push([
            'label' => 'Rekonsiliasi Saldo Kas',
            'rows' => collect([
                ['nama_akun' => 'Saldo kas awal', 'jumlah' => $uang($data['saldo_awal'])],
                ['nama_akun' => 'Kenaikan (penurunan) kas bersih', 'jumlah' => $uang($data['arus_bersih'])],
                ['nama_akun' => 'Saldo kas akhir menurut buku besar', 'jumlah' => $uang($data['saldo_akhir_buku'])],
            ]),
            'subtotal' => ['nama_akun' => 'Saldo kas akhir', 'jumlah' => $uang($data['saldo_akhir'])],
        ])->all();
    }

    public function arusKas(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->arusKasData($request);

        return view('financial_statements.arus-kas', compact('from', 'to', 'data'));
    }

    public function arusKasPdf(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->arusKasData($request);

        return Pdf::loadView('reports.financial-statement-pdf', [
            'title' => 'Laporan Arus Kas ' . $from->format('d-m-Y') . ' s.d. ' . $to->format('d-m-Y'),
            'columns' => [
                ['key' => 'nama_akun', 'label' => 'Keterangan', 'align' => 'left'],
                ['key' => 'jumlah', 'label' => 'Jumlah', 'align' => 'right'],
            ],
            'sections' => $this->arusKasSections($data, true),
            'footer' => null,
            'generatedAt' => now(),
        ])->stream('laporan-arus-kas.pdf');
    }

    public function arusKasExcel(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->arusKasData($request);

        return Excel::download(
            new FinancialStatementExport(
                [['key' => 'nama_akun', 'label' => 'Keterangan'], ['key' => 'jumlah', 'label' => 'Jumlah']],
                $this->arusKasSections($data, false)
            ),
            'laporan-arus-kas-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    private function perubahanEkuitasData(Request $request): array
    {
        $from = $this->parseDate($request->input('from'), today()->startOfYear());
        $to = $this->parseDate($request->input('to'), today());

        return [$from, $to, $this->statements->changesInEquity($from, $to)];
    }

    private function perubahanEkuitasKolom(): array
    {
        return [
            ['key' => 'nama', 'label' => 'Komponen Ekuitas', 'align' => 'left'],
            ['key' => 'saldo_awal', 'label' => 'Saldo Awal', 'align' => 'right'],
            ['key' => 'setoran', 'label' => 'Penambahan', 'align' => 'right'],
            ['key' => 'penarikan', 'label' => 'Pengurangan', 'align' => 'right'],
            ['key' => 'laba_bersih', 'label' => 'Laba (Rugi) Periode', 'align' => 'right'],
            ['key' => 'saldo_akhir', 'label' => 'Saldo Akhir', 'align' => 'right'],
        ];
    }

    private function perubahanEkuitasSections(array $data, bool $formatted): array
    {
        $uang = fn ($nilai) => $formatted ? 'Rp ' . \App\Support\Rupiah::angka($nilai) : (float) $nilai;

        $sections = [[
            'label' => 'Komponen Ekuitas',
            'rows' => $data['komponen']->map(fn ($row) => [
                'nama' => $row['nama'],
                'saldo_awal' => $uang($row['saldo_awal']),
                'setoran' => $uang($row['setoran']),
                'penarikan' => $uang($row['penarikan']),
                'laba_bersih' => $uang($row['laba_bersih']),
                'saldo_akhir' => $uang($row['saldo_akhir']),
            ]),
            'subtotal' => [
                'nama' => 'Total Ekuitas',
                'saldo_awal' => $uang($data['total_saldo_awal']),
                'setoran' => $uang($data['total_setoran']),
                'penarikan' => $uang($data['total_penarikan']),
                'laba_bersih' => $uang($data['total_laba_bersih']),
                'saldo_akhir' => $uang($data['total_saldo_akhir']),
            ],
        ]];

        $baris = fn (string $nama, $nilai) => [
            'nama' => $nama,
            'saldo_awal' => '',
            'setoran' => '',
            'penarikan' => '',
            'laba_bersih' => '',
            'saldo_akhir' => $uang($nilai),
        ];

        $rekonsiliasi = collect([
            $baris('Ekuitas akhir menurut laporan ini', $data['total_saldo_akhir']),
            $baris('Ekuitas akhir menurut neraca', $data['saldo_akhir_buku']),
        ]);

        if (abs($data['selisih']) >= 0.01) {
            $rekonsiliasi->push($baris('Selisih', $data['selisih']));
        }

        $sections[] = ['label' => 'Rekonsiliasi dengan Neraca', 'rows' => $rekonsiliasi, 'subtotal' => null];

        return $sections;
    }

    public function perubahanEkuitas(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->perubahanEkuitasData($request);

        return view('financial_statements.perubahan-ekuitas', compact('from', 'to', 'data'));
    }

    public function perubahanEkuitasPdf(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->perubahanEkuitasData($request);

        return Pdf::loadView('reports.financial-statement-pdf', [
            'title' => 'Laporan Perubahan Ekuitas ' . $from->format('d-m-Y') . ' s.d. ' . $to->format('d-m-Y'),
            'columns' => $this->perubahanEkuitasKolom(),
            'sections' => $this->perubahanEkuitasSections($data, true),
            'footer' => null,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->stream('laporan-perubahan-ekuitas.pdf');
    }

    public function perubahanEkuitasExcel(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->perubahanEkuitasData($request);

        return Excel::download(
            new FinancialStatementExport(
                $this->perubahanEkuitasKolom(),
                $this->perubahanEkuitasSections($data, false)
            ),
            'laporan-perubahan-ekuitas-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    private function calkData(Request $request): array
    {
        $from = $this->parseDate($request->input('from'), today()->startOfYear());
        $to = $this->parseDate($request->input('to'), today());

        return [$from, $to, $this->calk->susun($from, $to)];
    }

    private function calkSections(array $data, bool $formatted): array
    {
        $uang = fn ($nilai) => $formatted ? 'Rp ' . \App\Support\Rupiah::angka($nilai) : (float) $nilai;

        $sections = [];

        foreach ($data['naratif'] as $bagian) {
            $teks = trim((string) $bagian['isi']);

            $sections[] = [
                'label' => $bagian['judul'],
                'rows' => collect(preg_split('/\R/', $teks === '' ? 'Belum diisi.' : $teks))
                    ->map(fn ($baris) => trim($baris))
                    ->filter(fn ($baris) => $baris !== '')
                    ->map(fn ($baris) => ['nama_akun' => $baris, 'jumlah' => ''])
                    ->values(),
                'subtotal' => null,
            ];
        }

        foreach ($data['rincian'] as $bagian) {
            $sections[] = [
                'label' => $bagian['judul'],
                'rows' => $bagian['baris']->map(fn ($baris) => [
                    'nama_akun' => $baris['label'] . (isset($baris['catatan']) ? ' (' . $baris['catatan'] . ')' : ''),
                    'jumlah' => $uang($baris['nilai']),
                ]),
                'subtotal' => ['nama_akun' => 'Jumlah', 'jumlah' => $uang($bagian['total'])],
            ];
        }

        return $sections;
    }

    public function calk(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->calkData($request);

        return view('financial_statements.calk', compact('from', 'to', 'data'));
    }

    public function simpanCalk(SimpanCatatanLaporanKeuanganRequest $request)
    {
        $from = $this->parseDate($request->input('from'), today()->startOfYear());
        $to = $this->parseDate($request->input('to'), today());

        $this->calk->simpan($from, $to, $request->validated(), $request->user()?->id);

        return redirect()
            ->route('financial-statements.calk', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')])
            ->with('success', 'Catatan atas laporan keuangan tersimpan.');
    }

    public function calkPdf(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->calkData($request);

        return Pdf::loadView('reports.financial-statement-pdf', [
            'title' => 'Catatan atas Laporan Keuangan ' . $from->format('d-m-Y') . ' s.d. ' . $to->format('d-m-Y'),
            'columns' => [
                ['key' => 'nama_akun', 'label' => 'Keterangan', 'align' => 'left'],
                ['key' => 'jumlah', 'label' => 'Jumlah', 'align' => 'right'],
            ],
            'sections' => $this->calkSections($data, true),
            'footer' => null,
            'generatedAt' => now(),
        ])->stream('catatan-atas-laporan-keuangan.pdf');
    }

    public function calkExcel(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        [$from, $to, $data] = $this->calkData($request);

        return Excel::download(
            new FinancialStatementExport(
                [['key' => 'nama_akun', 'label' => 'Keterangan'], ['key' => 'jumlah', 'label' => 'Jumlah']],
                $this->calkSections($data, false)
            ),
            'catatan-atas-laporan-keuangan-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    public function neraca(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $asOf = $this->parseDate($request->input('as_of'), today());
        $data = $this->statements->balanceSheet($asOf);

        return view('financial_statements.neraca', compact('asOf', 'data'));
    }

    public function neracaPdf(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $asOf = $this->parseDate($request->input('as_of'), today());
        $data = $this->statements->balanceSheet($asOf);

        $mapRows = fn ($rows) => $rows->map(fn ($row) => [
            'kode_akun' => $row['account']->kode_akun,
            'nama_akun' => $row['account']->nama_akun,
            'jumlah' => 'Rp ' . \App\Support\Rupiah::angka($row['amount']),
        ]);

        $ekuitasRows = $mapRows($data['ekuitas'])->push([
            'kode_akun' => '-',
            'nama_akun' => 'Laba Ditahan Berjalan (belum ditutup buku)',
            'jumlah' => 'Rp ' . \App\Support\Rupiah::angka($data['laba_ditahan_berjalan']),
        ]);

        return Pdf::loadView('reports.financial-statement-pdf', [
            'title' => 'Neraca per ' . $asOf->format('d-m-Y'),
            'columns' => [
                ['key' => 'kode_akun', 'label' => 'Kode Akun', 'align' => 'left'],
                ['key' => 'nama_akun', 'label' => 'Nama Akun', 'align' => 'left'],
                ['key' => 'jumlah', 'label' => 'Jumlah', 'align' => 'right'],
            ],
            'sections' => [
                ['label' => 'Aset', 'rows' => $mapRows($data['aset']), 'subtotal' => [
                    'nama_akun' => 'Total Aset',
                    'jumlah' => 'Rp ' . \App\Support\Rupiah::angka($data['total_aset']),
                ]],
                ['label' => 'Liabilitas', 'rows' => $mapRows($data['liabilitas']), 'subtotal' => [
                    'nama_akun' => 'Total Liabilitas',
                    'jumlah' => 'Rp ' . \App\Support\Rupiah::angka($data['total_liabilitas']),
                ]],
                ['label' => 'Ekuitas', 'rows' => $ekuitasRows, 'subtotal' => [
                    'nama_akun' => 'Total Ekuitas',
                    'jumlah' => 'Rp ' . \App\Support\Rupiah::angka($data['total_ekuitas']),
                ]],
            ],
            'footer' => 'Total Liabilitas + Ekuitas: Rp ' . \App\Support\Rupiah::angka($data['total_liabilitas'] + $data['total_ekuitas']),
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait')->stream('neraca.pdf');
    }

    public function neracaExcel(Request $request)
    {
        $this->authorize('viewFinancialStatements');

        $asOf = $this->parseDate($request->input('as_of'), today());
        $data = $this->statements->balanceSheet($asOf);

        $mapRows = fn ($rows) => $rows->map(fn ($row) => [
            'kode_akun' => $row['account']->kode_akun,
            'nama_akun' => $row['account']->nama_akun,
            'jumlah' => (float) $row['amount'],
        ]);

        $ekuitasRows = $mapRows($data['ekuitas'])->push([
            'kode_akun' => '-',
            'nama_akun' => 'Laba Ditahan Berjalan (belum ditutup buku)',
            'jumlah' => (float) $data['laba_ditahan_berjalan'],
        ]);

        $columns = [
            ['key' => 'kode_akun', 'label' => 'Kode Akun'],
            ['key' => 'nama_akun', 'label' => 'Nama Akun'],
            ['key' => 'jumlah', 'label' => 'Jumlah'],
        ];
        $sections = [
            ['label' => 'Aset', 'rows' => $mapRows($data['aset']), 'subtotal' => [
                'nama_akun' => 'Total Aset',
                'jumlah' => (float) $data['total_aset'],
            ]],
            ['label' => 'Liabilitas', 'rows' => $mapRows($data['liabilitas']), 'subtotal' => [
                'nama_akun' => 'Total Liabilitas',
                'jumlah' => (float) $data['total_liabilitas'],
            ]],
            ['label' => 'Ekuitas', 'rows' => $ekuitasRows, 'subtotal' => [
                'nama_akun' => 'Total Ekuitas',
                'jumlah' => (float) $data['total_ekuitas'],
            ]],
        ];
        $footer = 'Total Liabilitas + Ekuitas: ' . \App\Support\Rupiah::angka($data['total_liabilitas'] + $data['total_ekuitas']);

        return Excel::download(new FinancialStatementExport($columns, $sections, $footer), 'neraca-' . $asOf->format('Ymd') . '.xlsx');
    }

    private function parseDate(?string $value, Carbon $default): Carbon
    {
        if (!$value) {
            return $default;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Exception) {
            return $default;
        }
    }
}
