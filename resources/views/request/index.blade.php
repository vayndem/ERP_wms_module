@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Daftar Request</h3>
                <p class="text-base-content/60">Kelola seluruh pengajuan request barang perusahaan</p>
            </div>
            @can('create', App\Models\MaterialRequest::class)
                <button type="button" class="btn btn-primary" onclick="openAjaxModal('{{ route('request.create') }}')">
                    <i class="fa-solid fa-plus"></i> Buat Request Baru
                </button>
            @endcan
        </div>

        <div class="card border border-base-300 bg-base-100 shadow-sm"
            x-data="wmsDataTable({
                url: '{{ route('request.index') }}',
                reportUrl: '{{ route('request.report.pdf') }}',
                extraParams: { status: 'PENDING' },
                columns: [
                    { data: 'no_request' }, { data: 'requester_nama' }, { data: 'status' },
                    { data: 'created_at' }, { data: 'aksi', orderable: false, searchable: false },
                ],
            })"
            @wms:table-refresh.window="fetchData()"
            x-init="if (new URLSearchParams(window.location.search).get('create') === '1') { openAjaxModal('{{ route('request.create') }}'); }">
            <div class="wms-bilah">
                <label class="form-control w-full max-w-xs">
                    <span class="label-text font-semibold text-xs uppercase">Filter Status</span>
                    <select class="select select-bordered select-sm mt-1" x-model="extraParams.status">
                        <option value="">Semua Status</option>
                        <option value="PENDING">Pending</option>
                        <option value="APPROVED">Approved</option>
                        <option value="FULFILLED">Terpenuhi</option>
                        <option value="REJECTED">Rejected</option>
                    </select>
                </label>
                <div class="wms-bilah-alat">
                    <label class="input input-bordered flex w-full max-w-xs items-center gap-2">
                        <i class="fa-solid fa-magnifying-glass text-base-content/40"></i>
                        <input type="search" class="grow" placeholder="Cari request..." x-model="search">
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
                <table class="table">
                    <thead>
                        <tr>
                            <th class="w-8"></th>
                            <th class="cursor-pointer select-none" @click="sortBy(0)">No Request</th>
                            <th class="cursor-pointer select-none" @click="sortBy(1)">Pemohon</th>
                            <th class="cursor-pointer select-none text-center" @click="sortBy(2)">Status</th>
                            <th class="cursor-pointer select-none" @click="sortBy(3)">Tgl Request</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.tabel-status', ['kolom' => 6])
                    </tbody>
                    <template x-for="row in rows" :key="row.id">
                        <tbody>
                            <tr>
                                <td>
                                    <button type="button" class="btn btn-outline btn-primary btn-xs btn-circle wms-ikon" @click="toggleExpand(row.id)" data-tip="Buka atau tutup rincian" aria-label="Buka atau tutup rincian">
                                        <i aria-hidden="true" class="fa-solid" :class="expanded[row.id] ? 'fa-chevron-down' : 'fa-chevron-right'"></i>
                                    </button>
                                </td>
                                <td class="font-bold text-primary" x-text="row.no_request"></td>
                                <td x-text="row.requester_nama"></td>
                                <td class="text-center">
                                    <span class="badge"
                                        :class="{
                                            'badge-warning': row.status === 'PENDING',
                                            'badge-success': row.status === 'APPROVED',
                                            'badge-info': row.status === 'FULFILLED',
                                            'badge-error': row.status === 'REJECTED',
                                        }"
                                        x-text="labelKode(row.status)"></span>
                                </td>
                                <td x-text="row.formatted_date"></td>
                                <td class="text-center">
                                    <template x-if="row.can_approve">
                                        <a class="btn btn-success btn-sm wms-ikon" :href="`{{ url('request') }}/${row.id}/approve`" data-tip="ACC Request" aria-label="ACC Request"><i class="ri-check-line" aria-hidden="true"></i></a>
                                    </template>
                                    <template x-if="!row.can_approve">
                                        <button type="button" class="btn btn-ghost btn-sm border border-base-300 wms-ikon" @click="toggleExpand(row.id)" data-tip="Detail" aria-label="Detail"><i class="ri-eye-line" aria-hidden="true"></i></button>
                                    </template>
                                </td>
                            </tr>
                            <tr x-show="expanded[row.id]" x-cloak>
                                <td></td>
                                <td colspan="5" class="bg-base-200/40">
                                    <div class="my-2 rounded-lg border-l-4 border-primary bg-base-100 p-4 shadow-sm">
                                        <h6 class="mb-3 font-bold">
                                            <i class="fa-solid fa-list-check text-primary"></i>
                                            Detail Item Request (<span x-text="row.no_request"></span>)
                                        </h6>
                                        <div class="overflow-x-auto">
                                            <table class="table table-sm">
                                                <thead>
                                                    <tr>
                                                        <th>Nama Barang</th>
                                                        <th class="text-center">Jumlah Minta</th>
                                                        <th class="text-center">Jumlah ACC</th>
                                                        <th class="text-center">Sudah Dipesan (PO)</th>
                                                        <th>Keterangan</th>
                                                        <th>Lacak</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <template x-if="!row.details || row.details.length === 0">
                                                        <tr>
                                                            <td colspan="6" class="text-center text-base-content/50">Tidak ada detail item.</td>
                                                        </tr>
                                                    </template>
                                                    <template x-for="item in row.details" :key="item.id">
                                                        <tr>
                                                            <td class="font-semibold" x-text="item.nama_barang"></td>
                                                            <td class="text-center font-bold text-primary" x-text="Number(item.jumlah_minta).toLocaleString('id-ID', { maximumFractionDigits: 6 })"></td>
                                                            <td class="text-center font-bold text-success" x-text="item.jumlah_acc == null ? '-' : Number(item.jumlah_acc).toLocaleString('id-ID', { maximumFractionDigits: 6 })"></td>
                                                            <td class="text-center font-bold" x-text="Number(item.realisasi ?? 0).toLocaleString('id-ID', { maximumFractionDigits: 6 })"></td>
                                                            <td x-text="item.keterangan ?? '-'"></td>
                                                            <td>
                                                                <template x-if="!item.pembelian_details || item.pembelian_details.length === 0">
                                                                    <span class="badge badge-ghost">Belum dipesan</span>
                                                                </template>
                                                                <template x-for="po in (item.pembelian_details || [])" :key="po.id">
                                                                    <div class="mb-1 text-xs">
                                                                        <span class="font-semibold" x-text="po.no_po"></span>:
                                                                        <span x-text="Number(po.jumlah).toLocaleString('id-ID', { maximumFractionDigits: 6 })"></span> dipesan,
                                                                        <span :class="Number(po.diterima) >= Number(po.jumlah) ? 'text-success font-semibold' : 'text-warning'"
                                                                            x-text="Number(po.diterima) >= Number(po.jumlah) ? 'sudah diterima penuh' : `${Number(po.diterima || 0).toLocaleString('id-ID', { maximumFractionDigits: 6 })} diterima`"></span>
                                                                    </div>
                                                                </template>
                                                            </td>
                                                        </tr>
                                                    </template>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </template>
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

    <div id="modal-container"></div>
@endsection
