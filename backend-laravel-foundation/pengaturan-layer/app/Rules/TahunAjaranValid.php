<?php

namespace App\Rules;

use App\Support\TahunAjaran;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Tahun ajaran berformat 2026/2027: dua tahun empat digit yang berurutan. */
class TahunAjaranValid implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! TahunAjaran::valid($value)) {
            $fail('Tahun ajaran harus berformat 2026/2027 (dua tahun yang berurutan).');
        }
    }
}
