<template x-if="loading">
    <tr>
        <td colspan="{{ $kolom }}" class="py-6 text-center text-base-content/60" role="status">
            <span class="loading loading-spinner loading-sm" aria-hidden="true"></span> Memuat data...
        </td>
    </tr>
</template>
<template x-if="!loading && error">
    <tr>
        <td colspan="{{ $kolom }}" class="py-6 text-center">
            <div role="alert" class="flex flex-col items-center gap-2">
                <span class="text-error"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> <span x-text="error"></span></span>
                <button type="button" class="btn btn-outline btn-sm" @click="fetchData()">
                    <i class="fa-solid fa-rotate-right" aria-hidden="true"></i> Coba lagi
                </button>
            </div>
        </td>
    </tr>
</template>
<template x-if="!loading && !error && rows.length === 0">
    <tr>
        <td colspan="{{ $kolom }}" class="py-6 text-center text-base-content/60">{{ $kosong ?? 'Data tidak ditemukan' }}</td>
    </tr>
</template>
