# Data sekolah fiktif (Tahap 8)

Mengisi SIMBA dengan akun dan data **fiktif tapi realistis**: 4 admin tambahan, 58 guru, 30 kelas, 900 siswa, jadwal dua semester.

## Isi data
- **Kelas**: `10-1`..`10-10`, `11-1`..`11-10`, `12-1`..`12-10`; tiap angkatan: kelas 1-5 IPA, 6-9 IPS, 10 Bahasa. 30 siswa per kelas.
- **Siswa**: 900 (300 per angkatan). NISN fiktif `9999` + 6 digit. Username `nama.belakang` (bentrok diberi angka), email `...@siswa.simba.test`.
- **Guru**: 58, satu guru = satu mapel, NIP fiktif `9999` + 14 digit, email `...@guru.simba.test`. Agama: Islam (3 guru), Kristen, Katolik, Hindu, Budha, Konghucu (masing-masing 1); tiap kelas satu varian agama. Ada 2 guru BK (konseling = sesi di jadwal biasa).
- **Wali kelas**: dipilih acak dari guru yang mengajar di kelas itu; satu guru maksimal satu kelas.
- **Admin**: `admin.sekolah` (lama, tidak diubah) + `rudi/sinta/bayu/dewi.admin.sekolah`.
- **Jadwal**: Senin-Jumat, 10 jam pelajaran 45 menit (07:00-15:15, istirahat 09:15 dan 11:45), tidak ada kelas/guru bentrok. Dipekarkan per tanggal untuk semester ganjil (13 Jul-18 Des 2026) dan genap (4 Jan-25 Jun 2027), melewati libur dan pekan UTS/UAS. UTS/UAS dilakukan di kertas, tidak ada di sistem. Libur keagamaan yang tanggalnya bergeser (Idul Fitri dll.) belum dimasukkan; tambahkan ke `libur` di `sekolah.json`.
- **Password**: unik per akun (10 karakter acak). Di repo hanya **hash**. Password asli ada di `kredensial.csv` yang dibuat generator, di luar repo.

## Memakai
Railway (database kosong selain `admin.sekolah`): set `ISI_DATA_SEKOLAH=true`, deploy, lalu **hapus variabel** itu. Atau manual: `php artisan simba:isi-data-sekolah`.
`php artisan simba:isi-data-sekolah --cek` hanya memeriksa berkas tanpa menyentuh database.
Perintah menolak bila sudah ada guru/siswa atau isi tabel kelas/mapel/jadwal, atau bila username/email bentrok; semuanya dalam satu transaksi.

## Membuat ulang data / password baru
`pip install bcrypt` lalu `python3 tools/buat_data_sekolah.py --csv /lokasi/di-luar-repo/kredensial.csv`.
Generator menolak menulis CSV di dalam folder proyek. Jangan commit `kredensial*.csv` (sudah di `.gitignore`).
