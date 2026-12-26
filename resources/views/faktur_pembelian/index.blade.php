@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Daftar Invoice LPB</h3>
                <p class="text-base-content/60">Kelola data tagihan dan pelunasan penerimaan barang</p>
            </div>
            @can('create', App\Models\FakturPembelian::class)
                <button type="button" class="btn btn-primary" onclick="openAjaxModal('{{ route('faktur-pembelian.create') }}')">
                    <i class="fa-solid fa-plus"></i> Buat Invoice LPB
                </button>
            @endcan
        </div>

        <div class="card border border-base-300 bg-base-100 shadow-sm"
            x-data="invoiceLpbList({
                focusId: {{ Js::from((string) request()->query('invoice', '')) }},
            })">
            <div class="wms-bilah">
                <div role="tablist" class="wms-pilihan">
                    <button type="button" role="tab" class="wms-pilihan-item" :class="extraParams.payment_status === 'PENDING_APPROVAL' && 'tab-active'" :aria-selected="(extraParams.payment_status === 'PENDING_APPROVAL').toString()" @click="extraParams.payment_status = 'PENDING_APPROVAL'">
                        <i class="fa-solid fa-hourglass-half"></i>&nbsp;Menunggu Persetujuan
                    </button>
                    <button type="button" role="tab" class="wms-pilihan-item" :class="extraParams.payment_status === 'UNPAID' && 'tab-active'" :aria-selected="(extraParams.payment_status === 'UNPAID').toString()" @click="extraParams.payment_status = 'UNPAID'">
                        <i class="fa-regular fa-clock"></i>&nbsp;Belum Lunas
                    </button>
                    <button type="button" role="tab" class="wms-pilihan-item" :class="extraParams.payment_status === 'PARTIALLY_PAID' && 'tab-active'" :aria-selected="(extraParams.payment_status === 'PARTIALLY_PAID').toString()" @click="extraParams.payment_status = 'PARTIALLY_PAID'">
                        <i class="fa-solid fa-circle-half-stroke"></i>&nbsp;Dibayar Sebagian
                    </button>
                    <button type="button" role="tab" class="wms-pilihan-item" :class="extraParams.payment_status === 'PAID' && 'tab-active'" :aria-selected="(extraParams.payment_status === 'PAID').toString()" @click="extraParams.payment_status = 'PAID'">
                        <i class="fa-solid fa-circle-check"></i>&nbsp;Lunas
                    </button>
                </div>
                <div class="wms-bilah-alat">
                    <label class="input input-bordered flex min-w-48 max-w-xs flex-1 items-center gap-2">
                        <i class="fa-solid fa-magnifying-glass text-base-content/40"></i>
                        <input type="search" class="grow" placeholder="Cari invoice..." x-model="search">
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
                            <th class="cursor-pointer select-none" @click="sortBy(0)">No. Invoice</th>
                            <th class="cursor-pointer select-none" @click="sortBy(1)">Tanggal</th>
                            <th class="cursor-pointer select-none" @click="sortBy(2)">Supplier</th>
                            <th class="cursor-pointer select-none" @click="sortBy(3)">Deadline</th>
                            <th class="cursor-pointer select-none text-end" @click="sortBy(4)">Grand Total</th>
                            <th class="cursor-pointer select-none text-end" @click="sortBy(5)">Sisa Tagihan</th>
                            <th class="cursor-pointer select-none text-center" @click="sortBy(6)">Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.tabel-status', ['kolom' => 8])
                        <template x-for="row in rows" :key="row.id">
                            <tr>
                                <td data-label="No. Invoice" class="font-bold text-primary" x-text="row.no_invoice"></td>
                                <td data-label="Tanggal" x-text="formatTanggal(row.tanggal)"></td>
                                <td data-label="Supplier" x-text="row.supplier_nama"></td>
                                <td data-label="Deadline" x-text="formatTanggal(row.tgl_deadline_pembayaran)"></td>
                                <td data-label="Grand Total" class="text-end font-bold" x-text="formatRupiah(row.grand_total)"></td>
                                <td data-label="Sisa Tagihan" class="text-end font-bold text-error" x-text="formatRupiah(row.sisa_tagihan)"></td>
                                <td data-label="Status" class="text-center"><div class="min-w-0">
                                    <span class="badge"
                                        :class="{ 'badge-success': row.status === 'PAID', 'badge-warning': row.status === 'PARTIALLY_PAID', 'badge-ghost': row.status === 'UNPAID', 'badge-info': row.status === 'PENDING_APPROVAL' }"
                                        x-text="row.status === 'PAID' ? 'Lunas' : (row.status === 'PARTIALLY_PAID' ? 'Dibayar Sebagian' : (row.status === 'PENDING_APPROVAL' ? 'Menunggu Persetujuan' : 'Belum Dibayar'))"></span>
                                    <span class="badge badge-sm mt-1 h-auto" x-show="tandaNomorPajak(row.status_nomor_pajak)" :class="tandaNomorPajak(row.status_nomor_pajak)?.kelas" x-text="tandaNomorPajak(row.status_nomor_pajak)?.teks"></span>
                                    <span class="badge badge-warning badge-sm mt-1 h-auto" x-show="row.peringatan_ppn" :title="teksPeringatanPpn(row.peringatan_ppn)">PPN beda</span>
                                </div></td>
                                <td data-label="Aksi" class="text-end">
                                    <x-aksi-baris :utama="[
                                        ['label' => 'Setujui', 'nada' => 'utama', 'tampil' => 'row.can_approve', 'nomor' => 'row.no_invoice', 'klik' => 'approveInvoice(row.id)'],
                                        ['label' => 'Lihat', 'nomor' => 'row.no_invoice', 'klik' => 'openShow(row.id)'],
                                        ['label' => 'Ubah', 'tampil' => 'row.can_update', 'nomor' => 'row.no_invoice', 'klik' => 'openAjaxModal(`' . url('faktur-pembelian') . '/${row.id}/edit`)'],
                                    ]" :lainnya="[
                                        ['label' => 'Hapus', 'tampil' => 'row.can_delete', 'nomor' => 'row.no_invoice', 'klik' => 'deleteInvoice(row.id)'],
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

            <dialog x-ref="showDialog" class="modal">
                <div class="modal-box max-w-6xl p-0" x-show="invoice">
                    <div class="flex items-center justify-between bg-info px-6 py-4 text-info-content">
                        <h3 class="text-lg font-bold"><i class="fa-solid fa-file-invoice-dollar"></i> Invoice: <span x-text="invoice?.no_invoice"></span></h3>
                    </div>
                    <div class="p-3 sm:p-6" x-show="invoice">
                        <div class="card border border-base-300 bg-base-100 p-4 shadow-sm">
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                                <div><p class="text-sm text-base-content/50">Supplier</p><p class="text-lg font-bold" x-text="invoice?.supplier?.nama || '-'"></p></div>
                                <div><p class="text-sm text-base-content/50">Tanggal Invoice</p><p class="text-lg font-bold" x-text="formatTanggal(invoice?.tanggal)"></p></div>
                                <div><p class="text-sm text-base-content/50">Deadline</p><p class="text-lg font-bold" x-text="formatTanggal(invoice?.tgl_deadline_pembayaran)"></p></div>
                            </div>
                            <div class="divider my-2"></div>
                            <dl class="ml-auto w-full max-w-md text-sm tabular-nums" aria-label="Rincian total faktur">
                                <template x-for="baris in barisRincian()" :key="baris.label">
                                    <div class="flex flex-wrap justify-between gap-x-4 py-1" :class="baris.jumlah && 'border-t-2 border-base-content/30 font-bold'">
                                        <dt x-text="baris.label"></dt>
                                        <dd class="ml-auto whitespace-nowrap" x-text="`${baris.kurang ? '- ' : ''}${formatRupiah(baris.nilai)}`"></dd>
                                    </div>
                                </template>
                            </dl>
                            <p class="mt-1 text-right text-xs text-base-content/70" x-show="Number(invoice?.rincian?.uang_muka_dari_diskon) > 0" x-text="`Dari diskon susulan, ${formatRupiah(invoice?.rincian?.uang_muka_dari_diskon)} menjadi uang muka supplier.`"></p>
                            <p class="mt-1 text-right text-xs text-base-content/70" x-show="Number(invoice?.rincian?.uang_muka_dari_retur) > 0" x-text="`Dari retur, ${formatRupiah(invoice?.rincian?.uang_muka_dari_retur)} menjadi uang muka supplier.`"></p>
                            <p class="mt-1 text-right text-xs text-base-content/70" x-show="Number(invoice?.rincian?.ppnbm_tercatat) > 0" x-text="`PPnBM ${formatRupiah(invoice?.rincian?.ppnbm_tercatat)} tercatat, tidak termasuk total.`"></p>
                            <template x-if="invoice?.no_faktur_pajak">
                                <div class="mt-2"><p class="text-sm text-base-content/50">No. Faktur Pajak</p><p class="break-all font-bold" x-text="invoice?.no_faktur_pajak"></p></div>
                            </template>
                            <span class="badge badge-sm mt-2 h-auto" x-show="tandaNomorPajak(invoice?.status_nomor_pajak)" :class="tandaNomorPajak(invoice?.status_nomor_pajak)?.kelas" x-text="tandaNomorPajak(invoice?.status_nomor_pajak)?.teks"></span>
                            <template x-if="invoice?.can_isi_nomor_pajak && ruteNomorPajak">
                                <form class="mt-3 grid grid-cols-1 items-end gap-3 border-t border-base-300 pt-3 md:grid-cols-3" @submit.prevent="simpanNomorPajak()"
                                    x-init="nomorPajak = { no_faktur_pajak: invoice.no_faktur_pajak || '', tanggal_faktur_pajak: (invoice.tanggal_faktur_pajak || '').slice(0, 10) }">
                                    <div class="form-control">
                                        <label class="label"><span class="label-text font-semibold">Nomor Seri Faktur Pajak</span></label>
                                        <input type="text" x-model="nomorPajak.no_faktur_pajak" inputmode="numeric" maxlength="17" pattern="\d{17}" title="17 digit angka" placeholder="17 digit angka" required class="input input-bordered input-sm w-full">
                                    </div>
                                    <div class="form-control">
                                        <label class="label"><span class="label-text font-semibold">Tanggal Faktur Pajak</span></label>
                                        <input type="date" x-model="nomorPajak.tanggal_faktur_pajak" required class="input input-bordered input-sm w-full">
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-sm" :disabled="sibuk !== null" :aria-busy="(sibuk === 'nomor-pajak').toString()">
                                        <span class="loading loading-spinner loading-xs" x-show="sibuk === 'nomor-pajak'" aria-hidden="true"></span>
                                        <span x-text="invoice.no_faktur_pajak ? 'Ganti nomor pajak' : 'Simpan nomor pajak'"></span>
                                    </button>
                                </form>
                            </template>
                        </div>

                        <template x-if="invoice?.peringatan_ppn">
                            <div role="alert" class="alert alert-warning mb-3 mt-3 text-sm">
                                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                <span x-text="teksPeringatanPpn(invoice.peringatan_ppn)"></span>
                            </div>
                        </template>

                        <template x-if="invoice?.status === 'PENDING_APPROVAL'">
                            <div class="alert alert-info mb-3 text-sm">
                                <i class="fa-solid fa-hourglass-half"></i>
                                <span>Invoice ini menunggu persetujuan Accounting Manager sebelum dicatat ke Jurnal COA dan dapat dibayar.</span>
                                <button type="button" x-show="invoice?.can_approve" class="btn btn-success h-11 min-h-11" :disabled="sibuk !== null" :aria-busy="(sibuk === 'setujui').toString()"
                                    @click="jalankan('setujui', () => approveInvoice(invoice.id))">
                                    <span class="loading loading-spinner loading-xs" x-show="sibuk === 'setujui'" aria-hidden="true"></span>
                                    <i class="fa-solid fa-check" x-show="sibuk !== 'setujui'" aria-hidden="true"></i> Setujui
                                </button>
                            </div>
                        </template>

                        <template x-if="invoice?.nota_diskon && (invoice.nota_diskon.length > 0 || invoice.can_buat_nota_diskon)">
                            <div class="mt-4">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <h6 class="font-bold"><i class="fa-solid fa-tags text-info" aria-hidden="true"></i> Diskon Susulan (Nota Kredit Pemasok)</h6>
                                    <button type="button" x-show="invoice.can_buat_nota_diskon && !panelDiskon" class="btn btn-outline btn-primary h-11 min-h-11" @click="bukaNotaDiskon()">
                                        <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Nota Diskon
                                    </button>
                                </div>
                                <div class="overflow-x-auto rounded-lg border border-base-300 bg-base-100">
                                    <table class="table table-sm tabel-tumpuk">
                                        <thead>
                                            <tr><th>Nota</th><th>Jenis</th><th class="text-end">Nilai</th><th class="text-end">PPN / PPh</th><th class="text-end">Pengaruh</th><th>Status</th><th class="text-end">Aksi</th></tr>
                                        </thead>
                                        <tbody>
                                            <template x-if="invoice.nota_diskon.length === 0">
                                                <tr><td colspan="7" class="py-3 text-center text-base-content/60">Belum ada nota diskon.</td></tr>
                                            </template>
                                            <template x-for="nota in invoice.nota_diskon" :key="nota.id">
                                                <tr>
                                                    <td data-label="Nota" class="whitespace-nowrap"><div class="min-w-0"><span class="font-semibold" x-text="nota.nomor"></span><span class="block text-xs text-base-content/60" x-text="formatTanggal(nota.tanggal)"></span></div></td>
                                                    <td data-label="Jenis" class="md:min-w-44">
                                                        <span x-text="jenisDiskon[nota.jenis] || nota.jenis"></span>
                                                        <span class="block text-xs text-base-content/60" x-show="nota.no_faktur_pajak_pengganti" x-text="`FP pengganti ${nota.no_faktur_pajak_pengganti}`"></span>
                                                        <span class="block text-xs text-base-content/60" x-show="nota.nomor_bukti_potong" x-text="`Bukti potong ${nota.nomor_bukti_potong}`"></span>
                                                    </td>
                                                    <td data-label="Nilai" class="text-end" x-text="formatRupiah(nota.nilai)"></td>
                                                    <td data-label="PPN / PPh" class="whitespace-nowrap text-end"><div class="min-w-0"><span class="block" x-text="`PPN ${formatRupiah(nota.ppn)}`"></span><span class="block" x-text="`PPh ${formatRupiah(nota.pph)}`"></span></div></td>
                                                    <td data-label="Pengaruh" class="text-end">
                                                        <div class="min-w-0">
                                                            <span class="block text-xs font-semibold text-base-content/70" x-show="nota.perkiraan">Perkiraan bila disetujui</span>
                                                            <span class="block whitespace-nowrap" x-show="Number(nota.pengaruh_hutang) > 0" x-text="`Hutang ${formatRupiah(nota.pengaruh_hutang)}`"></span>
                                                            <span class="block whitespace-nowrap" x-show="Number(nota.pengaruh_uang_muka) > 0" x-text="`Uang muka ${formatRupiah(nota.pengaruh_uang_muka)}`"></span>
                                                            <span class="block whitespace-nowrap" x-show="Number(nota.pengaruh_pph) > 0" x-text="`PPh ${formatRupiah(nota.pengaruh_pph)}`"></span>
                                                            <span x-show="!(Number(nota.pengaruh_hutang) > 0 || Number(nota.pengaruh_uang_muka) > 0 || Number(nota.pengaruh_pph) > 0)">Tidak ada</span>
                                                        </div>
                                                    </td>
                                                    <td data-label="Status">
                                                        <div class="min-w-0">
                                                        <span class="badge badge-sm h-auto whitespace-nowrap" :class="statusDiskon(nota.status)[0]" x-text="statusDiskon(nota.status)[1]"></span>
                                                        <span class="mt-1 block min-w-40 text-xs text-error" x-show="nota.perlu_koreksi_pph">PPh sudah dipotong, bukti potong perlu dibetulkan</span>
                                                        <span class="mt-1 block break-words text-xs text-base-content/70 md:min-w-40" x-show="nota.alasan_batal" x-text="`Alasan: ${nota.alasan_batal}`"></span>
                                                        <span class="block text-xs text-base-content/70" x-show="nota.dibalik_pada" x-text="`Dibatalkan ${formatTanggal(nota.dibalik_pada)}`"></span>
                                                        </div>
                                                    </td>
                                                    <td data-label="Aksi" class="text-end" :class="nota.status === 'BATAL' && 'max-md:!hidden'">
                                                        <x-aksi-baris kunci="nota.id" :utama="[
                                                            ['label' => 'Setujui', 'nada' => 'utama', 'tampil' => 'invoice.can_setujui_nota_diskon && nota.status === \'MENUNGGU_PERSETUJUAN\'', 'nomor' => 'nota.nomor', 'klik' => 'aksiNotaDiskon(nota.id, \'setujui\')', 'tanya' => '\'Setujui nota diskon ini? Nilainya dicatat ke jurnal.\''],
                                                        ]" :lainnya="[
                                                            ['label' => 'Batalkan', 'tampil' => 'invoice.can_buat_nota_diskon && nota.status === \'MENUNGGU_PERSETUJUAN\'', 'nomor' => 'nota.nomor', 'klik' => 'aksiNotaDiskon(nota.id, \'batal\')', 'tanya' => '\'Batalkan nota diskon ini?\''],
                                                            ['label' => 'Batalkan persetujuan', 'tampil' => 'nota.bisa_dibalik', 'nomor' => 'nota.nomor', 'klik' => 'balikNotaDiskon(nota.id)'],
                                                        ]" />
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>

                                <form x-show="panelDiskon" x-cloak class="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-base-300 bg-base-200/60 p-3 md:grid-cols-2" @submit.prevent="simpanNotaDiskon()">
                                    <div class="form-control">
                                        <label class="label"><span class="label-text font-semibold">Nomor Nota Kredit</span></label>
                                        <input type="text" x-model="diskonBaru.nomor" required class="input input-bordered w-full">
                                    </div>
                                    <div class="form-control">
                                        <label class="label"><span class="label-text font-semibold">Tanggal Nota</span></label>
                                        <input type="date" x-model="diskonBaru.tanggal" required class="input input-bordered w-full">
                                    </div>
                                    <div class="form-control">
                                        <label class="label"><span class="label-text font-semibold">Jenis</span></label>
                                        <select x-model="diskonBaru.jenis" required class="select select-bordered w-full">
                                            <template x-for="(teks, kode) in jenisDiskon" :key="kode"><option :value="kode" x-text="teks"></option></template>
                                        </select>
                                    </div>
                                    <div class="form-control">
                                        <label class="label"><span class="label-text font-semibold">Nilai diskon sebelum PPN</span></label>
                                        <input type="number" step="0.01" min="0.01" x-model="diskonBaru.nilai" data-money-input aria-label="Nilai diskon sebelum PPN" class="input input-bordered w-full text-end" required>
                                    </div>
                                    <div class="form-control" x-show="diskonBaru.jenis === 'FP_PENGGANTI'">
                                        <label class="label"><span class="label-text font-semibold">Nomor Faktur Pajak pengganti</span></label>
                                        <input type="text" x-model="diskonBaru.no_faktur_pajak_pengganti" inputmode="numeric" maxlength="17" pattern="\d{17}" title="17 digit angka" :required="diskonBaru.jenis === 'FP_PENGGANTI'" :disabled="diskonBaru.jenis !== 'FP_PENGGANTI'" class="input input-bordered w-full">
                                    </div>
                                    <div class="form-control" x-show="diskonBaru.jenis === 'FP_PENGGANTI'">
                                        <label class="label"><span class="label-text font-semibold">Tanggal Faktur Pajak pengganti</span></label>
                                        <input type="date" x-model="diskonBaru.tanggal_faktur_pajak_pengganti" :required="diskonBaru.jenis === 'FP_PENGGANTI'" :disabled="diskonBaru.jenis !== 'FP_PENGGANTI'" class="input input-bordered w-full">
                                    </div>
                                    <div class="form-control" x-show="diskonBaru.jenis === 'POTONG_PPH'">
                                        <label class="label"><span class="label-text font-semibold">PPh yang dipotong pemasok</span></label>
                                        <input type="number" step="0.01" min="0.01" x-model="diskonBaru.pph" data-money-input aria-label="PPh yang dipotong pemasok" :required="diskonBaru.jenis === 'POTONG_PPH'" :disabled="diskonBaru.jenis !== 'POTONG_PPH'" class="input input-bordered w-full text-end">
                                    </div>
                                    <div class="form-control" x-show="diskonBaru.jenis === 'POTONG_PPH'">
                                        <label class="label"><span class="label-text font-semibold">Nomor bukti potong</span></label>
                                        <input type="text" x-model="diskonBaru.nomor_bukti_potong" :required="diskonBaru.jenis === 'POTONG_PPH'" :disabled="diskonBaru.jenis !== 'POTONG_PPH'" class="input input-bordered w-full">
                                    </div>
                                    <div class="form-control md:col-span-2">
                                        <label class="label"><span class="label-text font-semibold">Alasan (opsional)</span></label>
                                        <textarea x-model="diskonBaru.alasan" rows="2" class="textarea textarea-bordered w-full"></textarea>
                                    </div>
                                    <div class="flex flex-wrap justify-end gap-2 md:col-span-2">
                                        <button type="button" class="btn btn-ghost" @click="panelDiskon = false">Batal</button>
                                        <button type="submit" class="btn btn-primary" :disabled="sibuk !== null" :aria-busy="(sibuk === 'nota-diskon').toString()">
                                            <span class="loading loading-spinner loading-xs" x-show="sibuk === 'nota-diskon'" aria-hidden="true"></span> Simpan Nota Diskon
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </template>

                        <template x-if="(invoice?.daftar_retur || []).length > 0">
                            <div class="mt-4">
                                <h6 class="mb-3 font-bold"><i class="fa-solid fa-rotate-left text-info" aria-hidden="true"></i> Retur di Faktur Ini</h6>
                                <div class="overflow-x-auto rounded-lg border border-base-300 bg-base-100">
                                    <table class="table table-sm tabel-tumpuk">
                                        <thead><tr><th>Retur</th><th class="text-end">DPP</th><th class="text-end">PPN</th><th class="text-end">Mengurangi hutang</th><th class="text-end">Jadi uang muka</th><th>Nota retur</th></tr></thead>
                                        <tbody>
                                            <template x-for="retur in invoice.daftar_retur" :key="retur.nomor">
                                                <tr>
                                                    <td data-label="Retur"><div class="min-w-0"><span class="font-semibold" x-text="retur.nomor"></span><span class="block text-xs" x-text="formatTanggal(retur.tanggal)"></span></div></td>
                                                    <td data-label="DPP" class="whitespace-nowrap text-end" x-text="formatRupiah(retur.dpp)"></td>
                                                    <td data-label="PPN" class="whitespace-nowrap text-end" x-text="formatRupiah(retur.ppn)"></td>
                                                    <td data-label="Mengurangi hutang" class="whitespace-nowrap text-end" x-text="formatRupiah(retur.pengurang_hutang)"></td>
                                                    <td data-label="Jadi uang muka" class="whitespace-nowrap text-end" x-text="formatRupiah(retur.jadi_uang_muka)"></td>
                                                    <td data-label="Nota retur" x-text="labelKode(retur.status_nota)"></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                        <tfoot>
                                            <tr><td colspan="3" class="text-end font-bold max-md:!hidden">Jumlah</td>
                                                <td data-label="Jumlah mengurangi hutang" class="whitespace-nowrap text-end font-bold" x-text="formatRupiah(invoice.daftar_retur.reduce((j, r) => j + Number(r.pengurang_hutang || 0), 0))"></td>
                                                <td data-label="Jumlah jadi uang muka" class="whitespace-nowrap text-end font-bold" x-text="formatRupiah(invoice.daftar_retur.reduce((j, r) => j + Number(r.jadi_uang_muka || 0), 0))"></td>
                                                <td class="max-md:!hidden"></td></tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </template>

                        <template x-if="invoice && ((invoice.ppn_impor_dibayar || []).length > 0 || invoice.bisa_catat_ppn_impor)">
                            <div class="mt-4">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <h6 class="font-bold"><i class="fa-solid fa-ship text-info" aria-hidden="true"></i> PPN Impor (dibayar ke negara)</h6>
                                    <button type="button" x-show="invoice.bisa_catat_ppn_impor && !panelImpor" class="btn btn-outline btn-primary h-11 min-h-11" :disabled="sibuk !== null" :aria-busy="(sibuk === 'panel-impor').toString()" @click="jalankan('panel-impor', () => bukaPpnImpor())">
                                        <span class="loading loading-spinner loading-xs" x-show="sibuk === 'panel-impor'" aria-hidden="true"></span> Catat PPN Impor
                                    </button>
                                </div>
                                <p class="mb-2 text-xs text-base-content/70">Tidak menambah hutang ke supplier.</p>
                                <div class="overflow-x-auto rounded-lg border border-base-300 bg-base-100">
                                    <table class="table table-sm tabel-tumpuk">
                                        <thead><tr><th>Nomor PIB</th><th>Tanggal</th><th>Akun</th><th class="text-end">Jumlah</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
                                        <tbody>
                                            <template x-if="(invoice.ppn_impor_dibayar || []).length === 0"><tr><td colspan="6" class="py-3 text-center text-base-content/60">Belum ada PPN impor dicatat.</td></tr></template>
                                            <template x-for="impor in (invoice.ppn_impor_dibayar || [])" :key="impor.id">
                                                <tr>
                                                    <td data-label="Nomor PIB" class="break-all font-semibold" x-text="impor.nomor_pib"></td>
                                                    <td data-label="Tanggal" x-text="formatTanggal(impor.tanggal)"></td>
                                                    <td data-label="Akun" x-text="typeof impor.akun === 'object' && impor.akun ? `${impor.akun.kode_akun} - ${impor.akun.nama_akun}` : (impor.akun || '-')"></td>
                                                    <td data-label="Jumlah" class="whitespace-nowrap text-end" x-text="formatRupiah(impor.jumlah)"></td>
                                                    <td data-label="Status"><div class="min-w-0"><span class="badge badge-sm" :class="impor.status === 'BATAL' ? 'badge-ghost' : 'badge-success'" x-text="impor.status === 'BATAL' ? 'Dibatalkan' : 'Diposting'"></span><span class="block break-words text-xs" x-show="impor.alasan_batal" x-text="`Alasan: ${impor.alasan_batal}`"></span></div></td>
                                                    <td data-label="Aksi" class="text-end" :class="(impor.status === 'BATAL' || !invoice.bisa_catat_ppn_impor) && 'max-md:!hidden'">
                                                        <button type="button" class="btn btn-outline btn-error wms-ikon" x-show="impor.status !== 'BATAL' && invoice.bisa_catat_ppn_impor" data-tip="Batalkan PPN impor" :aria-label="`Batalkan PPN impor ${impor.nomor_pib}`" @click="batalPpnImpor(impor.id)"><i class="ri-forbid-line" aria-hidden="true"></i></button>
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                        <tfoot x-show="(invoice.ppn_impor_dibayar || []).length > 0">
                                            <tr><td colspan="3" class="text-end font-bold max-md:!hidden">Jumlah diposting</td><td data-label="Jumlah diposting" class="whitespace-nowrap text-end font-bold" x-text="formatRupiah((invoice.ppn_impor_dibayar || []).filter((i) => i.status !== 'BATAL').reduce((j, i) => j + Number(i.jumlah || 0), 0))"></td><td colspan="2" class="max-md:!hidden"></td></tr>
                                        </tfoot>
                                    </table>
                                </div>
                                <form x-show="panelImpor" x-cloak class="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-base-300 bg-base-200/60 p-3 md:grid-cols-2" @submit.prevent="simpanPpnImpor()">
                                    <label class="form-control"><span class="label-text mb-1">Tanggal bayar</span><input type="date" x-model="imporBaru.tanggal" max="{{ now()->toDateString() }}" required class="input input-bordered w-full"></label>
                                    <label class="form-control"><span class="label-text mb-1">Nomor PIB</span><input type="text" x-model="imporBaru.nomor_pib" maxlength="50" required class="input input-bordered w-full"></label>
                                    <label class="form-control"><span class="label-text mb-1">Jumlah PPN impor</span><input type="number" step="0.01" min="0.01" x-model="imporBaru.jumlah" data-money-input required class="input input-bordered w-full text-end"></label>
                                    <label class="form-control"><span class="label-text mb-1">Akun kas/bank</span>
                                        <select x-model="imporBaru.coa_kas_bank_id" required class="select select-bordered w-full">
                                            <option value="">Pilih akun</option>
                                            <template x-for="coa in coaKasBankOptions" :key="coa.id"><option :value="coa.id" x-text="`${coa.kode_akun} - ${coa.nama_akun}`"></option></template>
                                        </select>
                                    </label>
                                    <div class="flex flex-wrap justify-end gap-2 md:col-span-2">
                                        <button type="button" class="btn btn-ghost" @click="panelImpor = false">Batal</button>
                                        <button type="submit" class="btn btn-primary" :disabled="sibuk !== null" :aria-busy="(sibuk === 'impor').toString()"><span class="loading loading-spinner loading-xs" x-show="sibuk === 'impor'" aria-hidden="true"></span> Simpan PPN Impor</button>
                                    </div>
                                </form>
                            </div>
                        </template>

                        <div class="mb-3 mt-4 flex flex-wrap items-center justify-between gap-2">
                            <h6 class="font-bold"><i class="fa-solid fa-receipt text-info"></i> Riwayat Pembayaran</h6>
                            <button type="button" x-show="invoice?.can_pay" class="btn btn-success h-11 min-h-11" :disabled="sibuk !== null" :aria-busy="(sibuk === 'panel').toString()"
                                @click="jalankan('panel', () => openPaymentPanel())">
                                <span class="loading loading-spinner loading-xs" x-show="sibuk === 'panel'" aria-hidden="true"></span>
                                <i class="fa-solid fa-plus" x-show="sibuk !== 'panel'" aria-hidden="true"></i> Tambah Pembayaran
                            </button>
                        </div>
                        <div class="overflow-x-auto rounded-lg border border-base-300 bg-base-100">
                            <table class="table table-sm tabel-tumpuk">
                                <thead>
                                    <tr>
                                        <th class="text-center">#</th>
                                        <th>No Pembayaran</th>
                                        <th>Tgl Bayar</th>
                                        <th>Metode</th>
                                        <th>Akun Kas/Bank (COA)</th>
                                        <th class="text-end">Jml Bayar</th>
                                        <th class="text-end" x-text="invoice?.jenis_pph ? pphLabel(invoice.jenis_pph) : 'PPh'"></th>
                                        <th class="text-end">Selisih</th>
                                        <th class="text-end">Total Pengurang</th>
                                        <th>User Finance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-if="!invoice?.payments || invoice.payments.length === 0">
                                        <tr>
                                            <td colspan="10" class="py-3 text-center text-base-content/50">Belum ada riwayat pembayaran.</td>
                                        </tr>
                                    </template>
                                    <template x-for="(item, i) in (invoice?.payments || [])" :key="item.id">
                                        <tr>
                                            <td data-label="#" class="text-center" x-text="i + 1"></td>
                                            <td data-label="No Pembayaran" class="font-semibold" x-text="item.payment_number ?? '-'"></td>
                                            <td data-label="Tgl Bayar" x-text="formatTanggal(item.tanggal_pembayaran)"></td>
                                            <td data-label="Metode" class="font-bold" x-text="item.metode_pembayaran"></td>
                                            <td data-label="Akun Kas/Bank" class="font-bold text-info" x-text="item.coa_kas_bank ? `${item.coa_kas_bank.kode_akun} - ${item.coa_kas_bank.nama_akun}` : '-'"></td>
                                            <td data-label="Jml Bayar" class="text-end" x-text="formatRupiah(item.jumlah_pembayaran)"></td>
                                            <td data-label="PPh" class="text-end" x-text="formatRupiah(item.potongan_pph)"></td>
                                            <td data-label="Selisih" class="text-end">
                                                <div class="min-w-0">
                                                    <span x-text="formatRupiah(item.selisih_bayar)"></span>
                                                    <small class="block text-base-content/50" x-text="item.jenis_selisih ? item.jenis_selisih.replaceAll('_', ' ') : ''"></small>
                                                </div>
                                            </td>
                                            <td data-label="Total Pengurang" class="text-end font-bold text-success" x-text="formatRupiah(item.total_transaksi_pengurang_hutang)"></td>
                                            <td data-label="User Finance" x-text="item.user_finance ? item.user_finance.name : '-'"></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot x-show="(invoice?.payments || []).length > 0">
                                    <tr><td colspan="8" class="text-end font-bold max-md:!hidden">Total pembayaran</td><td data-label="Total pembayaran" class="text-end font-bold" x-text="formatRupiah(invoice?.rincian?.pembayaran || 0)"></td><td class="max-md:!hidden"></td></tr>
                                </tfoot>
                            </table>
                        </div>

                        <div x-show="paymentPanelOpen" x-cloak class="mt-4 rounded-lg border border-base-300 bg-base-200/60 p-3 sm:p-4">
                            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <h5 class="text-lg font-bold">Catat Pembayaran</h5>
                                    <p class="text-xs text-base-content/60">Nomor pembayaran dibuat otomatis saat disimpan.</p>
                                </div>
                                <button type="button" class="btn btn-outline h-11 min-h-11" @click="paymentPanelOpen = false">
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i> Tutup
                                </button>
                            </div>
                            <form @submit.prevent="submitPayment()" :aria-busy="paymentSubmitting.toString()" class="grid grid-cols-1 items-start gap-3 lg:grid-cols-3">
                                <div class="flex min-w-0 flex-col gap-3 lg:col-span-2">
                                    <fieldset class="min-w-0 rounded-lg border border-base-300 bg-base-100 p-4">
                                        <legend class="sr-only">Sumber pembayaran</legend>
                                        <h6 class="mb-2 text-xs font-bold uppercase text-base-content/60" aria-hidden="true">1 · Sumber pembayaran</h6>
                                        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                                            <label class="form-control min-w-0">
                                                <span class="label-text mb-1">Tanggal <span class="text-error">*</span></span>
                                                <input type="date" x-model="payment.tanggal_pembayaran" max="{{ now()->toDateString() }}" class="input input-bordered w-full" required>
                                            </label>
                                            <label class="form-control min-w-0">
                                                <span class="label-text mb-1">Metode <span class="text-error">*</span></span>
                                                <input type="text" x-model="payment.metode_pembayaran" class="input input-bordered w-full" placeholder="Contoh: Transfer BCA" required>
                                            </label>
                                            <label class="form-control min-w-0">
                                                <span class="label-text mb-1">Akun kas/bank <span class="text-error">*</span></span>
                                                <select x-model="payment.coa_kas_bank_id" class="select select-bordered w-full" required>
                                                    <option value="">Pilih akun</option>
                                                    <template x-for="coa in coaKasBankOptions" :key="coa.id">
                                                        <option :value="coa.id" x-text="`${coa.kode_akun} - ${coa.nama_akun}`"></option>
                                                    </template>
                                                </select>
                                            </label>
                                        </div>
                                    </fieldset>

                                    <fieldset class="min-w-0 rounded-lg border border-base-300 bg-base-100 p-4">
                                        <legend class="sr-only">Nominal</legend>
                                        <h6 class="mb-2 text-xs font-bold uppercase text-base-content/60" aria-hidden="true">2 · Nominal</h6>
                                        <div class="form-control min-w-0">
                                            <label class="label-text mb-1">Jumlah dibayar ke supplier</label>
                                            <input type="number" step="any" min="0" x-model.number="payment.jumlah_pembayaran" data-money-input class="input input-bordered input-lg font-bold">
                                        </div>
                                        <div class="mt-2 grid grid-cols-1 items-start gap-3 md:grid-cols-3">
                                            <div class="form-control min-w-0">
                                                <label class="label-text mb-1" x-text="invoice?.jenis_pph ? `Potongan ${pphLabel(invoice.jenis_pph)}` : 'Potongan PPh'"></label>
                                                <input type="number" step="any" min="0" x-model.number="payment.potongan_pph" data-money-input class="input input-bordered" :disabled="!invoice?.jenis_pph">
                                            </div>
                                            <div class="form-control min-w-0">
                                                <label class="label-text mb-1">Biaya transfer bank</label>
                                                <input type="number" step="any" min="0" x-model.number="payment.biaya_transfer_bank" data-money-input class="input input-bordered">
                                            </div>
                                            <div class="form-control min-w-0">
                                                <span class="label-text mb-1">Materai Rp10.000</span>
                                                <label class="flex min-h-12 cursor-pointer items-center justify-between gap-2 rounded-lg border border-base-300 px-3">
                                                    <span x-text="payment.potongan_materai ? 'Dipakai' : 'Tidak dipakai'"></span>
                                                    <input type="checkbox" x-model="payment.potongan_materai" class="toggle" aria-label="Pakai materai Rp10.000">
                                                </label>
                                            </div>
                                        </div>
                                    </fieldset>

                                    <fieldset class="min-w-0 rounded-lg border border-base-300 bg-base-100 p-4">
                                        <legend class="sr-only">Penyesuaian (opsional)</legend>
                                        <h6 class="mb-2 text-xs font-bold uppercase text-base-content/60" aria-hidden="true">3 · Penyesuaian (opsional)</h6>
                                        <span class="label-text mb-1 block">Selisih bayar</span>
                                        <div class="wms-pilihan" role="radiogroup" aria-label="Selisih bayar">
                                            @foreach (['' => 'Tidak ada', 'PENDAPATAN_SELISIH' => 'Pendapatan', 'BEBAN_SELISIH' => 'Beban', 'UANG_MUKA_SUPPLIER' => 'Uang muka'] as $nilai => $label)
                                                <label class="wms-pilihan-item">
                                                    <input type="radio" name="jenis_selisih_pilihan" value="{{ $nilai }}" x-model="payment.jenis_selisih" @change="onDifferenceChange()" class="sr-only">
                                                    {{ $label }}
                                                </label>
                                            @endforeach
                                        </div>
                                        <template x-if="payment.jenis_selisih">
                                            <div class="mt-3 grid grid-cols-1 items-start gap-3 md:grid-cols-2">
                                                <div class="form-control min-w-0">
                                                    <label class="label-text mb-1">Nominal selisih / kelebihan bayar <span class="text-error">*</span></label>
                                                    <input type="number" step="any" min="0" x-model.number="payment.selisih_bayar" data-money-input class="input input-bordered" required>
                                                </div>
                                                <label class="form-control min-w-0">
                                                    <span class="label-text mb-1">Akun selisih / uang muka <span class="text-error">*</span></span>
                                                    <select x-model="payment.coa_selisih_id" class="select select-bordered w-full" required>
                                                        <option value="">Pilih akun</option>
                                                        <template x-for="coa in coaPostableOptions" :key="coa.id">
                                                            <option :value="coa.id" x-text="`${coa.kode_akun} - ${coa.nama_akun}`"></option>
                                                        </template>
                                                    </select>
                                                </label>
                                            </div>
                                        </template>
                                        <label class="form-control mt-3 min-w-0">
                                            <span class="label-text mb-1">Pakai uang muka supplier</span>
                                            <select x-model="payment.uang_muka_sumber_payment_id" @change="onAdvanceChange()" class="select select-bordered w-full">
                                                <option value="">Tidak memakai uang muka</option>
                                                <template x-for="advance in advanceOptions" :key="advance.id">
                                                    <option :value="advance.id" x-text="`${advance.payment_number} (asal ${advance.no_invoice_asal}) — sisa ${formatRupiah(advance.sisa)}`"></option>
                                                </template>
                                            </select>
                                        </label>
                                        <template x-if="payment.uang_muka_sumber_payment_id">
                                            <div class="form-control mt-3 min-w-0">
                                                <label class="label-text mb-1">Nominal uang muka dipakai</label>
                                                <input type="number" step="any" min="0" x-model.number="payment.uang_muka_dipakai" @input="sesuaikanJumlah()" data-money-input class="input input-bordered">
                                            </div>
                                        </template>
                                        <label class="form-control mt-3 min-w-0">
                                            <span class="label-text mb-1">Keterangan</span>
                                            <input type="text" x-model="payment.keterangan" class="input input-bordered w-full" placeholder="Catatan tambahan...">
                                        </label>
                                    </fieldset>
                                </div>

                                <aside class="min-w-0 rounded-lg border border-base-300 bg-base-100 p-4 lg:sticky lg:top-0" aria-label="Ringkasan pembayaran">
                                    <h6 class="text-xs font-bold uppercase text-base-content/60">Ringkasan</h6>
                                    <p class="mt-3 text-xs text-base-content/60">Sisa tagihan setelah disimpan</p>
                                    <p class="break-words text-2xl font-bold" :class="draft.invalid && 'text-error'" x-text="formatRupiah(draft.estimatedRemaining)"></p>
                                    <progress class="progress progress-success w-full" max="100" :value="draft.percentPaid" aria-label="Bagian tagihan yang terbayar"></progress>
                                    <p class="text-xs" :class="draft.invalid ? 'text-error' : 'text-base-content/60'" aria-live="polite"
                                        x-text="draft.invalid ? 'Periksa nominal: pengurang hutang tidak valid' : (draft.estimatedRemaining <= 0 ? 'Invoice menjadi lunas' : 'Invoice masih memiliki sisa')"></p>
                                    <dl class="mt-3 divide-y divide-base-300 text-sm">
                                        <div class="flex flex-wrap justify-between gap-2 py-2"><dt>Kas keluar</dt><dd class="font-bold" x-text="formatRupiah(draft.cashOut)"></dd></div>
                                        <div class="flex flex-wrap justify-between gap-2 py-2"><dt>Pengurang hutang</dt><dd class="font-bold" x-text="formatRupiah(draft.reduction)"></dd></div>
                                        <div class="flex flex-wrap justify-between gap-2 py-2"><dt>Biaya tambahan</dt><dd class="font-bold" x-text="formatRupiah(draft.extraCost)"></dd></div>
                                    </dl>
                                    <button type="submit" class="btn btn-success mt-3 w-full" :disabled="paymentSubmitting" :aria-busy="paymentSubmitting.toString()">
                                        <span x-show="paymentSubmitting" class="loading loading-spinner loading-sm" aria-hidden="true"></span>
                                        <i class="fa-solid fa-floppy-disk" x-show="!paymentSubmitting" aria-hidden="true"></i>
                                        <span x-text="paymentSubmitting ? 'Menyimpan...' : 'Simpan Pembayaran'"></span>
                                    </button>
                                    <p role="alert" class="mt-2 text-sm text-error" x-show="paymentError" x-text="paymentError"></p>
                                </aside>
                            </form>
                        </div>
                    </div>
                    <div class="flex justify-end border-t border-base-300 bg-base-100 px-6 py-4">
                        <button type="button" class="btn btn-ghost border border-base-300" @click="$refs.showDialog.close()">Tutup</button>
                    </div>
                </div>
                <div class="modal-backdrop" @click="$refs.showDialog.close()"></div>
            </dialog>
        </div>
    </div>

    <div id="modal-container"></div>

    <script>
        function invoiceLpbList(config) {
            return wmsExtend(wmsDataTable({
                    url: '{{ route('faktur-pembelian.index') }}',
                    reportUrl: '{{ route('faktur-pembelian.report.pdf') }}',
                    extraParams: { payment_status: 'UNPAID', focus: config.focusId || '' },
                    columns: [
                        { data: 'no_invoice' }, { data: 'tanggal' }, { data: 'supplier_nama' }, { data: 'tgl_deadline_pembayaran' },
                        { data: 'grand_total' }, { data: 'sisa_tagihan' }, { data: 'status_pembayaran' }, { data: 'aksi', orderable: false, searchable: false },
                    ],
                }), {
                invoice: null,
                paymentPanelOpen: false,
                paymentSubmitting: false,
                paymentError: '',
                coaKasBankOptions: [],
                coaPostableOptions: [],
                advanceOptions: [],
                payment: {},

                async init() {
                    this.payment = this.defaultPayment();
                    await this.fetchData();
                    this.$watch('search', () => { this.start = 0; this.debouncedFetch(); });
                    this.$watch('extraParams', () => { this.start = 0; this.fetchData(); }, { deep: true });
                    this.$watch('length', () => { this.start = 0; this.fetchData(); });
                    window.addEventListener('wms:table-refresh', () => this.fetchData());
                    if (config.focusId && this.rows.length > 0) {
                        this.openShow(this.rows[0].id);
                    }
                },

                panelDiskon: false,
                diskonBaru: {},
                jenisDiskon: { TANPA_FP: 'Tanpa Faktur Pajak pengganti', FP_PENGGANTI: 'Ada Faktur Pajak pengganti', POTONG_PPH: 'Pemasok memotong PPh 23' },

                barisRincian() {
                    const r = this.invoice?.rincian;
                    if (!r) return [];
                    const adaPengurang = Number(r.diskon_susulan) > 0 || Number(r.retur) > 0;
                    const tarif = Number(this.invoice.tarif_ppn || 0).toLocaleString('id-ID');
                    return [
                        { label: 'Sub Total', nilai: r.sub_total, tetap: true },
                        { label: 'Diskon faktur', nilai: r.diskon, kurang: true },
                        { label: `PPN (${tarif}%)`, nilai: r.ppn },
                        { label: 'PPN impor', nilai: r.ppn_impor },
                        { label: 'Ongkir', nilai: r.ongkir },
                        { label: adaPengurang ? 'Total faktur' : 'Grand Total', nilai: r.total_faktur, jumlah: true, tetap: true },
                        { label: 'Diskon susulan', nilai: r.diskon_susulan, kurang: true },
                        { label: 'Retur', nilai: r.retur, kurang: true },
                        ...(adaPengurang ? [{ label: 'Grand Total setelah pengurang', nilai: r.total_setelah_pengurang, jumlah: true, tetap: true }] : []),
                        { label: 'Pembayaran', nilai: r.pembayaran, kurang: true },
                        { label: 'Sisa Tagihan', nilai: r.sisa, jumlah: true, tetap: true },
                    ].filter((b) => b.tetap || Math.abs(Number(b.nilai) || 0) >= 0.005);
                },

                statusDiskon(status) {
                    return { MENUNGGU_PERSETUJUAN: ['badge-warning', 'Menunggu persetujuan'], DISETUJUI: ['badge-success', 'Disetujui'], BATAL: ['badge-ghost', 'Dibatalkan'] }[status] || ['badge-ghost', status];
                },

                bukaNotaDiskon() {
                    this.diskonBaru = { nomor: '', tanggal: '{{ now()->toDateString() }}', jenis: 'TANPA_FP', nilai: '', alasan: '', no_faktur_pajak_pengganti: '', tanggal_faktur_pajak_pengganti: '', pph: '', nomor_bukti_potong: '' };
                    this.panelDiskon = true;
                },

                async kirimNotaDiskon(url, isian) {
                    try {
                        const response = await fetch(url, {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                            body: JSON.stringify(isian),
                        });
                        const data = await response.json().catch(() => ({}));
                        const id = this.invoice.id;
                        this.$refs.showDialog.close();
                        if (!response.ok) { await window.AppAlert.ajaxError(data); this.$refs.showDialog.showModal(); return; }
                        await window.AppAlert.success(data.message);
                        this.panelDiskon = false;
                        this.fetchData();
                        await this.openShow(id);
                    } catch (error) {
                        window.AppAlert.error('Gagal mengirim nota diskon. Coba lagi.');
                    }
                },

                simpanNotaDiskon() {
                    const isian = Object.fromEntries(Object.entries(this.diskonBaru).filter(([, nilai]) => nilai !== ''));
                    if (isian.jenis !== 'FP_PENGGANTI') { delete isian.no_faktur_pajak_pengganti; delete isian.tanggal_faktur_pajak_pengganti; }
                    if (isian.jenis !== 'POTONG_PPH') { delete isian.pph; delete isian.nomor_bukti_potong; }
                    return this.jalankan('nota-diskon', () => this.kirimNotaDiskon(`{{ url('faktur-pembelian') }}/${this.invoice.id}/nota-diskon`, isian));
                },

                panelImpor: false,
                imporBaru: {},

                async bukaPpnImpor() {
                    try {
                        const response = await fetch('{{ url('bagan-akun/kas-bank') }}', { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                        if (!response.ok) throw new Error(response.status);
                        this.coaKasBankOptions = (await response.json()).data || [];
                        this.imporBaru = { tanggal: '{{ now()->toDateString() }}', nomor_pib: '', jumlah: '', coa_kas_bank_id: '' };
                        this.panelImpor = true;
                    } catch (error) {
                        window.AppAlert.error('Gagal mengambil daftar akun kas/bank. Coba lagi.');
                    }
                },

                simpanPpnImpor() {
                    const id = this.invoice.id;
                    return this.jalankan('impor', async () => {
                        try {
                            const response = await fetch(`{{ url('faktur-pembelian') }}/${id}/ppn-impor`, {
                                method: 'POST',
                                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                                body: JSON.stringify(this.imporBaru),
                            });
                            const data = await response.json().catch(() => ({}));
                            if (!response.ok) { window.AppAlert.ajaxError(data); return; }
                            this.$refs.showDialog.close();
                            await window.AppAlert.success(data.message);
                            await this.openShow(id);
                        } catch (error) {
                            window.AppAlert.error('PPN impor belum tersimpan. Periksa koneksi, lalu coba lagi.');
                        }
                    });
                },

                async batalPpnImpor(imporId) {
                    const id = this.invoice.id;
                    const hasil = await this.tanyaAlasan('Batalkan PPN impor?', 'Jurnal pembalik dibuat.', 'Batalkan PPN impor', `{{ url('faktur-pembelian/ppn-impor') }}/${imporId}/batal`);
                    if (!hasil) return;
                    this.$refs.showDialog.close();
                    await window.AppAlert.success(hasil.message);
                    await this.openShow(id);
                },

                async tanyaAlasan(judul, teks, tombol, url) {
                    const hasil = await window.Swal.fire({
                        title: judul,
                        text: teks,
                        input: 'textarea',
                        inputLabel: 'Alasan pembatalan (5 sampai 255 huruf)',
                        inputAttributes: { maxlength: 255 },
                        showCancelButton: true,
                        confirmButtonText: tombol,
                        cancelButtonText: 'Kembali',
                        showLoaderOnConfirm: true,
                        allowOutsideClick: () => !window.Swal.isLoading(),
                        allowEscapeKey: () => !window.Swal.isLoading(),
                        inputValidator: (nilai) => (nilai || '').trim().length < 5 ? 'Alasan minimal 5 huruf' : undefined,
                        preConfirm: async (alasan) => {
                            try {
                                const response = await fetch(url, {
                                    method: 'POST',
                                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                                    body: JSON.stringify({ alasan: alasan.trim() }),
                                });
                                const data = await response.json().catch(() => ({}));
                                if (response.ok) return data;
                                window.Swal.showValidationMessage(Object.values(data.errors || {}).flat()[0] || data.message || 'Belum bisa dibatalkan.');
                            } catch (error) {
                                window.Swal.showValidationMessage('Belum bisa dibatalkan. Periksa koneksi, lalu coba lagi.');
                            }
                            return false;
                        },
                    });
                    return hasil.isConfirmed ? hasil.value : null;
                },

                async balikNotaDiskon(notaId) {
                    const id = this.invoice.id;
                    const hasil = await this.tanyaAlasan('Batalkan nota yang sudah disetujui?', 'Jurnal balik dibuat. Hutang, uang muka, dan sisa faktur dikembalikan.', 'Batalkan nota', `{{ url('nota-diskon-pembelian') }}/${notaId}/balik`);
                    if (!hasil) return;
                    this.$refs.showDialog.close();
                    await window.AppAlert.success(hasil.message);
                    this.fetchData();
                    await this.openShow(id);
                },

                aksiNotaDiskon(notaId, aksi) {
                    return this.kirimNotaDiskon(`{{ url('nota-diskon-pembelian') }}/${notaId}/${aksi}`, {});
                },

                nomorPajak: { no_faktur_pajak: '', tanggal_faktur_pajak: '' },
                ruteNomorPajak: @js(\Illuminate\Support\Facades\Route::has('faktur-pembelian.nomor-pajak') ? route('faktur-pembelian.nomor-pajak', '__ID__') : null),

                simpanNomorPajak() {
                    return this.jalankan('nomor-pajak', async () => {
                        try {
                            const response = await fetch(this.ruteNomorPajak.replace('__ID__', this.invoice.id), {
                                method: 'POST',
                                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                                body: JSON.stringify(this.nomorPajak),
                            });
                            const data = await response.json().catch(() => ({}));
                            if (!response.ok) { window.AppAlert.ajaxError(data); return; }
                            this.$refs.showDialog.close();
                            window.AppAlert.success(data.message);
                            this.fetchData();
                        } catch (error) {
                            window.AppAlert.error('Gagal menyimpan nomor faktur pajak. Coba lagi.');
                        }
                    });
                },

                defaultPayment() {
                    return {
                        tanggal_pembayaran: '{{ now()->toDateString() }}', metode_pembayaran: '',
                        coa_kas_bank_id: '', jumlah_pembayaran: 0, potongan_pph: 0, potongan_materai: false,
                        biaya_transfer_bank: 0, selisih_bayar: 0, jenis_selisih: '', coa_selisih_id: '',
                        uang_muka_sumber_payment_id: '', uang_muka_dipakai: 0, keterangan: '',
                    };
                },

                pphLabel(type) {
                    return { PPH23: 'PPh 23', PPH22: 'PPh 22', PPH4A2: 'PPh 4(2) Final' }[type] || type || '-';
                },

                get draft() {
                    const remaining = Number(this.invoice?.sisa_tagihan || 0);
                    const payment = Number(this.payment.jumlah_pembayaran) || 0;
                    const pph = Number(this.payment.potongan_pph) || 0;
                    const stamp = this.payment.potongan_materai ? 10000 : 0;
                    const transfer = Number(this.payment.biaya_transfer_bank) || 0;
                    const difference = Number(this.payment.selisih_bayar) || 0;
                    const type = this.payment.jenis_selisih;
                    const advanceUsed = this.payment.uang_muka_sumber_payment_id ? (Number(this.payment.uang_muka_dipakai) || 0) : 0;
                    const cashAndTax = payment + pph;
                    const remainingAfterAdvance = Math.max(0, remaining - advanceUsed);

                    let cashReduction = cashAndTax;
                    if (type === 'PENDAPATAN_SELISIH') cashReduction += difference;
                    if (type === 'BEBAN_SELISIH') cashReduction -= difference;
                    if (type === 'UANG_MUKA_SUPPLIER') cashReduction = Math.min(remainingAfterAdvance, cashAndTax);
                    const reduction = Math.max(0, cashReduction) + advanceUsed;

                    const cashOut = payment + stamp + transfer;
                    const extraCost = stamp + transfer;
                    const estimatedRemaining = Math.max(0, remaining - reduction);
                    const invalid = reduction <= 0 || reduction > remaining + 0.01;

                    const total = Number(this.invoice?.grand_total || 0);
                    const percentPaid = total > 0 ? Math.min(100, Math.max(0, ((total - estimatedRemaining) / total) * 100)) : 0;

                    return { cashOut, reduction, extraCost, estimatedRemaining, invalid, percentPaid };
                },

                async openShow(id) {
                    try {
                        const response = await fetch(`{{ url('faktur-pembelian') }}/${id}`, {
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        });
                        const res = await response.json();
                        if (!response.ok || !res.success) throw new Error('HTTP ' + response.status);
                        this.invoice = res.data;
                        this.paymentPanelOpen = false;
                        this.panelDiskon = false;
                        this.panelImpor = false;
                        this.paymentError = '';
                        this.$refs.showDialog.showModal();
                    } catch (error) {
                        window.AppAlert.error('Gagal mengambil data detail invoice.');
                    }
                },

                async openPaymentPanel() {
                    this.paymentError = '';
                    this.payment = this.defaultPayment();
                    this.payment.jumlah_pembayaran = Number(this.invoice?.sisa_tagihan || 0);
                    try {
                        const [coaRes, advanceRes] = await Promise.all([
                            fetch('{{ url('bagan-akun/kas-bank') }}', { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }).then((r) => r.ok ? r.json() : Promise.reject(r.status)),
                            fetch(`{{ url('pembayaran-faktur/available-advances') }}/${this.invoice.kode_supplier}`, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }).then((r) => r.ok ? r.json() : Promise.reject(r.status)),
                        ]);
                        this.coaKasBankOptions = coaRes.data || [];
                        this.coaPostableOptions = coaRes.postable || [];
                        this.advanceOptions = advanceRes.data || [];
                        this.paymentPanelOpen = true;
                    } catch (error) {
                        window.AppAlert.error('Gagal mengambil data akun Kas/Bank COA atau uang muka supplier.');
                    }
                },

                onAdvanceChange() {
                    const advance = this.advanceOptions.find((item) => String(item.id) === String(this.payment.uang_muka_sumber_payment_id));
                    this.payment.uang_muka_dipakai = advance ? Math.min(Number(advance.sisa), Number(this.invoice?.sisa_tagihan || 0)) : 0;
                    this.sesuaikanJumlah();
                },

                sesuaikanJumlah() {
                    const advanceUsed = this.payment.uang_muka_sumber_payment_id ? (Number(this.payment.uang_muka_dipakai) || 0) : 0;
                    const sisa = Number(this.invoice?.sisa_tagihan || 0) - advanceUsed - (Number(this.payment.potongan_pph) || 0);
                    this.payment.jumlah_pembayaran = Math.max(0, Math.round(sisa * 100) / 100);
                },

                onDifferenceChange() {
                    if (!this.payment.jenis_selisih) {
                        this.payment.selisih_bayar = 0;
                        this.payment.coa_selisih_id = '';
                    }
                },

                async submitPayment() {
                    if (this.paymentSubmitting) return;
                    this.paymentSubmitting = true;
                    this.paymentError = '';
                    try {
                        const payload = { ...this.payment, invoice_lpb_id: this.invoice.id, potongan_materai: this.payment.potongan_materai ? 10000 : 0 };
                        const response = await fetch('{{ route('pembayaran-faktur.store') }}', {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload),
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            this.paymentError = 'Pembayaran belum tersimpan. Periksa data lalu tekan Simpan lagi.';
                            window.AppAlert.ajaxError(data);
                            return;
                        }
                        const nomor = data.payment_number || data.data?.payment_number;
                        window.AppAlert.success(nomor ? `${data.message} Nomor pembayaran: ${nomor}.` : data.message);
                        this.paymentPanelOpen = false;
                        this.$refs.showDialog.close();
                        this.fetchData();
                    } catch (error) {
                        this.paymentError = 'Koneksi bermasalah. Periksa riwayat pembayaran sebelum menyimpan lagi.';
                        window.AppAlert.error(this.paymentError);
                    } finally {
                        this.paymentSubmitting = false;
                    }
                },

                nomorInvoice(id) {
                    return this.rows.find((row) => row.id === id)?.no_invoice || this.invoice?.no_invoice || '';
                },

                async approveInvoice(id) {
                    const beda = this.rows.find((row) => row.id === id)?.peringatan_ppn ?? (this.invoice?.id === id ? this.invoice.peringatan_ppn : null);
                    const result = await window.AppAlert.confirm(`${beda ? window.teksPeringatanPpn(beda) + ' ' : ''}Setujui invoice ${this.nomorInvoice(id)}? Setelah disetujui, invoice dicatat ke Jurnal COA dan tidak dapat diubah lagi.`);
                    if (!result.isConfirmed) return;
                    try {
                        const response = await fetch(`{{ url('faktur-pembelian') }}/${id}/approve`, {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) { window.AppAlert.ajaxError(data); return; }
                        window.AppAlert.auto(data);
                        this.fetchData();
                        if (this.invoice?.id === id) this.openShow(id);
                    } catch (error) {
                        window.AppAlert.error('Gagal menyetujui invoice.');
                    }
                },

                async deleteInvoice(id) {
                    const result = await window.AppAlert.confirm(`Hapus invoice ${this.nomorInvoice(id)}? Invoice yang sudah dibayar tidak dapat dihapus.`);
                    if (!result.isConfirmed) return;
                    try {
                        const response = await fetch(`{{ url('faktur-pembelian') }}/${id}`, {
                            method: 'DELETE',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) { window.AppAlert.ajaxError(data); return; }
                        window.AppAlert.auto(data);
                        this.fetchData();
                    } catch (error) {
                        window.AppAlert.error('Gagal menghapus data.');
                    }
                },
            });
        }
    </script>
@endsection
