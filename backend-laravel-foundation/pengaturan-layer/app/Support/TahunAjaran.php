<?php

namespace App\Support;

use App\Enums\Semester;
use Carbon\CarbonInterface;

/** Aturan tahun ajaran: format "2026/2027" (dua tahun berurutan) dan semester bawaan menurut tanggal. */
final class TahunAjaran
{
    /**
     * Bawaan bila admin belum menyimpan pengaturan: Juli–Desember = Ganjil (tahun ini/tahun depan),
     * Januari–Juni = Genap (tahun lalu/tahun ini). Sama dengan perilaku frontend sebelum ada backend.
     *
     * @return array{tahun_ajaran: string, semester: Semester}
     */
    public static function untuk(CarbonInterface $tanggal): array
    {
        $tahun = (int) $tanggal->format('Y');

        if ((int) $tanggal->format('n') >= 7) {
            return ['tahun_ajaran' => $tahun.'/'.($tahun + 1), 'semester' => Semester::Ganjil];
        }

        return ['tahun_ajaran' => ($tahun - 1).'/'.$tahun, 'semester' => Semester::Genap];
    }

    /** \z (bukan $) agar "2026/2027\n" tidak lolos. */
    public static function valid(mixed $nilai): bool
    {
        return is_string($nilai)
            && preg_match('#^(\d{4})/(\d{4})\z#', $nilai, $m) === 1
            && (int) $m[2] === (int) $m[1] + 1;
    }
}
