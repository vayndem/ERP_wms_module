<dl class="mt-2 text-sm tabular-nums">
    @foreach ($baris as $b)
        <div class="flex flex-wrap justify-between gap-x-3 text-base-content/70">
            <dt class="min-w-0 break-words">{{ $b['label'] }}</dt>
            <dd class="ml-auto whitespace-nowrap">Rp&nbsp;{{ number_format((float) $b['nilai'], 2, ',', '.') }}</dd>
        </div>
    @endforeach
    <div class="flex flex-wrap justify-between gap-x-3 border-t border-base-300 font-semibold">
        <dt>{{ $judul }}</dt>
        <dd class="ml-auto whitespace-nowrap">Rp&nbsp;{{ number_format((float) $total, 2, ',', '.') }}</dd>
    </div>
</dl>
