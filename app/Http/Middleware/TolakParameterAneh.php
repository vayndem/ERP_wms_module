<?php

namespace App\Http\Middleware;

use Closure;
use DateTime;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TolakParameterAneh
{
    private const TANGGAL = ['from', 'to', 'as_of', 'dari', 'sampai', 'per_tanggal', 'date_from', 'date_to'];
    private const PERIODE = ['periode', 'masa'];
    private const BILANGAN = [
        'draw' => [0, PHP_INT_MAX], 'start' => [0, PHP_INT_MAX], 'length' => [-1, PHP_INT_MAX],
        'page' => [0, PHP_INT_MAX], 'per_page' => [0, PHP_INT_MAX],
        'bulan' => [0, 12], 'tahun' => [0, 9999], 'tahun_pajak' => [0, 9999],
    ];
    private const KATA_SAH = ['per_page' => 'all'];

    public function handle(Request $request, Closure $next): Response
    {
        $query = $request->query->all();

        foreach ($query as $kunci => $nilai) {
            abort_unless($this->wajar((string) $kunci, $nilai, $query), 422, "Parameter {$kunci} tidak valid.");
        }

        return $next($request);
    }

    private function wajar(string $kunci, mixed $nilai, array $query): bool
    {
        if ($kunci === 'filters') {
            return is_array($nilai) && $this->skalarSemua($nilai);
        }

        if ($kunci === 'search') {
            return !is_array($nilai) || (isset($query['draw']) && $this->skalarSemua($nilai));
        }

        if ($kunci === 'columns') {
            return is_array($nilai) && collect($nilai)->every(fn ($kolom) => is_array($kolom)
                && collect($kolom)->every(fn ($isi) => !is_array($isi) || $this->skalarSemua($isi)));
        }

        if ($kunci === 'order') {
            return is_array($nilai) && collect($nilai)->every(fn ($urutan) => is_array($urutan)
                && $this->skalarSemua($urutan)
                && ctype_digit((string) ($urutan['column'] ?? ''))
                && is_array($query['columns'] ?? null)
                && array_key_exists((int) $urutan['column'], $query['columns'])
                && in_array(strtolower((string) ($urutan['dir'] ?? 'asc')), ['asc', 'desc'], true));
        }

        if (is_array($nilai)) {
            return false;
        }

        if ($nilai === null || $nilai === '') {
            return true;
        }

        if (strtolower((string) $nilai) === (self::KATA_SAH[$kunci] ?? null)) {
            return true;
        }

        if (in_array($kunci, self::TANGGAL, true)) {
            $tanggal = DateTime::createFromFormat('!Y-m-d', (string) $nilai);

            return $tanggal !== false && $tanggal->format('Y-m-d') === $nilai;
        }

        if (in_array($kunci, self::PERIODE, true)) {
            return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $nilai) === 1;
        }

        if (isset(self::BILANGAN[$kunci])) {
            [$minimal, $maksimal] = self::BILANGAN[$kunci];
            return preg_match('/^-?\d{1,18}$/', (string) $nilai) === 1 && (int) $nilai >= $minimal && (int) $nilai <= $maksimal;
        }

        return true;
    }

    private function skalarSemua(array $nilai): bool
    {
        return collect($nilai)->every(fn ($isi) => !is_array($isi));
    }
}
