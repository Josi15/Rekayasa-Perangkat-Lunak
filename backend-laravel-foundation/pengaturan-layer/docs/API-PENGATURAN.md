# API Pengaturan Sekolah (Tahap 7)

Identitas sekolah dan tahun ajaran aktif. Dipakai halaman **Admin → Pengaturan Sistem** dan header halaman guru (tahun ajaran + semester).
Basis URL `/api/v1`. Sesi login + akun aktif wajib (cookie Sanctum SPA + CSRF untuk PATCH).

| Metode | Path | Siapa | Keterangan |
|---|---|---|---|
| GET | `/pengaturan` | semua peran login | Baca pengaturan. |
| PATCH | `/pengaturan` | admin saja (403 untuk guru/siswa) | Ubah sebagian atau seluruh field; minimal satu dikirim. |

## Bentuk data

```json
{ "data": { "nama_sekolah": "SMA Simba", "tahun_ajaran": "2026/2027", "semester": "ganjil", "updated_at": null } }
```

- `tahun_ajaran`: `AAAA/BBBB`, dua tahun empat digit yang berurutan (`2026/2027` valid; `2026/2028`, `2026-2027`, `26/27` ditolak).
- `semester`: huruf kecil, `ganjil` atau `genap` (frontend memetakan ke "Ganjil"/"Genap").
- `nama_sekolah`: wajib bukan kosong/spasi saja, maksimal 150 karakter, spasi di ujung dipangkas.

## Perilaku bawaan (admin belum pernah menyimpan)

`GET` TIDAK menulis ke database. Nilai dihitung saat itu juga dan `updated_at` bernilai `null`:

- `nama_sekolah` dari env `SCHOOL_NAME` (bawaan `SMA Simba`, lihat `config/pengaturan.php`).
- `tahun_ajaran` + `semester` dari tanggal: Juli–Desember = **Ganjil** (tahun ini/tahun depan), Januari–Juni = **Genap** (tahun lalu/tahun ini).
  Aturan yang sama dipakai frontend (`termOf`) sebagai cadangan bila `GET /pengaturan` gagal.

Setelah admin menyimpan sekali, nilai di database yang berlaku dan tidak berganti sendiri.

## PATCH

Contoh body (semua field opsional, tetapi minimal satu):

```json
{ "nama_sekolah": "SMA Negeri 1", "tahun_ajaran": "2027/2028", "semester": "genap" }
```

- Field yang tidak dikirim dipertahankan; bila belum ada baris, diisi nilai bawaan di atas.
- Field lain di body (mis. `id_pengaturan`, `created_at`) diabaikan.
- Dua PATCH pertama yang bersamaan aman: `insertOrIgnore` (ON CONFLICT DO NOTHING) lalu baris dikunci sebelum diubah.

| Kode | Arti |
|---|---|
| 200 | Berhasil, mengembalikan bentuk data di atas. |
| 401 | Belum login / akun nonaktif (`unauthenticated`). |
| 403 | Bukan admin (`forbidden`). |
| 422 | Validasi gagal (`validation_error`, `errors` per field), termasuk body kosong. |

## Database

Tabel `pengaturan_sekolah` (migration `2026_11_20_000001`) hanya boleh memiliki SATU baris (`id_pengaturan = 1`).
Aturan dijaga constraint PostgreSQL, bukan hanya validasi aplikasi: satu baris, `semester IN ('ganjil','genap')`,
nama tidak kosong, dan `tahun_ajaran` berformat `AAAA/BBBB` dengan tahun kedua = tahun pertama + 1.
Migration memakai sintaks khusus PostgreSQL (`btrim`, `~`, `::int`), sama seperti seluruh proyek.

## Berkas layer

`app/Models/PengaturanSekolah`, `app/Enums/Semester`, `app/Support/TahunAjaran`, `app/Rules/TahunAjaranValid`,
`app/Services/PengaturanSekolahService`, `app/Policies/PengaturanSekolahPolicy` (ditemukan otomatis Laravel),
`app/Http/Controllers/Api/V1/PengaturanController`, `app/Http/Requests/Api/Pengaturan/UbahPengaturanRequest`,
`app/Http/Resources/PengaturanSekolahResource`, `config/pengaturan.php`, migration, dan tes di `tests/Feature/Pengaturan/`.
Route didaftarkan di `overlay/routes/api.php`; layer disalin oleh `apply.sh`.
