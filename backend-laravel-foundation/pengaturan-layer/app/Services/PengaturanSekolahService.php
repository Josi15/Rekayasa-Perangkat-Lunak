<?php

namespace App\Services;

use App\Models\PengaturanSekolah;
use App\Support\TahunAjaran;
use Illuminate\Support\Facades\DB;

class PengaturanSekolahService
{
    /**
     * Pengaturan saat ini. Bila admin belum pernah menyimpan, kembalikan nilai bawaan (nama dari config,
     * tahun ajaran + semester dari tanggal hari ini) TANPA menulis ke database: GET tidak punya efek samping,
     * dan tahun ajaran bawaan ikut berganti sendiri sampai admin menetapkannya.
     */
    public function ambil(): PengaturanSekolah
    {
        $tersimpan = PengaturanSekolah::query()->find(PengaturanSekolah::ID);

        if ($tersimpan !== null) {
            return $tersimpan;
        }

        return (new PengaturanSekolah)->forceFill(['id_pengaturan' => PengaturanSekolah::ID] + $this->bawaan());
    }

    /**
     * Ubah sebagian atau seluruh field. Field yang tidak dikirim dipertahankan; bila belum ada baris,
     * field itu diisi nilai bawaan. Aman dari dua PATCH pertama yang bersamaan: insertOrIgnore (ON CONFLICT DO NOTHING)
     * lalu baris dikunci sebelum diubah.
     *
     * @param  array{nama_sekolah?: string, tahun_ajaran?: string, semester?: string}  $data
     */
    public function ubah(array $data): PengaturanSekolah
    {
        if (isset($data['nama_sekolah'])) {
            $data['nama_sekolah'] = trim($data['nama_sekolah']);
        }

        return DB::transaction(function () use ($data): PengaturanSekolah {
            $sekarang = now();

            PengaturanSekolah::query()->insertOrIgnore([
                'id_pengaturan' => PengaturanSekolah::ID,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ] + array_map(fn ($nilai) => $nilai instanceof \BackedEnum ? $nilai->value : $nilai, $this->bawaan()));

            $pengaturan = PengaturanSekolah::query()->lockForUpdate()->findOrFail(PengaturanSekolah::ID);
            $pengaturan->fill($data)->save();

            return $pengaturan;
        });
    }

    /** @return array{nama_sekolah: string, tahun_ajaran: string, semester: \App\Enums\Semester} */
    private function bawaan(): array
    {
        return ['nama_sekolah' => (string) config('pengaturan.nama_sekolah_awal')] + TahunAjaran::untuk(now());
    }
}
