@extends('layouts.app')

@section('content')
    @php
        $tanggal = fn ($nilai) => $nilai ? \Illuminate\Support\Carbon::parse($nilai)->format('d/m/Y') : '-';
    @endphp
    <div class="content-page">
        <div class="mb-4 flex items-center gap-3">
            <a href="{{ route('reconciliation.index') }}" class="btn btn-ghost border border-base-300"><i class="fa-solid fa-arrow-left"></i></a>
            <div>
                <h3 class="text-2xl font-bold">Detail Rekonsiliasi</h3>
                <p class="text-sm text-base-content/60">{{ [
                    'stock' => 'Stok on hand vs layer', 'stok_gudang' => 'Stok tiap gudang vs lapisannya',
                    'journal' => 'Keseimbangan jurnal', 'jurnal_dokumen' => 'Jurnal tanpa dokumen sumber',
                    'invoice' => 'Sisa tagihan invoice', 'grni' => 'LPB Barang belum ditagih vs saldo GRNI',
                    'ap' => 'Invoice belum lunas vs hutang supplier', 'ar' => 'Faktur penjualan belum lunas vs piutang usaha',
                    'saldo_pelanggan' => 'Saldo pelanggan vs akun uang muka pelanggan',
                    'transit' => 'Persediaan dalam perjalanan', 'wip' => 'Barang dalam proses',
                ][$check] ?? strtoupper($check) }}</p>
            </div>
        </div>
        <div class="card border border-base-300 bg-base-100 shadow-sm">
            <div class="overflow-x-auto">
                <table class="table tabel-tumpuk">
                    <thead>
                        <tr>
                            @if (in_array($check, ['stock', 'stok_gudang'], true))
                                <th>{{ $check === 'stok_gudang' ? 'Barang dan gudang' : 'Barang' }}</th>
                                <th class="text-end">Stok on hand</th>
                                <th class="text-end">Total layer</th>
                                <th class="text-end">Selisih</th>
                                @if ($financial)
                                    <th class="text-end">Nilai persediaan</th>
                                @endif
                            @elseif(in_array($check, ['journal', 'jurnal_dokumen'], true))
                                <th>No jurnal</th>
                                <th>Tanggal</th>
                                <th>Sumber</th>
                                <th>Status</th>
                                @if ($financial)
                                    <th class="text-end">Debit</th>
                                    <th class="text-end">Kredit</th>
                                    <th class="text-end">Selisih</th>
                                @endif
                            @elseif($check === 'grni')
                                <th>No Penerimaan Barang</th>
                                <th>Tanggal</th>
                                <th>No PO</th>
                                @if ($financial)
                                    <th class="text-end">Nilai belum ditagih</th>
                                @endif
                            @elseif(in_array($check, ['ar', 'saldo_pelanggan', 'transit', 'wip'], true))
                                <th>Nomor</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                                @if ($financial)
                                    <th class="text-end">{{ ['ar' => 'Sisa tagihan', 'saldo_pelanggan' => 'Sisa saldo', 'transit' => 'Nilai dalam perjalanan', 'wip' => 'Saldo WIP'][$check] }}</th>
                                @endif
                            @else
                                <th>Invoice</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                                @if ($financial)
                                    <th class="text-end">Total</th>
                                    <th class="text-end">Dibayar</th>
                                    <th class="text-end">Sisa</th>
                                    <th class="text-end">Selisih</th>
                                @endif
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                @if (in_array($check, ['stock', 'stok_gudang'], true))
                                    <td data-label="{{ $check === 'stok_gudang' ? 'Barang dan gudang' : 'Barang' }}" class="font-semibold">{{ $row->nama }}</td>
                                    <td data-label="Stok on hand" class="text-end"><x-angka :n="$row->stok_onhand" :desimal="6" /></td>
                                    <td data-label="Total layer" class="text-end"><x-angka :n="$row->layer_quantity" :desimal="6" /></td>
                                    <td data-label="Selisih" class="text-end"><div class="min-w-0">
                                        <span class="badge {{ abs($row->difference) <= 0.000001 ? 'badge-success' : 'badge-error' }}"><x-angka :n="$row->difference" :desimal="6" /></span>
                                    </div></td>
                                    @if ($financial)
                                        <td data-label="Nilai persediaan" class="text-end">Rp&nbsp;{{ number_format($row->inventory_value, 2, ',', '.') }}</td>
                                    @endif
                                @elseif(in_array($check, ['journal', 'jurnal_dokumen'], true))
                                    <td data-label="No jurnal" class="font-semibold">{{ $row->no_jurnal }}</td>
                                    <td data-label="Tanggal">{{ $tanggal($row->tanggal) }}</td>
                                    <td data-label="Sumber"><div class="min-w-0"><x-kode :nilai="$row->sumber_transaksi" /></div></td>
                                    <td data-label="Status"><div class="min-w-0"><x-kode :nilai="$row->status" /></div></td>
                                    @if ($financial)
                                        <td data-label="Debit" class="text-end">Rp&nbsp;{{ number_format($row->total_debit, 2, ',', '.') }}</td>
                                        <td data-label="Kredit" class="text-end">Rp&nbsp;{{ number_format($row->total_kredit, 2, ',', '.') }}</td>
                                        <td data-label="Selisih" class="text-end"><x-angka :n="$row->difference" :desimal="6" /></td>
                                    @endif
                                @elseif($check === 'grni')
                                    <td data-label="No Penerimaan Barang" class="font-semibold">{{ $row->id_lpb }}</td>
                                    <td data-label="Tanggal">{{ $tanggal($row->tanggal) }}</td>
                                    <td data-label="No PO">{{ $row->no_po }}</td>
                                    @if ($financial)
                                        <td data-label="Nilai belum ditagih" class="text-end">Rp&nbsp;{{ number_format($row->amount, 2, ',', '.') }}</td>
                                    @endif
                                @elseif(in_array($check, ['ar', 'saldo_pelanggan', 'transit', 'wip'], true))
                                    <td data-label="Nomor" class="font-semibold">{{ $row->nomor }}</td>
                                    <td data-label="Tanggal">{{ $tanggal($row->tanggal) }}</td>
                                    <td data-label="Status"><div class="min-w-0"><x-kode :nilai="$row->status" /></div></td>
                                    @if ($financial)
                                        <td data-label="{{ ['ar' => 'Sisa tagihan', 'saldo_pelanggan' => 'Sisa saldo', 'transit' => 'Nilai dalam perjalanan', 'wip' => 'Saldo WIP'][$check] }}" class="text-end">Rp&nbsp;{{ number_format($row->nilai, 2, ',', '.') }}</td>
                                    @endif
                                @else
                                    <td data-label="Invoice" class="font-semibold">{{ $row->no_invoice }}</td>
                                    <td data-label="Tanggal">{{ $tanggal($row->tanggal) }}</td>
                                    <td data-label="Status"><div class="min-w-0"><x-kode :nilai="$row->status" /></div></td>
                                    @if ($financial)
                                        <td data-label="Total" class="text-end">Rp&nbsp;{{ number_format($row->grand_total, 2, ',', '.') }}</td>
                                        <td data-label="Dibayar" class="text-end">Rp&nbsp;{{ number_format($row->total_pembayaran, 2, ',', '.') }}</td>
                                        <td data-label="Sisa" class="text-end">Rp&nbsp;{{ number_format($row->sisa_tagihan, 2, ',', '.') }}</td>
                                        <td data-label="Selisih" class="text-end"><x-angka :n="$row->difference" :desimal="6" /></td>
                                    @endif
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-6 text-center text-base-content/60">Tidak ada data untuk diperiksa.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
