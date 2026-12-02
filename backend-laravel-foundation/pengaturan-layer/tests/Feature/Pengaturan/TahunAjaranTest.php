<?php

namespace Tests\Feature\Pengaturan;

use App\Enums\Semester;
use App\Rules\TahunAjaranValid;
use App\Support\TahunAjaran;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Logika murni tahun ajaran (tanpa database). */
class TahunAjaranTest extends TestCase
{
    /** @return array<string, array{string, string, Semester}> */
    public static function tanggalDanTerm(): array
    {
        return [
            'akhir Juni masih genap tahun ajaran lama' => ['2026-06-30', '2025/2026', Semester::Genap],
            'awal Juli mulai ganjil' => ['2026-07-01', '2026/2027', Semester::Ganjil],
            'akhir Desember masih ganjil' => ['2026-12-31', '2026/2027', Semester::Ganjil],
            'awal Januari genap tahun ajaran yang sama' => ['2027-01-01', '2026/2027', Semester::Genap],
            'pertengahan tahun' => ['2027-03-15', '2026/2027', Semester::Genap],
        ];
    }

    #[DataProvider('tanggalDanTerm')]
    public function test_term_bawaan_menurut_tanggal(string $tanggal, string $tahunAjaran, Semester $semester): void
    {
        $hasil = TahunAjaran::untuk(Carbon::parse($tanggal));

        $this->assertSame($tahunAjaran, $hasil['tahun_ajaran']);
        $this->assertSame($semester, $hasil['semester']);
    }

    /** @return array<string, array{mixed, bool}> */
    public static function nilaiTahunAjaran(): array
    {
        return [
            'valid' => ['2026/2027', true],
            'valid abad lain' => ['1999/2000', true],
            'tidak berurutan' => ['2026/2028', false],
            'mundur' => ['2027/2026', false],
            'sama' => ['2026/2026', false],
            'strip' => ['2026-2027', false],
            'dua digit' => ['26/27', false],
            'kosong' => ['', false],
            'spasi di ujung' => ['2026/2027 ', false],
            'baris baru di ujung' => ["2026/2027\n", false],
            'angka bukan string' => [20262027, false],
            'null' => [null, false],
            'array' => [['2026/2027'], false],
            'digit non-ASCII' => ['٢٠٢٦/٢٠٢٧', false],
        ];
    }

    #[DataProvider('nilaiTahunAjaran')]
    public function test_validasi_format_tahun_ajaran(mixed $nilai, bool $diharapkan): void
    {
        $this->assertSame($diharapkan, TahunAjaran::valid($nilai));

        // String kosong dilewati Laravel untuk rule non-implisit; di request nyata ia ditangkap rule 'string'/'required_without_all'.
        if ($nilai !== '') {
            $lolos = Validator::make(['t' => $nilai], ['t' => [new TahunAjaranValid]])->passes();
            $this->assertSame($diharapkan, $lolos);
        }
    }
}
