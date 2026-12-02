<?php

namespace App\Console\Commands;

use App\Services\Sekolah\DataSekolah;
use App\Services\Sekolah\PemekarJadwal;
use App\Services\Sekolah\PengisiDataSekolah;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

/**
 * php artisan simba:isi-data-sekolah [--cek] [--file=...]
 *
 * Mengisi akun & data sekolah FIKTIF (admin tambahan, guru, siswa, kelas, mapel, jadwal 2 semester) dari
 * database/data/sekolah.json. Hanya untuk database yang belum berisi data sekolah; menolak bila sudah ada.
 * --cek hanya memeriksa berkas (tanpa database). Tidak mencetak password apa pun.
 */
class IsiDataSekolah extends Command
{
    protected $signature = 'simba:isi-data-sekolah
        {--cek : Hanya periksa berkas data & tampilkan ringkasan; tidak menyentuh database}
        {--file= : Lokasi sekolah.json (bawaan: database/data/sekolah.json)}';

    protected $description = 'Isi akun & data sekolah fiktif (guru, siswa, kelas, mapel, jadwal) dari database/data/sekolah.json.';

    public function handle(PengisiDataSekolah $pengisi): int
    {
        $path = (string) ($this->option('file') ?: database_path('data/sekolah.json'));

        try {
            $data = DataSekolah::dariBerkas($path);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $masalah = $data->periksa();
        if ($masalah !== []) {
            $this->error('Berkas data tidak valid:');
            foreach (array_slice($masalah, 0, 20) as $m) {
                $this->line(" - {$m}");
            }

            return self::FAILURE;
        }

        $jadwal = (new PemekarJadwal($data))->hitung();
        $this->info('Berkas data valid.');
        foreach ($data->ringkasan() as $k => $v) {
            $this->line("  {$k}: {$v}");
        }
        foreach ($jadwal as $semester => $n) {
            $this->line("  jadwal semester {$semester}: {$n} sesi");
        }

        if ($this->option('cek')) {
            return self::SUCCESS;
        }

        $alasan = $pengisi->prasyarat($data);
        if ($alasan !== []) {
            $this->error('Ditolak, tidak ada yang diubah:');
            foreach (array_slice($alasan, 0, 20) as $a) {
                $this->line(" - {$a}");
            }

            return self::FAILURE;
        }

        try {
            $hasil = $pengisi->isi($data);
        } catch (Throwable $e) {
            $this->error('Gagal mengisi data (semua perubahan dibatalkan): '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Data sekolah terisi:');
        foreach ($hasil as $k => $v) {
            $this->line("  {$k}: {$v}");
        }
        $this->warn('Hapus variabel ISI_DATA_SEKOLAH dari environment bila dipakai lewat start.sh.');

        return self::SUCCESS;
    }
}
