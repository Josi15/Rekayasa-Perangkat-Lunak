<?php

namespace App\Services\Sekolah;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Menulis data sekolah ke database dalam SATU transaksi (gagal di tengah = tidak ada yang tersimpan).
 * Password sudah berupa hash di berkas data, jadi disisipkan langsung lewat query builder (tidak di-hash ulang).
 */
class PengisiDataSekolah
{
    private const CHUNK = 500;

    /**
     * Alasan penolakan; kosong = boleh lanjut. Hanya boleh mengisi database yang belum berisi data sekolah
     * (satu-satunya data yang boleh ada: akun admin).
     *
     * @return list<string>
     */
    public function prasyarat(DataSekolah $d): array
    {
        $m = [];
        foreach (['pengguna', 'kelas', 'mata_pelajaran', 'siswa_kelas', 'jadwal'] as $t) {
            if (! Schema::hasTable($t)) {
                return ["Tabel '{$t}' belum ada. Jalankan: php artisan migrate"];
            }
        }
        $bukanAdmin = DB::table('pengguna')->where('peran', '!=', 'admin')->count();
        if ($bukanAdmin > 0) {
            $m[] = "Sudah ada {$bukanAdmin} akun guru/siswa. Perintah ini hanya untuk database tanpa data sekolah.";
        }
        foreach (['kelas', 'mata_pelajaran', 'siswa_kelas', 'jadwal'] as $t) {
            $n = DB::table($t)->count();
            if ($n > 0) {
                $m[] = "Tabel {$t} sudah berisi {$n} baris.";
            }
        }

        // Bentrok dengan akun yang sudah ada (mis. admin.sekolah).
        $username = $email = [];
        foreach (['admin', 'guru', 'siswa'] as $k) {
            foreach ($d->data[$k] as $a) {
                $username[] = mb_strtolower($a['username']);
                $email[] = mb_strtolower($a['email']);
            }
        }
        foreach (array_chunk($username, 1000) as $c) {
            foreach (DB::table('pengguna')->whereIn(DB::raw('lower(username)'), $c)->pluck('username') as $u) {
                $m[] = "Username sudah dipakai: {$u}.";
            }
        }
        foreach (array_chunk($email, 1000) as $c) {
            foreach (DB::table('pengguna')->whereIn(DB::raw('lower(email)'), $c)->pluck('email') as $u) {
                $m[] = "Email sudah dipakai: {$u}.";
            }
        }

        return $m;
    }

    /** @return array<string,int> jumlah baris yang dibuat */
    public function isi(DataSekolah $d): array
    {
        $dt = $d->data;
        $now = now();
        $jumlah = [];

        DB::transaction(function () use ($d, $dt, $now, &$jumlah): void {
            // 1. pengguna: admin, guru, siswa
            $baris = [];
            foreach ($dt['admin'] as $a) {
                $baris[] = $this->pengguna($a, 'admin', $now) + ['nisn' => null, 'nip' => null];
            }
            foreach ($dt['guru'] as $a) {
                $baris[] = $this->pengguna($a, 'guru', $now) + ['nisn' => null, 'nip' => $a['nip']];
            }
            foreach ($dt['siswa'] as $a) {
                $baris[] = $this->pengguna($a, 'siswa', $now) + ['nisn' => $a['nisn'], 'nip' => null];
            }
            foreach (array_chunk($baris, self::CHUNK) as $c) {
                DB::table('pengguna')->insert($c);
            }
            $idPengguna = $this->petaId('pengguna', 'username', 'id_pengguna', array_column($baris, 'username'));

            // 2. mata pelajaran: satu per guru (satu guru = satu mapel)
            $mapel = [];
            foreach ($dt['guru'] as $g) {
                $mapel[] = ['nama_mapel' => $g['mapel'], 'id_guru' => $idPengguna[$g['username']], 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('mata_pelajaran')->insert($mapel);
            $idMapelGuru = DB::table('mata_pelajaran')->pluck('id_mapel', 'id_guru')->all();

            // 3. kelas + anggota
            $kelas = [];
            foreach ($dt['kelas'] as $k) {
                $kelas[] = ['nama_kelas' => $k['nama'], 'id_wali' => $idPengguna[$k['wali']], 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('kelas')->insert($kelas);
            $idKelas = DB::table('kelas')->pluck('id_kelas', 'nama_kelas')->all();

            $anggota = [];
            foreach ($dt['siswa'] as $s) {
                $anggota[] = ['id_siswa' => $idPengguna[$s['username']], 'id_kelas' => $idKelas[$s['kelas']], 'created_at' => $now, 'updated_at' => $now];
            }
            foreach (array_chunk($anggota, self::CHUNK) as $c) {
                DB::table('siswa_kelas')->insert($c);
            }

            // 4. jadwal (kedua semester)
            $buf = [];
            $nJadwal = 0;
            foreach ((new PemekarJadwal($d))->baris() as $b) {
                $idGuru = $idPengguna[$b['guru']];
                $buf[] = [
                    'id_mapel' => $idMapelGuru[$idGuru],
                    'id_kelas' => $idKelas[$b['kelas']],
                    'id_guru' => $idGuru,
                    'waktu_mulai' => $b['mulai'],
                    'waktu_selesai' => $b['selesai'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (count($buf) >= 1500) {
                    DB::table('jadwal')->insert($buf);
                    $nJadwal += count($buf);
                    $buf = [];
                }
            }
            if ($buf !== []) {
                DB::table('jadwal')->insert($buf);
                $nJadwal += count($buf);
            }

            $jumlah = [
                'admin' => count($dt['admin']), 'guru' => count($dt['guru']), 'siswa' => count($dt['siswa']),
                'kelas' => count($kelas), 'mata_pelajaran' => count($mapel), 'siswa_kelas' => count($anggota), 'jadwal' => $nJadwal,
            ];
        });

        return $jumlah;
    }

    /** @param array<string,mixed> $a */
    private function pengguna(array $a, string $peran, $now): array
    {
        return [
            'username' => $a['username'],
            'email' => mb_strtolower(trim($a['email'])),
            'password' => $a['password'],
            'peran' => $peran,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param list<string> $nilai
     * @return array<string,int>
     */
    private function petaId(string $tabel, string $kolom, string $kunci, array $nilai): array
    {
        $peta = [];
        foreach (array_chunk($nilai, 1000) as $c) {
            foreach (DB::table($tabel)->whereIn($kolom, $c)->get([$kolom, $kunci]) as $r) {
                $peta[$r->{$kolom}] = (int) $r->{$kunci};
            }
        }
        if (count($peta) !== count($nilai)) {
            throw new RuntimeException('Pemetaan id pengguna tidak lengkap.');
        }

        return $peta;
    }
}
