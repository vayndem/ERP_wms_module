@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Stock Opname</h3>
                <p class="text-base-content/60">Hitung fisik, approval accounting, lalu posting stok dan jurnal.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @can('create', App\Models\StockOpname::class)
                    <a class="btn btn-primary" href="{{ route('stock-opname.create') }}"><i class="fa-solid fa-plus"></i> Buat Opname</a>
                @endcan
                <a class="btn btn-success" href="{{ route('stock-opname.export.excel') }}"><i class="fa-solid fa-file-excel"></i> Export Excel Opname</a>
            </div>
        </div>

        <div class="card border border-base-300 bg-base-100 shadow-sm"
            x-data="stockOpnameDataTable({
                url: '{{ route('stock-opname.index') }}',
                reportUrl: '{{ route('stock-opname.report.pdf') }}',
                defaultOrderColumn: 1, defaultOrderDir: 'desc',
                columns: [
                    { data: 'number' }, { data: 'cutoff_at' }, { data: 'warehouse_name' },
                    { data: 'details_count' }, { data: 'status' }, { data: 'aksi', orderable: false, searchable: false },
                ],
            })">
            <div class="wms-bilah">
                <div class="wms-bilah-alat">
                    <label class="input input-bordered flex w-full max-w-xs items-center gap-2">
                        <i class="fa-solid fa-magnifying-glass text-base-content/40"></i>
                        <input type="search" class="grow" placeholder="Cari opname..." x-model="search">
                    </label>
                    <div class="wms-ekspor">
                        <a aria-label="Unduh PDF" :href="buildReportUrl()" target="_blank" rel="noopener" class="btn btn-error btn-sm">
                            <i class="fa-solid fa-file-pdf"></i> <span class="wms-teks">PDF</span></a>
                        <a aria-label="Unduh Excel" :href="buildReportUrl('excel')" target="_blank" rel="noopener" class="btn btn-success btn-sm">
                            <i class="fa-solid fa-file-excel"></i> <span class="wms-teks">Excel</span></a>
                    </div>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="table tabel-tumpuk">
                    <thead>
                        <tr>
                            <th class="cursor-pointer select-none" @click="sortBy(0)">Nomor</th>
                            <th class="cursor-pointer select-none" @click="sortBy(1)">Cut-off</th>
                            <th class="cursor-pointer select-none" @click="sortBy(2)">Gudang</th>
                            <th class="text-center">Item</th>
                            <th class="cursor-pointer select-none" @click="sortBy(4)">Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.tabel-status', ['kolom' => 6])
                        <template x-for="row in rows" :key="row.id">
                            <tr>
                                <td data-label="Nomor" class="font-semibold text-primary" x-text="row.number"></td>
                                <td data-label="Cut-off" x-text="formatWaktu(row.cutoff_at)"></td>
                                <td data-label="Gudang" x-text="row.warehouse_name"></td>
                                <td data-label="Item" class="text-center" x-text="row.details_count"></td>
                                <td data-label="Status">
                                    <span class="badge"
                                        :class="{
                                            'badge-neutral': row.status === 'DRAFT',
                                            'badge-error': row.status === 'REJECTED',
                                            'badge-warning': row.status === 'SUBMITTED',
                                            'badge-info': row.status === 'APPROVED',
                                            'badge-success': row.status === 'POSTED',
                                            'badge-ghost': row.status === 'CANCELLED',
                                        }" x-text="labelKode(row.status)"></span>
                                </td>
                                <td data-label="Aksi" class="text-end">
                                    <x-aksi-baris :utama="[
                                        ['label' => 'Submit', 'nada' => 'utama', 'tampil' => 'row.can_submit', 'klik' => 'runAction(row.id, \'submit\')', 'tanya' => '\'Submit stock opname ini?\''],
                                        ['label' => 'Isi harga & konfirmasi', 'nada' => 'utama', 'tampil' => 'row.can_approve', 'klik' => 'window.location.assign(`' . url('stock-opname') . '/${row.id}`)'],
                                        ['label' => 'Posting', 'nada' => 'utama', 'tampil' => 'row.can_post', 'klik' => 'runAction(row.id, \'post\')', 'tanya' => '\'Posting stock opname ini?\''],
                                        ['label' => 'Lihat', 'klik' => 'showDetail(row.id)'],
                                    ]" :lainnya="[
                                        ['label' => 'Ubah', 'nada' => 'netral', 'tampil' => 'row.can_update', 'klik' => 'window.location.assign(`' . url('stock-opname') . '/${row.id}/edit`)'],
                                        ['label' => 'Halaman lengkap', 'nada' => 'netral', 'klik' => 'window.location.assign(`' . url('stock-opname') . '/${row.id}`)'],
                                        ['label' => 'Cetak PDF', 'nada' => 'netral', 'klik' => 'window.open(`' . url('stock-opname') . '/${row.id}/pdf`, \'_blank\')'],
                                        ['label' => 'Tolak', 'tampil' => 'row.can_reject', 'klik' => 'rejectWithNote(row.id)'],
                                        ['label' => 'Hitung ulang', 'nada' => 'netral', 'tampil' => 'row.can_recount', 'klik' => 'runAction(row.id, \'recount\')', 'tanya' => '\'Hitung ulang opname ini? Stok sistem diambil lagi dan konfirmasi dikosongkan.\''],
                                        ['label' => 'Batalkan', 'tampil' => 'row.can_cancel', 'klik' => 'cancelWithNote(row.id)'],
                                        ['label' => 'Hapus', 'tampil' => 'row.can_delete', 'klik' => 'runAction(row.id, \'delete\', true)', 'tanya' => '\'Hapus stock opname ini?\''],
                                    ]" />
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-base-300 p-4 text-sm">
                <span class="text-base-content/60">
                    Menampilkan <span x-text="rangeStart"></span>–<span x-text="rangeEnd"></span> dari
                    <span x-text="recordsFiltered"></span> data
                </span>
                <div class="join">
                    <button type="button" class="join-item btn btn-sm" :disabled="currentPage === 0" @click="goToPage(currentPage - 1)">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <button type="button" class="join-item btn btn-sm btn-disabled" x-text="`${currentPage + 1} / ${pageCount}`"></button>
                    <button type="button" class="join-item btn btn-sm" :disabled="currentPage >= pageCount - 1" @click="goToPage(currentPage + 1)">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('stockOpnameDataTable', (config) => {
                const base = window.wmsDataTable(config);
                return window.wmsExtend(base, {
                    async runAction(id, action, isDelete = false) {
                        try {
                            const url = isDelete ? `{{ url('stock-opname') }}/${id}` : `{{ url('stock-opname') }}/${id}/${action}`;
                            const response = await fetch(url, isDelete ? {
                                method: 'DELETE',
                                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                            } : {
                                method: 'POST',
                                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                                body: JSON.stringify({}),
                            });
                            const data = await response.json().catch(() => ({}));
                            if (!response.ok) { window.AppAlert.error(data.message || 'Proses gagal.'); return; }
                            window.AppAlert.success(data.message);
                            this.fetchData();
                        } catch (error) {
                            window.AppAlert.error('Proses gagal.');
                        }
                    },
                    async rejectWithNote(id) {
                        const result = await window.Swal.fire({
                            title: 'Reject opname?', input: 'textarea', inputLabel: 'Catatan',
                            showCancelButton: true, confirmButtonText: 'Simpan',
                        });
                        if (!result.isConfirmed) return;
                        try {
                            const response = await fetch(`{{ url('stock-opname') }}/${id}/reject`, {
                                method: 'POST',
                                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                                body: JSON.stringify({ approval_note: result.value || '' }),
                            });
                            const data = await response.json().catch(() => ({}));
                            if (!response.ok) { window.AppAlert.error(data.message || 'Proses gagal.'); return; }
                            window.AppAlert.success(data.message);
                            this.fetchData();
                        } catch (error) {
                            window.AppAlert.error('Proses gagal.');
                        }
                    },
                    async cancelWithNote(id) {
                        const result = await window.Swal.fire({
                            title: 'Batalkan opname?', input: 'textarea', inputLabel: 'Alasan wajib diisi',
                            showCancelButton: true, confirmButtonText: 'Batalkan opname', cancelButtonText: 'Kembali',
                            inputValidator: (nilai) => !nilai?.trim() ? 'Alasan wajib diisi' : undefined,
                        });
                        if (!result.isConfirmed) return;
                        try {
                            const response = await fetch(`{{ url('stock-opname') }}/${id}/cancel`, {
                                method: 'POST',
                                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                                body: JSON.stringify({ approval_note: result.value }),
                            });
                            const data = await response.json().catch(() => ({}));
                            if (!response.ok) { window.AppAlert.ajaxError(data); return; }
                            window.AppAlert.success(data.message);
                            this.fetchData();
                        } catch (error) {
                            window.AppAlert.error('Gagal membatalkan opname.');
                        }
                    },
                    async showDetail(id) {
                        try {
                            const response = await fetch(`{{ url('stock-opname') }}/${id}/detail-data`, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                            const r = await response.json();
                            const esc = (value) => { const el = document.createElement('div'); el.textContent = value ?? ''; return el.innerHTML; };
                            const money = (n) => formatRupiah(n || 0);
                            const rows = r.items.map((x, i) => {
                                const tone = x.direction === 'PLUS' ? 'text-success' : (x.direction === 'MINUS' ? 'text-error' : 'text-base-content/50');
                                return `<tr><td data-label="No.">${i + 1}</td><td class="font-semibold" data-label="Barang">${esc(x.name)}</td>
                                    <td class="text-end" data-label="Sistem">${x.system_quantity} ${esc(x.unit)}</td>
                                    <td class="text-end" data-label="Fisik">${x.physical_quantity} ${esc(x.unit)}</td>
                                    <td class="text-end font-bold ${tone}" data-label="Selisih">${x.difference_quantity}</td>
                                    ${r.financial ? `<td class="text-end" data-label="Harga">${money(x.unit_cost)}</td><td class="text-end" data-label="Nilai">${money(x.difference_value)}</td>` : ''}
                                    <td data-label="Alasan">${esc(x.reason || '-')}</td></tr>`;
                            }).join('');
                            window.Swal.fire({
                                title: `Detail ${esc(r.number)}`,
                                width: 'min(1100px, 96vw)',
                                html: `<div class="text-start text-sm text-base-content/60 mb-3">${esc(r.warehouse)} · ${esc(labelKode(r.status))}</div>
                                    <div style="overflow-x:auto"><table class="table table-sm tabel-tumpuk" style="width:100%">
                                    <thead><tr><th>No.</th><th>Barang</th><th class="text-end">Sistem</th>
                                    <th class="text-end">Fisik</th><th class="text-end">Selisih</th>
                                    ${r.financial ? '<th class="text-end">Harga</th><th class="text-end">Nilai</th>' : ''}
                                    <th>Alasan</th></tr></thead><tbody>${rows}</tbody></table></div>`,
                                confirmButtonText: 'Tutup',
                            });
                        } catch (error) {
                            window.AppAlert.error('Gagal memuat detail opname.');
                        }
                    },
                });
            });
        });
    </script>
@endsection
