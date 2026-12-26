@extends('layouts.app')

@section('content')
    <div class="content-page" x-data="{
        memproses: '',
        putuskan(form) {
            const data = form.dataset;
            const setuju = data.keputusan === 'setuju';
            const teks = `${setuju ? 'Setujui' : 'Tolak'} permintaan ${data.nomor} (${data.jenis}): ${data.ringkasan}? ${setuju ? 'Tindakan langsung dijalankan.' : 'Dokumennya tidak diubah.'}`;
            window.AppAlert.confirm(teks, { title: setuju ? 'Setujui permintaan?' : 'Tolak permintaan?', confirmButtonText: setuju ? 'Ya, setujui' : 'Ya, tolak' })
                .then((hasil) => {
                    if (!hasil.isConfirmed) return;
                    this.memproses = data.nomor;
                    form.submit();
                });
        },
    }" @pageshow.window="memproses = ''">
        <div role="status" x-show="memproses" x-cloak class="alert alert-info mb-4">
            <span class="loading loading-spinner loading-sm" aria-hidden="true"></span>
            <span>Memproses keputusan <span x-text="memproses"></span>...</span>
        </div>
        <div class="mb-4">
            <h3 class="text-2xl font-bold">Antrean Persetujuan</h3>
            <p class="text-base-content/60">Pembalikan dokumen dan perubahan bagan akun menunggu keputusan Accounting Manager sebelum benar-benar dijalankan.</p>
        </div>

        @if (session('success'))
            <div class="alert alert-success mb-4">
                <i class="fa-solid fa-circle-check"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error mb-4">
                <i class="fa-solid fa-circle-exclamation"></i>
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $pesan)
                        <li>{{ $pesan }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card border border-base-300 bg-base-100 shadow-sm">
            <div class="p-4">
                <div role="tablist" class="wms-pilihan">
                    @foreach (['PENDING' => 'Menunggu', 'APPROVED' => 'Disetujui', 'REJECTED' => 'Ditolak'] as $kunci => $label)
                        <a role="tab" href="{{ route('permintaan-persetujuan.index', ['status' => $kunci]) }}" class="wms-pilihan-item {{ $status === $kunci ? 'tab-active' : '' }}">
                            {{ $label }}
                            @if ($kunci === 'PENDING' && $jumlahPending > 0)
                                <span class="badge badge-warning badge-sm ml-2">{{ $jumlahPending }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="overflow-x-auto px-4 pb-4">
                <table class="table table-sm tabel-tumpuk">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Jenis</th>
                            <th>Ringkasan</th>
                            <th>Alasan</th>
                            <th>Pemohon</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($permintaan as $item)
                            <tr>
                                <td data-label="Nomor" class="font-mono text-xs">{{ $item->nomor }}</td>
                                <td data-label="Jenis"><div class="min-w-0">
                                    <div>{{ \App\Models\PermintaanPersetujuan::LABEL_JENIS[$item->jenis] ?? $item->jenis }}</div>
                                    <div class="text-xs text-base-content/50">{{ $item->sub_jenis }}</div>
                                </div></td>
                                <td data-label="Ringkasan">{{ $item->ringkasan }}</td>
                                <td data-label="Alasan" class="max-w-xs text-xs text-base-content/70">{{ $item->alasan }}</td>
                                <td data-label="Pemohon"><div class="min-w-0">
                                    <div>{{ $item->pemohon?->name ?? '-' }}</div>
                                    <div class="text-xs text-base-content/50">{{ $item->created_at?->format('d-m-Y H:i') }}</div>
                                </div></td>
                                <td data-label="Status"><div class="min-w-0">
                                    @if ($item->status === 'PENDING')
                                        <span class="badge badge-warning">Menunggu</span>
                                    @elseif ($item->status === 'APPROVED')
                                        <span class="badge badge-success">Disetujui</span>
                                    @else
                                        <span class="badge badge-error">Ditolak</span>
                                    @endif
                                    @if ($item->pemutus)
                                        <div class="text-xs text-base-content/50">
                                            {{ $item->pemutus->name }} &middot; {{ $item->diputuskan_pada?->format('d-m-Y H:i') }}
                                        </div>
                                    @endif
                                    @if ($item->catatan_checker)
                                        <div class="text-xs italic text-base-content/50">{{ $item->catatan_checker }}</div>
                                    @endif
                                </div></td>
                                <td data-label="Aksi" class="text-end"><div class="min-w-0">
                                    @can('decide', $item)
                                        <div class="flex justify-end gap-1">
                                            <form method="POST" action="{{ route('permintaan-persetujuan.approve', $item) }}" @submit.prevent="putuskan($el)"
                                                data-keputusan="setuju" data-nomor="{{ $item->nomor }}" data-ringkasan="{{ $item->ringkasan }}"
                                                data-jenis="{{ \App\Models\PermintaanPersetujuan::LABEL_JENIS[$item->jenis] ?? $item->jenis }}">
                                                @csrf
                                                <button type="submit" class="btn btn-success btn-xs wms-ikon" data-tip="Setujui" aria-label="Setujui {{ $item->nomor }}" :disabled="memproses !== ''"><i class="ri-check-line" aria-hidden="true"></i></button>
                                            </form>
                                            <form method="POST" action="{{ route('permintaan-persetujuan.reject', $item) }}" @submit.prevent="putuskan($el)"
                                                data-keputusan="tolak" data-nomor="{{ $item->nomor }}" data-ringkasan="{{ $item->ringkasan }}"
                                                data-jenis="{{ \App\Models\PermintaanPersetujuan::LABEL_JENIS[$item->jenis] ?? $item->jenis }}">
                                                @csrf
                                                <button type="submit" class="btn btn-error btn-xs wms-ikon" data-tip="Tolak" aria-label="Tolak {{ $item->nomor }}" :disabled="memproses !== ''"><i class="ri-close-circle-line" aria-hidden="true"></i></button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-xs text-base-content/40">&mdash;</span>
                                    @endcan
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-6 text-center text-base-content/50">Tidak ada permintaan pada status ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-4 pb-4">
                {{ $permintaan->links() }}
            </div>
        </div>

        <div class="mt-4 alert alert-info">
            <i class="fa-solid fa-circle-info"></i>
            <span>Pemohon tidak bisa menyetujui permintaannya sendiri. Aturan itu ditegakkan di service, bukan hanya di policy, sehingga Super Admin pun tidak bisa melewatinya.</span>
        </div>
    </div>
@endsection
