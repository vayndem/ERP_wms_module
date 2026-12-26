<dialog id="createReturModal" class="modal">
    <div class="modal-box flex max-w-4xl flex-col p-0" x-data="returPembelianForm({ documentNumber: '{{ $documentNumber }}' })">
        <div class="shrink-0 bg-primary px-6 py-4 text-primary-content">
            <h3 class="text-lg font-bold"><i class="fa-solid fa-rotate-left"></i> Buat Retur Pembelian Baru</h3>
        </div>
        <form @submit.prevent="submit()" class="flex min-h-0 flex-1 flex-col">
            <div class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6">
                <div class="rounded-lg border border-base-300 p-4">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="form-control">
                            <label class="label"><span class="label-text font-semibold">Nomor Retur</span></label>
                            <input type="text" class="input input-bordered bg-base-200" :value="documentNumber" readonly>
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text font-semibold">Pilih Penerimaan Barang <span class="text-error">*</span></span></label>
                            <select class="select select-bordered" x-model="idLpb" @change="loadLpbDetail()" required
                                data-app-picker data-placeholder="Cari nomor penerimaan barang, PO, atau supplier...">
                                <option value=""></option>
                                @foreach ($lpbs as $lpb)
                                    <option value="{{ $lpb->id_lpb }}" data-id="{{ $lpb->id }}">
                                        {{ $lpb->id_lpb }} — {{ $lpb->pembelian->supplier->nama ?? '-' }} ({{ $lpb->tanggal?->format('d-m-Y') }}){{ $lpb->no_invoice ? ' — sudah ditagih' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text font-semibold">Tanggal Retur <span class="text-error">*</span></span></label>
                            <input type="date" x-model="tanggal" class="input input-bordered" required>
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text font-semibold">Alasan Retur <span class="text-error">*</span></span></label>
                            <input type="text" x-model="alasan" class="input input-bordered" placeholder="Contoh: barang rusak, tidak sesuai spesifikasi" required maxlength="1000">
                        </div>
                    </div>
                    <div class="alert alert-info mt-4 text-sm" x-show="lpbInfo.no_invoice" x-cloak>
                        <i class="fa-solid fa-circle-info"></i>
                        <span x-show="!lpbInfo.invoice_lunas">
                            Penerimaan barang ini sudah ditagih pada invoice <span x-text="lpbInfo.no_invoice" class="font-bold"></span>.
                            Nilai retur akan mengurangi sisa hutang invoice tersebut; kelebihannya (jika ada) menjadi uang muka supplier.
                        </span>
                        <span x-show="lpbInfo.invoice_lunas">
                            Invoice <span x-text="lpbInfo.no_invoice" class="font-bold"></span> untuk penerimaan barang ini sudah lunas.
                            Seluruh nilai retur akan dicatat sebagai uang muka supplier untuk pembayaran berikutnya.
                        </span>
                    </div>
                </div>

                <div class="mt-4 rounded-lg border border-base-300 p-4">
                    <h6 class="mb-3 font-bold"><i class="fa-solid fa-boxes-stacked text-primary"></i> Barang yang Diretur</h6>
                    <div class="overflow-x-auto">
                        <table class="table table-sm tabel-tumpuk">
                            <thead>
                                <tr>
                                    <th class="text-center">#</th>
                                    <th>Nama Bahan</th>
                                    <th class="text-center">Tersedia untuk Retur</th>
                                    @can('lihatNilai', \App\Models\ReturPembelian::class)
                                    <th class="text-end">Harga LPB</th>
                                    @endcan
                                    <th class="text-center">Jumlah Retur</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-if="items.length === 0">
                                    <tr>
                                        <td colspan="5" class="py-3 text-center text-base-content/50" x-text="memuat ? 'Memuat barang...' : idLpb ? 'Tidak ada barang yang masih tersedia untuk diretur pada penerimaan barang ini.' : 'Pilih penerimaan barang terlebih dahulu.'"></td>
                                    </tr>
                                </template>
                                <template x-for="(item, idx) in items" :key="`${item.id}-${item.layer_id ?? ''}`">
                                    <tr>
                                        <td class="text-center" data-label="#" x-text="idx + 1"></td>
                                        <td class="font-bold" data-label="Nama Bahan">
                                            <div class="min-w-0">
                                            <span x-text="item.nama_bahan"></span>
                                            <span class="badge badge-error badge-sm whitespace-nowrap" x-show="item.kondisi === 'DITOLAK_QC'">Ditolak QC</span>
                                            </div>
                                        </td>
                                        <td class="text-center font-bold text-success" data-label="Tersedia" x-text="Number(item.jumlah_tersedia_retur).toLocaleString('id-ID', { maximumFractionDigits: 6 })"></td>
                                        @can('lihatNilai', \App\Models\ReturPembelian::class)
                                        <td class="text-end" data-label="Harga LPB" x-text="formatRupiah(item.harga || 0)"></td>
                                        @endcan
                                        <td class="text-center" data-label="Jumlah Retur">
                                            <input type="number" data-money-input data-quantity data-decimals="6" @input.debounce.500ms="pratinjau()" :aria-label="`Jumlah retur ${item.nama_bahan}`" step="any" min="0" :max="item.jumlah_tersedia_retur" x-model.number="item.jumlah_retur" class="input input-bordered input-sm text-end">
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-4 rounded-lg border border-base-300 p-4" x-show="memuatPratinjau || galatPratinjau || (nilai && bisaLihatNilai)" x-cloak aria-live="polite">
                    <h6 class="mb-2 font-bold" x-text="bisaLihatNilai ? 'Nilai Retur' : 'Pemeriksaan jumlah'"></h6>
                    <p class="flex items-center gap-2 text-sm" x-show="memuatPratinjau"><span class="loading loading-spinner loading-sm" aria-hidden="true"></span> <span x-text="bisaLihatNilai ? 'Menghitung nilai retur...' : 'Memeriksa jumlah...'"></span></p>
                    <div class="alert alert-error text-sm" x-show="galatPratinjau && !memuatPratinjau">
                        <span x-text="galatPratinjau"></span>
                        <button type="button" class="btn btn-sm" @click="pratinjau()">Hitung ulang</button>
                    </div>
                    <template x-if="bisaLihatNilai && nilai && !memuatPratinjau">
                        <dl class="grid grid-cols-2 gap-y-1 text-sm">
                            <dt>Harga barang dari pemasok</dt><dd class="text-end" x-text="formatRupiah(nilai.total_pemasok)"></dd>
                            <dt>Porsi diskon</dt><dd class="text-end" x-text="formatRupiah(nilai.porsi_diskon)"></dd>
                            <dt class="font-bold">Nilai bersih retur</dt><dd class="text-end font-bold" x-text="formatRupiah(nilai.nilai_bersih)"></dd>
                            <dt>PPN yang dibalik lewat nota retur</dt><dd class="text-end" x-text="formatRupiah(nilai.ppn)"></dd>
                            <template x-if="nilai.no_faktur_pajak_acuan">
                                <div class="col-span-2 flex flex-wrap justify-between gap-x-3"><dt>Faktur Pajak di nota retur</dt><dd class="break-all font-mono" x-text="nilai.no_faktur_pajak_acuan"></dd></div>
                            </template>
                        </dl>
                    </template>
                </div>
            </div>
            <div class="flex shrink-0 justify-end gap-2 border-t border-base-300 bg-base-100 px-6 py-4">
                <button type="button" class="btn btn-ghost" onclick="closeAjaxModal(this)">Batal</button>
                <button type="submit" class="btn btn-primary" :disabled="submitting || memuat || memuatPratinjau">
                    <span x-show="submitting" class="loading loading-spinner loading-sm"></span>
                    <i class="fa-solid fa-floppy-disk" x-show="!submitting"></i> Simpan Retur
                </button>
            </div>
        </form>
    </div>
</dialog>

<script>
    function returPembelianForm(config) {
        return {
            documentNumber: config.documentNumber,
            bisaLihatNilai: @js(auth()->user()->can('lihatNilai', \App\Models\ReturPembelian::class)),
            idLpb: '',
            lpbId: '',
            tanggal: '{{ now()->toDateString() }}',
            alasan: '',
            items: [],
            lpbInfo: {},
            submitting: false,
            memuat: false,
            memuatPratinjau: false,
            galatPratinjau: '',
            nilai: null,
            urutan: 0,

            barisDiisi() {
                return this.items.filter((item) => Number(item.jumlah_retur) > 0).map((item) => ({
                    lpb_detail_id: item.id, layer_id: item.layer_id, jumlah_retur: item.jumlah_retur,
                }));
            },

            async pratinjau() {
                const giliran = ++this.urutan;
                const details = this.barisDiisi();
                this.nilai = null;
                this.galatPratinjau = '';
                const url = @js(\Illuminate\Support\Facades\Route::has('retur-pembelian.pratinjau') ? route('retur-pembelian.pratinjau') : null);
                if (!url || !this.lpbId || details.length === 0) { this.memuatPratinjau = false; return; }
                const lebih = this.items.find((item) => Number(item.jumlah_retur) > Number(item.jumlah_tersedia_retur));
                if (lebih) { this.memuatPratinjau = false; this.galatPratinjau = `Jumlah retur ${lebih.nama_bahan} melebihi yang tersedia (${lebih.jumlah_tersedia_retur}).`; return; }
                this.memuatPratinjau = true;
                try {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                        body: JSON.stringify({ lpb_id: this.lpbId, details }),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (giliran !== this.urutan) return;
                    if (!response.ok || !data.success) {
                        this.galatPratinjau = Object.values(data.errors || {}).flat()[0] || data.message || 'Nilai retur belum bisa dihitung.';
                    } else {
                        this.nilai = data.data;
                    }
                } catch (error) {
                    if (giliran === this.urutan) this.galatPratinjau = 'Nilai retur belum bisa dihitung. Periksa koneksi.';
                }
                if (giliran === this.urutan) this.memuatPratinjau = false;
            },

            async loadLpbDetail() {
                this.items = [];
                this.lpbInfo = {};
                this.urutan++;
                this.nilai = null;
                this.galatPratinjau = '';
                this.memuatPratinjau = false;
                if (!this.idLpb) { this.lpbId = ''; return; }
                const option = this.$root.querySelector(`option[value="${CSS.escape(this.idLpb)}"]`);
                this.lpbId = option?.dataset.id || '';
                this.memuat = true;
                try {
                    const url = '{{ route('retur-pembelian.get-lpb-detail', ':id_lpb') }}'.replace(':id_lpb', this.idLpb);
                    const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                    const res = await response.json();
                    if (!res.success || !res.items.length) { this.items = []; return; }
                    this.items = res.items.map((item) => ({ ...item, jumlah_retur: 0 }));
                    this.lpbInfo = res.lpb || {};
                } catch (error) {
                    window.AppAlert.error('Gagal memuat detail penerimaan barang.');
                } finally {
                    this.memuat = false;
                }
            },

            async submit() {
                if (!this.lpbId) { window.AppAlert.warning('Pilih penerimaan barang terlebih dahulu.'); return; }
                if (!this.items.some((item) => Number(item.jumlah_retur) > 0)) {
                    window.AppAlert.warning('Isi jumlah retur untuk minimal satu barang.');
                    return;
                }

                this.submitting = true;
                try {
                    const payload = {
                        no_retur: this.documentNumber, lpb_id: this.lpbId, tanggal: this.tanggal, alasan: this.alasan,
                        details: this.barisDiisi(),
                    };
                    const response = await fetch('{{ route('retur-pembelian.store') }}', {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                        body: JSON.stringify(payload),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) { window.AppAlert.ajaxError(data); return; }
                    window.AppAlert.auto(data);
                    window.dispatchEvent(new CustomEvent('wms:table-refresh'));
                    this.$root.closest('dialog').close();
                } catch (error) {
                    window.AppAlert.error('Gagal menyimpan retur pembelian.');
                } finally {
                    this.submitting = false;
                }
            },
        };
    }
</script>
