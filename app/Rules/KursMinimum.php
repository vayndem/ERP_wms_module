<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class KursMinimum implements ValidationRule
{
    public const MATA_UANG = ['USD', 'EUR', 'GBP', 'CHF', 'SGD', 'AUD'];

    public const BATAS = 1000;

    public function __construct(private mixed $mataUang) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $mataUang = is_string($this->mataUang) ? strtoupper($this->mataUang) : '';

        if (in_array($mataUang, self::MATA_UANG, true) && is_numeric($value) && (float) $value < self::BATAS) {
            $fail('Kurs ' . $mataUang . ' minimal Rp ' . number_format(self::BATAS, 0, ',', '.') . ' per 1 ' . $mataUang . '. Periksa lagi angka yang diisi.');
        }
    }
}
