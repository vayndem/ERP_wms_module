@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Retur Pembelian</h3>
                <p class="text-base-content/60">Kelola pengembalian barang ke supplier, sebelum maupun sesudah penerimaan barang ditagih</p>
            </div>
            @can('create', App\Models\ReturPembelian::class)
                <button type="button" class="btn btn-primary" onclick="openAjaxModal('{{ route('retur-pembelian.create') }}')">
                    <i class="fa-solid fa-plus"></i> Buat Retur Pembelian
                </button>
            @endcan
        </div>

        @if (session('success'))
            <div role="status" class="alert alert-success mb-4"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></div>
        @endif
        @if ($errors->any())
            <div role="alert" class="alert alert-error mb-4"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
        @endif

        <div class="card border border-base-300 bg-base-100 shadow-sm"
            x-data="wmsExtend(wmsDataTable({
                url: '{{ route('retur-pembelian.index') }}',
                columns: [
                    { data: 'no_retur' }, { data: 'tanggal' }, { data: 'id_lpb' },
                    { data: 'alasan' }, { data: 'total_nilai' }, { data: 'status_label' },
                    { data: 'status_nota', orderable: false, searchable: false },
                ],
            }), {
                acuan: null,
                memuatAcuan: false,
                async muatAcuan(id) {
                    this.acuan = null;
                    this.memuatAcuan = true;
                    try {
                        const response = await fetch(`{{ url('retur-pembelian') }}/${id}`, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                        const hasil = await response.json();
                        if (this.nota.id === id) this.acuan = response.ok ? (hasil.data.no_faktur_pajak_acuan || '-') : 'gagal dimuat';
                    } catch (error) {
                        if (this.nota.id === id) this.acuan = 'gagal dimuat';
                    }
                    if (this.nota.id === id) this.memuatAcuan = false;
                },
                balik: { id: null, no_retur: '', perlu: false },
                bukaBalik(row) {
                    this.balik = { id: row.id, no_retur: row.no_retur, perlu: !!row.perlu_konfirmasi_nota };
                    this.$refs.formBalik.reset();
                    this.$refs.dialogBalik.showModal();
                },
                nota: { id: null, no_retur: '', nomor_nota_retur: '', tanggal_nota_retur: '', status_nota: 'MENUNGGU', alasan_tolak_nota: '' },
                tandaNota(status) {
                    return { MENUNGGU: ['badge-warning', 'Menunggu nota'], DISETUJUI: ['badge-success', 'Nota disetujui'], DITOLAK: ['badge-error', 'Nota ditolak'], TIDAK_PERLU: ['badge-ghost', 'Tidak perlu nota'] }[status] || ['badge-ghost', '-'];
                },
                bukaNota(row) {
                    this.nota = { id: row.id, no_retur: row.no_retur, nomor_nota_retur: row.nomor_nota_retur || '', tanggal_nota_retur: (row.tanggal_nota_retur || '').slice(0, 10), status_nota: row.status_nota || 'MENUNGGU', alasan_tolak_nota: '' };
                    this.$refs.dialogNota.showModal();
                    this.muatAcuan(row.id);
                },
                simpanNota() {
                    return this.jalankan('nota', async () => {
                        try {
                            const response = await fetch(`{{ url('retur-pembelian') }}/${this.nota.id}/nota-retur`, {
                                method: 'POST',
                                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                                body: JSON.stringify(this.nota),
                            });
                            const data = await response.json().catch(() => ({}));
                            this.$refs.dialogNota.close();
                            if (!response.ok) { await window.AppAlert.ajaxError(data); this.$refs.dialogNota.showModal(); return; }
                            window.AppAlert.success(data.message);
                            this.fetchData();
                        } catch (error) {
                            window.AppAlert.error('Gagal menyimpan nota retur. Coba lagi.');
                        }
                    });
                },
            })">
            <div class="flex items-center justify-end border-b border-base-300 p-4">
                <label class="input input-bordered flex w-full max-w-xs items-center gap-2">
                    <i class="fa-solid fa-magnifying-glass text-base-content/40"></i>
                    <input type="search" class="grow" placeholder="Cari retur..." x-model="search">
                </label>
            </div>
            <div class="overflow-x-auto">
                <table class="table table-sm tabel-tumpuk">
                    <thead>
                        <tr>
                            <th class="cursor-pointer select-none" @click="sortBy(0)">No. Retur</th>
                            <th class="cursor-pointer select-none" @click="sortBy(1)">Tanggal</th>
                            <th class="cursor-pointer select-none" @click="sortBy(2)">No. Penerimaan Barang</th>
                            <th class="cursor-pointer select-none" @click="sortBy(3)">Alasan</th>
                            @can('lihatNilai', \App\Models\ReturPembelian::class)
                                <th class="text-end">Total Pengurang</th>
                            @endcan
                            <th class="cursor-pointer select-none text-center" @click="sortBy(5)">Status</th>
                            @can('lihatNilai', \App\Models\ReturPembelian::class)
                            <th>Nota Retur</th>
                            @endcan
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('partials.tabel-status', ['kolom' => auth()->user()->can('lihatNilai', \App\Models\ReturPembelian::class) ? 8 : 6])
                        <template x-for="row in rows" :key="row.id">
                            <tr>
                                <td data-label="No. Retur" class="font-bold text-primary" x-text="row.no_retur"></td>
                                <td data-label="Tanggal" x-text="formatTanggal(row.tanggal)"></td>
                                <td data-label="No. Penerimaan" x-text="row.id_lpb"></td>
                                <td data-label="Alasan" x-text="row.alasan"></td>
                                @can('lihatNilai', \App\Models\ReturPembelian::class)
                                <td data-label="Total Pengurang" class="kartu-lepas text-end">
                                    <div class="min-w-0"><span class="whitespace-nowrap font-bold" x-text="formatRupiah(row.total_pengurang ?? row.total_nilai)"></span>
                                    <dl class="ml-auto mt-1 w-full max-w-40 text-xs text-base-content/70" x-show="row.total_pengurang != null">
                                        <template x-for="baris in [
                                            ['Nilai stok', row.total_nilai, ''],
                                            ['Selisih persediaan', row.selisih_persediaan, '- '],
                                            ['Harga pemasok', row.total_pemasok, ''],
                                            ['Porsi diskon', row.porsi_diskon, '- '],
                                            ['Nilai bersih', row.nilai_bersih, ''],
                                            ['PPN dibukukan', row.ppn_dibukukan, '+ '],
                                        ].filter((b) => !['Selisih persediaan', 'Porsi diskon', 'PPN dibukukan'].includes(b[0]) || Math.abs(Number(b[1]) || 0) >= 0.005)" :key="baris[0]">
                                            <div class="flex justify-between gap-2"><dt class="whitespace-nowrap text-left" x-text="baris[0]"></dt><dd class="whitespace-nowrap" x-text="(Number(baris[1]) < 0 ? '' : baris[2]) + formatRupiah(baris[1])"></dd></div>
                                        </template>
                                    </dl></div>
                                </td>
                                @endcan
                                <td data-label="Status" class="text-center">
                                    <div class="min-w-0">
                                        <span class="badge" :class="row.status === 'POSTED' ? 'badge-success' : 'badge-ghost'" x-text="row.status === 'POSTED' ? 'Aktif' : 'Dibalik'"></span>
                                        <span class="badge badge-warning badge-sm mt-1 h-auto" x-show="row.menunggu_pembalikan">Menunggu persetujuan</span>
                                    </div>
                                </td>
                                @can('lihatNilai', \App\Models\ReturPembelian::class)
                                <td data-label="Nota Retur"><div class="min-w-0">
                                    <span class="badge badge-sm h-auto xl:whitespace-nowrap" :class="tandaNota(row.status_nota)[0]" x-text="tandaNota(row.status_nota)[1]"></span>
                                    <span class="mt-1 block 2xl:whitespace-nowrap text-xs" x-show="row.nomor_nota_retur" x-text="`${row.nomor_nota_retur} · ${formatTanggal(row.tanggal_nota_retur)}`"></span>
                                    <span class="mt-1 block 2xl:whitespace-nowrap text-xs text-base-content/60" x-show="Number(row.ppn) > 0" x-text="`PPN nota ${formatRupiah(row.ppn)}${Number(row.ppn_dibukukan) > 0 ? '' : ' (belum dibukukan)'}`"></span>
                                </div></td>
                                @endcan
                                <td data-label="Aksi" class="text-end" :class="!row.can_isi_nota_retur && !row.can_balik && 'max-md:!hidden'">
                                    <button type="button" x-show="row.can_isi_nota_retur" class="btn btn-primary wms-ikon" data-tip="Isi nota retur" :aria-label="`Isi nota retur ${row.no_retur}`" :disabled="sibuk !== null" @click="bukaNota(row)">
                                        <i class="ri-file-edit-line" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" x-show="row.can_balik" class="btn btn-outline btn-error wms-ikon" data-tip="Balik retur" :aria-label="`Balik retur ${row.no_retur}`" :disabled="sibuk !== null" @click="bukaBalik(row)">
                                        <i class="ri-arrow-go-back-line" aria-hidden="true"></i>
                                    </button>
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

            <dialog x-ref="dialogBalik" class="modal">
                <div class="modal-box">
                    <h3 class="mb-3 text-lg font-bold">Balik Retur <span x-text="balik.no_retur"></span></h3>
                    <p class="mb-3 text-sm">Pengajuan dikirim ke Accounting Manager. Stok dan jurnal dibalik setelah disetujui.</p>
                    <form method="POST" x-ref="formBalik" :action="`{{ url('wms-control/retur-pembelian') }}/${balik.id}/reverse`" class="flex flex-col gap-3">
                        @csrf
                        <label class="form-control">
                            <span class="label-text mb-1">Alasan (minimal 10 huruf)</span>
                            <textarea name="reason" rows="2" minlength="10" required class="textarea textarea-bordered w-full"></textarea>
                        </label>
                        <template x-if="balik.perlu">
                            <label class="flex cursor-pointer items-start gap-2 text-sm">
                                <input type="checkbox" name="konfirmasi_nota_dibatalkan" value="1" required class="checkbox checkbox-sm">
                                <span>Nota retur ini sudah dibatalkan di Coretax.</span>
                            </label>
                        </template>
                        <div class="flex justify-end gap-2">
                            <button type="button" class="btn btn-ghost" @click="$refs.dialogBalik.close()">Batal</button>
                            <button type="submit" class="btn btn-error">Ajukan Balik Retur</button>
                        </div>
                    </form>
                </div>
            </dialog>

            <dialog x-ref="dialogNota" class="modal">
                <div class="modal-box">
                    <h3 class="mb-3 text-lg font-bold">Nota Retur <span x-text="nota.no_retur"></span></h3>
                    <p class="mb-3 text-sm" aria-live="polite">
                        Faktur Pajak yang dicantumkan:
                        <span class="loading loading-spinner loading-xs" x-show="memuatAcuan" aria-hidden="true"></span>
                        <span class="break-all font-mono" x-text="memuatAcuan ? 'memuat...' : acuan"></span>
                    </p>
                    <form class="flex flex-col gap-3" @submit.prevent="simpanNota()">
                        <div class="form-control">
                            <label class="label"><span class="label-text">Nomor Nota Retur</span></label>
                            <input type="text" x-model="nota.nomor_nota_retur" maxlength="50" required class="input input-bordered w-full">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Tanggal Nota Retur</span></label>
                            <input type="date" x-model="nota.tanggal_nota_retur" required class="input input-bordered w-full">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Status Nota</span></label>
                            <select x-model="nota.status_nota" required class="select select-bordered w-full">
                                <option value="MENUNGGU">Menunggu persetujuan</option>
                                <option value="DISETUJUI">Disetujui</option>
                                <option value="DITOLAK">Ditolak</option>
                            </select>
                        </div>
                        <div class="form-control" x-show="nota.status_nota === 'DITOLAK'">
                            <label class="label"><span class="label-text">Alasan Ditolak</span></label>
                            <textarea x-model="nota.alasan_tolak_nota" minlength="5" maxlength="255" rows="2" :required="nota.status_nota === 'DITOLAK'" :disabled="nota.status_nota !== 'DITOLAK'" class="textarea textarea-bordered w-full"></textarea>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" class="btn btn-ghost" @click="$refs.dialogNota.close()">Batal</button>
                            <button type="submit" class="btn btn-primary" :disabled="sibuk !== null">
                                <span class="loading loading-spinner loading-xs" x-show="sibuk === 'nota'" aria-hidden="true"></span> Simpan Nota
                            </button>
                        </div>
                    </form>
                </div>
            </dialog>
        </div>
    </div>

    <div id="modal-container"></div>
@endsection
