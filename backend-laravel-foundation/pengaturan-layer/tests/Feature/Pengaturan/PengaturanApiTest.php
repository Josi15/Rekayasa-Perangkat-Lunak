<?php

namespace Tests\Feature\Pengaturan;

use App\Models\Pengguna;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MasterApi;
use Tests\Concerns\MembuatDuniaAkses;
use Tests\DatabaseTestCase;

class PengaturanApiTest extends DatabaseTestCase
{
    use MasterApi, MembuatDuniaAkses;

    private const URL = '/api/v1/pengaturan';

    private const TABEL = 'pengaturan_sekolah';

    protected function setUp(): void
    {
        parent::setUp();

        config(['pengaturan.nama_sekolah_awal' => 'SMA Contoh']);
    }

    /** @param array<string, mixed> $ganti */
    private function simpan(array $ganti = []): void
    {
        DB::table(self::TABEL)->insert($ganti + [
            'id_pengaturan' => 1, 'nama_sekolah' => 'SMA Tersimpan', 'tahun_ajaran' => '2025/2026',
            'semester' => 'genap', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------- autentikasi

    public function test_tanpa_login_401(): void
    {
        $this->json('GET', self::URL)->assertUnauthorized();
        $this->json('PATCH', self::URL, ['semester' => 'genap'])->assertUnauthorized();
    }

    public function test_akun_nonaktif_401_baik_baca_maupun_ubah(): void
    {
        $nonaktif = Pengguna::factory()->admin()->nonaktif()->create();

        $this->sebagai($nonaktif)->getJson(self::URL)->assertUnauthorized();
        $this->sebagai($nonaktif)->patchJson(self::URL, ['semester' => 'genap'])->assertUnauthorized();
        $this->assertDatabaseCount(self::TABEL, 0);
    }

    // ---------------------------------------------------------------- baca

    public function test_belum_diatur_mengembalikan_bawaan_dari_tanggal_tanpa_menulis_database(): void
    {
        $d = $this->buatDunia();

        $this->travelTo(Carbon::parse('2026-11-20 10:00:00'));
        foreach ([$d->admin, $d->guruA, $d->siswa1] as $pelaku) {
            $this->sebagai($pelaku)->getJson(self::URL)->assertOk()
                ->assertExactJson(['data' => ['nama_sekolah' => 'SMA Contoh', 'tahun_ajaran' => '2026/2027', 'semester' => 'ganjil', 'updated_at' => null]]);
        }

        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $this->sebagai($d->guruA)->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.tahun_ajaran', '2026/2027')->assertJsonPath('data.semester', 'genap');

        $this->assertDatabaseCount(self::TABEL, 0); // GET tidak menulis apa pun
    }

    public function test_semua_peran_membaca_nilai_yang_tersimpan(): void
    {
        $d = $this->buatDunia();
        $this->simpan();

        foreach ([$d->admin, $d->guruA, $d->siswa1] as $pelaku) {
            $this->sebagai($pelaku)->getJson(self::URL)->assertOk()
                ->assertJsonPath('data.nama_sekolah', 'SMA Tersimpan')
                ->assertJsonPath('data.tahun_ajaran', '2025/2026')
                ->assertJsonPath('data.semester', 'genap')
                ->assertJsonPath('data.updated_at', fn ($v) => $v !== null);
        }
    }

    // ---------------------------------------------------------------- ubah

    public function test_admin_mengubah_semua_field_dan_nilai_dibaca_peran_lain(): void
    {
        $d = $this->buatDunia();

        $this->sebagai($d->admin)->patchJson(self::URL, ['nama_sekolah' => 'SMA Negeri 1', 'tahun_ajaran' => '2027/2028', 'semester' => 'genap'])
            ->assertOk()
            ->assertJsonPath('data.nama_sekolah', 'SMA Negeri 1')
            ->assertJsonPath('data.tahun_ajaran', '2027/2028')
            ->assertJsonPath('data.semester', 'genap');

        $this->assertDatabaseCount(self::TABEL, 1);
        $this->assertDatabaseHas(self::TABEL, ['id_pengaturan' => 1, 'nama_sekolah' => 'SMA Negeri 1', 'tahun_ajaran' => '2027/2028', 'semester' => 'genap']);

        $this->sebagai($d->guruA)->getJson(self::URL)->assertOk()->assertJsonPath('data.tahun_ajaran', '2027/2028');
        $this->sebagai($d->siswa1)->getJson(self::URL)->assertOk()->assertJsonPath('data.nama_sekolah', 'SMA Negeri 1');
    }

    public function test_ubah_sebagian_mempertahankan_field_lain_dan_tidak_menggandakan_baris(): void
    {
        $d = $this->buatDunia();
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00'));

        // Belum ada baris: field yang tidak dikirim diisi bawaan.
        $this->sebagai($d->admin)->patchJson(self::URL, ['semester' => 'genap'])->assertOk()
            ->assertJsonPath('data.nama_sekolah', 'SMA Contoh')
            ->assertJsonPath('data.tahun_ajaran', '2026/2027')
            ->assertJsonPath('data.semester', 'genap');

        // Sudah ada baris: field lain tidak berubah.
        $this->sebagai($d->admin)->patchJson(self::URL, ['nama_sekolah' => 'SMA Baru'])->assertOk()
            ->assertJsonPath('data.nama_sekolah', 'SMA Baru')
            ->assertJsonPath('data.semester', 'genap');

        $this->assertDatabaseCount(self::TABEL, 1);
    }

    public function test_nama_sekolah_dipangkas_spasi(): void
    {
        $d = $this->buatDunia();

        $this->sebagai($d->admin)->patchJson(self::URL, ['nama_sekolah' => '   SMA Baru  '])->assertOk()
            ->assertJsonPath('data.nama_sekolah', 'SMA Baru');
    }

    public function test_guru_dan_siswa_tidak_boleh_mengubah(): void
    {
        $d = $this->buatDunia();
        $this->simpan();

        foreach ([$d->guruA, $d->siswa1] as $pelaku) {
            $this->sebagai($pelaku)->patchJson(self::URL, ['nama_sekolah' => 'Diretas'])->assertForbidden();
        }

        $this->assertDatabaseHas(self::TABEL, ['nama_sekolah' => 'SMA Tersimpan']);
        $this->assertDatabaseMissing(self::TABEL, ['nama_sekolah' => 'Diretas']);
    }

    public function test_field_di_luar_daftar_diabaikan_termasuk_id_pengaturan(): void
    {
        $d = $this->buatDunia();

        $this->sebagai($d->admin)->patchJson(self::URL, ['id_pengaturan' => 2, 'created_at' => '2000-01-01', 'semester' => 'ganjil'])
            ->assertOk()->assertJsonPath('data.semester', 'ganjil');

        $this->assertDatabaseCount(self::TABEL, 1);
        $this->assertDatabaseHas(self::TABEL, ['id_pengaturan' => 1]);
        $this->assertDatabaseMissing(self::TABEL, ['id_pengaturan' => 2]);
    }

    // ---------------------------------------------------------------- validasi

    public function test_input_tidak_valid_422_dan_tidak_ada_yang_tersimpan(): void
    {
        $d = $this->buatDunia();

        $salah = [
            'body kosong' => [],
            'nama spasi saja' => ['nama_sekolah' => '   '],
            'nama null' => ['nama_sekolah' => null],
            'nama terlalu panjang' => ['nama_sekolah' => str_repeat('a', 151)],
            'nama bukan string' => ['nama_sekolah' => ['x']],
            'tahun tidak berurutan' => ['tahun_ajaran' => '2026/2028'],
            'tahun mundur' => ['tahun_ajaran' => '2027/2026'],
            'tahun pakai strip' => ['tahun_ajaran' => '2026-2027'],
            'tahun dua digit' => ['tahun_ajaran' => '26/27'],
            'tahun teks' => ['tahun_ajaran' => 'abc'],
            'tahun angka' => ['tahun_ajaran' => 20262027],
            'semester huruf besar' => ['semester' => 'Ganjil'],
            'semester tidak dikenal' => ['semester' => 'tengah'],
            'semester array' => ['semester' => ['ganjil']],
            'semester null' => ['semester' => null],
            'satu salah, lain benar' => ['nama_sekolah' => 'SMA Baru', 'tahun_ajaran' => '2026/2028'],
        ];

        foreach ($salah as $label => $body) {
            $this->sebagai($d->admin)->patchJson(self::URL, $body)->assertUnprocessable($label);
        }

        $this->assertDatabaseCount(self::TABEL, 0);
    }

    public function test_pesan_kesalahan_tahun_ajaran_menyebut_formatnya(): void
    {
        $d = $this->buatDunia();

        $this->sebagai($d->admin)->patchJson(self::URL, ['tahun_ajaran' => '2026/2028'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.tahun_ajaran.0', 'Tahun ajaran harus berformat 2026/2027 (dua tahun yang berurutan).');
    }

    // ---------------------------------------------------------------- batas di database

    public function test_database_menolak_baris_kedua_dan_data_yang_melanggar_aturan(): void
    {
        $this->simpan();

        $dasar = ['nama_sekolah' => 'X', 'tahun_ajaran' => '2026/2027', 'semester' => 'ganjil', 'created_at' => now(), 'updated_at' => now()];

        foreach ([
            'baris kedua' => ['id_pengaturan' => 2],
            'semester liar' => ['id_pengaturan' => 1, 'semester' => 'tengah'],
            'tahun tidak berurutan' => ['id_pengaturan' => 1, 'tahun_ajaran' => '2026/2028'],
            'tahun bukan angka' => ['id_pengaturan' => 1, 'tahun_ajaran' => 'abcd/efgh'],
            'nama kosong' => ['id_pengaturan' => 1, 'nama_sekolah' => '   '],
        ] as $label => $ganti) {
            $this->assertDatabaseRejects(fn () => DB::table(self::TABEL)->insert($ganti + $dasar), $label);
        }

        // Pembaruan langsung juga ditolak.
        $this->assertDatabaseRejects(fn () => DB::table(self::TABEL)->where('id_pengaturan', 1)->update(['semester' => 'tengah']));
    }
}
