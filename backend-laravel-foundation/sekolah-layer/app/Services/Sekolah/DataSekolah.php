<?php

namespace App\Services\Sekolah;

use InvalidArgumentException;

/**
 * Memuat & memeriksa berkas data sekolah (database/data/sekolah.json).
 * Murni PHP (tanpa database) supaya bisa dipakai `simba:isi-data-sekolah --cek` dan tes ringan.
 */
class DataSekolah
{
    /** @param array<string,mixed> $data */
    public function __construct(public readonly array $data)
    {
    }

    public static function dariBerkas(string $path): self
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("Berkas data tidak ditemukan: {$path}");
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            throw new InvalidArgumentException('Berkas data bukan JSON yang valid.');
        }

        return new self($data);
    }

    /** @return list<string> daftar masalah; kosong = valid */
    public function periksa(): array
    {
        $e = [];
        $d = $this->data;

        foreach (['semester', 'libur', 'pekan_kosong', 'admin', 'guru', 'kelas', 'siswa', 'pola_jadwal'] as $k) {
            if (! isset($d[$k]) || ! is_array($d[$k])) {
                $e[] = "Kunci '{$k}' tidak ada atau bukan array.";
            }
        }
        if ($e !== []) {
            return $e;
        }

        $username = $email = $nisn = $nip = [];
        $akun = function (array $a, string $jenis, int $i) use (&$e, &$username, &$email) {
            $u = (string) ($a['username'] ?? '');
            if (! preg_match('/^[A-Za-z][A-Za-z0-9._-]{2,49}$/', $u)) {
                $e[] = "{$jenis}[{$i}]: username tidak valid '{$u}'.";
            }
            $lu = mb_strtolower($u);
            if (isset($username[$lu])) {
                $e[] = "Username ganda: {$u}.";
            }
            $username[$lu] = true;

            $em = mb_strtolower((string) ($a['email'] ?? ''));
            if (! filter_var($em, FILTER_VALIDATE_EMAIL)) {
                $e[] = "{$jenis}[{$i}]: email tidak valid '{$em}'.";
            }
            if (isset($email[$em])) {
                $e[] = "Email ganda: {$em}.";
            }
            $email[$em] = true;

            $pw = (string) ($a['password'] ?? '');
            if (strlen($pw) !== 60 || ! str_starts_with($pw, '$2y$')) {
                $e[] = "{$jenis}[{$i}]: password bukan hash bcrypt \$2y\$ (60 karakter).";
            }
        };

        foreach ($d['admin'] as $i => $a) {
            $akun($a, 'admin', $i);
        }

        $mapelGuru = [];
        foreach ($d['guru'] as $i => $a) {
            $akun($a, 'guru', $i);
            $n = (string) ($a['nip'] ?? '');
            if (! preg_match('/^\d{18}$/', $n)) {
                $e[] = "guru[{$i}]: NIP harus 18 digit.";
            }
            if (isset($nip[$n])) {
                $e[] = "NIP ganda: {$n}.";
            }
            $nip[$n] = true;
            if (trim((string) ($a['mapel'] ?? '')) === '') {
                $e[] = "guru[{$i}]: mapel kosong.";
            }
            $mapelGuru[$a['username'] ?? ''] = true;
        }

        $kelas = [];
        foreach ($d['kelas'] as $i => $k) {
            $nm = (string) ($k['nama'] ?? '');
            if ($nm === '' || isset($kelas[$nm])) {
                $e[] = "kelas[{$i}]: nama kosong/ganda '{$nm}'.";
            }
            $kelas[$nm] = true;
            if (! isset($mapelGuru[$k['wali'] ?? ''])) {
                $e[] = "kelas {$nm}: wali '".($k['wali'] ?? '')."' bukan guru dalam data.";
            }
        }

        foreach ($d['siswa'] as $i => $a) {
            $akun($a, 'siswa', $i);
            $n = (string) ($a['nisn'] ?? '');
            if (! preg_match('/^\d{10}$/', $n)) {
                $e[] = "siswa[{$i}]: NISN harus 10 digit.";
            }
            if (isset($nisn[$n])) {
                $e[] = "NISN ganda: {$n}.";
            }
            $nisn[$n] = true;
            if (! isset($kelas[$a['kelas'] ?? ''])) {
                $e[] = "siswa[{$i}]: kelas '".($a['kelas'] ?? '')."' tidak ada.";
            }
        }

        // Pola mingguan: tidak boleh ada kelas/guru yang bentrok.
        $sibuk = ['kelas' => [], 'guru' => []];
        foreach ($d['pola_jadwal'] as $i => $p) {
            $hari = (int) ($p['hari'] ?? 0);
            $m = $this->menit((string) ($p['mulai'] ?? ''));
            $s = $this->menit((string) ($p['selesai'] ?? ''));
            if ($hari < 1 || $hari > 5 || $m === null || $s === null || $s <= $m) {
                $e[] = "pola_jadwal[{$i}]: hari/jam tidak valid.";
                continue;
            }
            if (! isset($kelas[$p['kelas'] ?? ''])) {
                $e[] = "pola_jadwal[{$i}]: kelas '".($p['kelas'] ?? '')."' tidak ada.";
            }
            if (! isset($mapelGuru[$p['guru'] ?? ''])) {
                $e[] = "pola_jadwal[{$i}]: guru '".($p['guru'] ?? '')."' tidak ada.";
            }
            foreach (['kelas', 'guru'] as $kunci) {
                $id = (string) ($p[$kunci] ?? '');
                foreach ($sibuk[$kunci][$id][$hari] ?? [] as [$m2, $s2]) {
                    if ($m < $s2 && $m2 < $s) {
                        $e[] = "pola_jadwal[{$i}]: bentrok {$kunci} {$id} hari {$hari} {$p['mulai']}.";
                    }
                }
                $sibuk[$kunci][$id][$hari][] = [$m, $s];
            }
        }

        // Semester: tanggal sah, urut, tidak saling tumpang.
        $akhir = null;
        foreach ($d['semester'] as $i => $sm) {
            $a = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($sm['mulai'] ?? ''));
            $b = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($sm['selesai'] ?? ''));
            if (! $a || ! $b || $b < $a || ($akhir && $a <= $akhir)) {
                $e[] = "semester[{$i}]: tanggal tidak valid/tumpang tindih.";
            } else {
                $akhir = $b;
            }
        }

        return $e;
    }

    private function menit(string $hhmm): ?int
    {
        return preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m) ? ((int) $m[1]) * 60 + (int) $m[2] : null;
    }

    /** @return array<string,int> ringkasan jumlah untuk ditampilkan */
    public function ringkasan(): array
    {
        $d = $this->data;

        return [
            'admin' => count($d['admin']),
            'guru' => count($d['guru']),
            'kelas' => count($d['kelas']),
            'siswa' => count($d['siswa']),
            'pola_jadwal_per_pekan' => count($d['pola_jadwal']),
        ];
    }
}
