<dl class="ml-auto w-full max-w-md px-4 py-3 text-sm tabular-nums">
    @foreach ($baris as $b)
        @if (($b['tetap'] ?? false) || abs((float) $b['nilai']) >= 0.005)
            <div @class(['flex flex-wrap justify-between gap-x-4 py-1', 'border-t-2 border-base-content/30 font-bold' => $b['jumlah'] ?? false])>
                <dt>{{ $b['label'] }}</dt>
                <dd class="ml-auto whitespace-nowrap">{{ ($b['kurang'] ?? false) ? '- ' : '' }}@isset($desimal)Rp&nbsp;{{ number_format((float) $b['nilai'], $desimal, ',', '.') }}@else<x-angka :n="$b['nilai']" />@endisset</dd>
            </div>
        @endif
    @endforeach
</dl>
