<?php

namespace App\Policies;

use App\Models\Pengguna;

/**
 * Pengaturan sekolah bersifat singleton, jadi kemampuan dicek terhadap nama kelas model (tanpa instance).
 * Semua peran yang dikenal boleh membaca (tahun ajaran tampil di halaman guru/siswa); hanya admin yang mengubah.
 */
class PengaturanSekolahPolicy extends BasePolicy
{
    public function view(Pengguna $user): bool
    {
        return $this->admin($user) || $this->guru($user) || $this->siswa($user);
    }

    public function update(Pengguna $user): bool
    {
        return $this->admin($user);
    }
}
