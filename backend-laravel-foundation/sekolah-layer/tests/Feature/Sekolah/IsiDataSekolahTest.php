<?php

namespace Tests\Feature\Sekolah;

use App\Models\Pengguna;
use App\Services\Sekolah\DataSekolah;
use App\Services\Sekolah\PemekarJadwal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

class IsiDataSekolahTest extends DatabaseTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = tempnam(sys_get_temp_dir(), 'sekolah');
    }

    protected function tearDown(): void
    {
        @unlink($this->tmp);
        parent::tearDown();
    }

    /** Data mini: 1 admin, 2 guru, 1 kelas, 2 siswa, 2 pola, 1 pekan (Sen 6 Jul - Jum 10 Jul 2026 + libur Rabu). */
    private function data(array $ubah = []): array
    {
        $h = fn (string $p) => Hash::make($p);
        $d = [
            'semester' => [['nama' => 'ganjil', 'mulai' => '2026-07-06', 'selesai' => '2026-07-12']],
            'libur' => ['2026-07-08'], 'pekan_kosong' => [],
            'admin' => [['username' => 'rudi.admin.sekolah', 'email' => 'rudi.admin.sekolah@admin.simba.test', 'password' => $h('x')]],
            'guru' => [
                ['nip' => '999900000000000001', 'username' => 'budi.santoso', 'email' => 'budi.santoso@guru.simba.test', 'password' => $h('x'), 'mapel' => 'Matematika'],
                ['nip' => '999900000000000002', 'username' => 'sari.dewi', 'email' => 'sari.dewi@guru.simba.test', 'password' => $h('x'), 'mapel' => 'Kimia'],
            ],
            'kelas' => [['nama' => '10-1', 'wali' => 'budi.santoso', 'peminatan' => 'IPA']],
            'siswa' => [
                ['nisn' => '9999000001', 'username' => 'ilham.pratama', 'email' => 'ilham.pratama@siswa.simba.test', 'password' => $h('x'), 'kelas' => '10-1'],
                ['nisn' => '9999000002', 'username' => 'reza.saputra', 'email' => 'reza.saputra@siswa.simba.test', 'password' => $h('x'), 'kelas' => '10-1'],
            ],
            'pola_jadwal' => [
                ['kelas' => '10-1', 'guru' => 'budi.santoso', 'hari' => 1, 'mulai' => '07:00', 'selesai' => '08:30'],
                ['kelas' => '10-1', 'guru' => 'sari.dewi', 'hari' => 3, 'mulai' => '07:00', 'selesai' => '07:45'],
            ],
        ];

        return array_replace($d, $ubah);
    }

    private function tulis(array $d): string
    {
        file_put_contents($this->tmp, json_encode($d));

        return $this->tmp;
    }

    public function test_mengisi_semua_tabel_dan_melewati_libur(): void
    {
        $this->artisan('simba:isi-data-sekolah', ['--file' => $this->tulis($this->data())])->assertExitCode(0);

        $this->assertSame(1, Pengguna::where('peran', 'admin')->count());
        $this->assertSame(2, Pengguna::where('peran', 'guru')->count());
        $this->assertSame(2, DB::table('siswa_kelas')->count());
        $this->assertSame(2, DB::table('mata_pelajaran')->count());
        // Senin 6 Jul (1 sesi) + Rabu 8 Jul libur -> hanya 1 sesi
        $this->assertSame(1, DB::table('jadwal')->count());
        $this->assertSame('2026-07-06 07:00:00', DB::selectOne("select (waktu_mulai at time zone 'Asia/Jakarta')::text as t from jadwal")->t);
        $this->assertSame(Pengguna::where('username', 'budi.santoso')->value('id_pengguna'), (int) DB::table('kelas')->value('id_wali'));
    }

    public function test_password_hash_dipakai_apa_adanya_dan_bisa_login_cek(): void
    {
        $d = $this->data();
        $d['siswa'][0]['password'] = Hash::make('SandiRahasia9');
        $this->artisan('simba:isi-data-sekolah', ['--file' => $this->tulis($d)])->assertExitCode(0);

        $this->assertTrue(Hash::check('SandiRahasia9', Pengguna::where('username', 'ilham.pratama')->value('password')));
    }

    public function test_menolak_bila_sudah_ada_data_sekolah(): void
    {
        Pengguna::factory()->guru()->create();
        $this->artisan('simba:isi-data-sekolah', ['--file' => $this->tulis($this->data())])->assertExitCode(1);
        $this->assertSame(0, DB::table('kelas')->count());
    }

    public function test_admin_yang_sudah_ada_tidak_menghalangi_tapi_username_bentrok_menolak(): void
    {
        Pengguna::factory()->admin()->create(['username' => 'admin.sekolah']);
        $this->artisan('simba:isi-data-sekolah', ['--file' => $this->tulis($this->data())])->assertExitCode(0);

        $this->assertSame(6, Pengguna::count()); // admin lama + 1 admin baru + 2 guru + 2 siswa
    }

    public function test_username_bentrok_ditolak_tanpa_perubahan(): void
    {
        Pengguna::factory()->admin()->create(['username' => 'Rudi.Admin.Sekolah']);
        $this->artisan('simba:isi-data-sekolah', ['--file' => $this->tulis($this->data())])->assertExitCode(1);
        $this->assertSame(0, Pengguna::where('peran', 'guru')->count());
    }

    public function test_cek_tidak_menyentuh_database(): void
    {
        $this->artisan('simba:isi-data-sekolah', ['--cek' => true, '--file' => $this->tulis($this->data())])->assertExitCode(0);
        $this->assertSame(0, Pengguna::count());
    }

    public function test_berkas_dengan_jadwal_bentrok_ditolak(): void
    {
        $d = $this->data();
        $d['pola_jadwal'][] = ['kelas' => '10-1', 'guru' => 'sari.dewi', 'hari' => 1, 'mulai' => '07:45', 'selesai' => '08:30'];
        $this->artisan('simba:isi-data-sekolah', ['--file' => $this->tulis($d)])->assertExitCode(1);
        $this->assertSame(0, Pengguna::count());
    }

    public function test_berkas_asli_valid_tanpa_bentrok(): void
    {
        $data = DataSekolah::dariBerkas(database_path('data/sekolah.json'));
        $this->assertSame([], $data->periksa());
        $this->assertSame(['admin' => 4, 'guru' => 58, 'kelas' => 30, 'siswa' => 900], array_intersect_key($data->ringkasan(), array_flip(['admin', 'guru', 'kelas', 'siswa'])));
        $this->assertGreaterThan(20000, array_sum((new PemekarJadwal($data))->hitung()));
    }
}
