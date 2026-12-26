@props(['nilai'])
@php($peta = require resource_path('label-kode.php'))
<span {{ $attributes }}>{{ $peta[(string) $nilai] ?? (filled($nilai) ? \Illuminate\Support\Str::of($nilai)->replace('_', ' ')->lower()->ucfirst() : '-') }}</span>
