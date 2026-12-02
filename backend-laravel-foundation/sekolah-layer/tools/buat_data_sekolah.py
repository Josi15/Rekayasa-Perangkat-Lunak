#!/usr/bin/env python3
"""
Generator data sekolah SIMBA (DATA FIKTIF): 3 angkatan x 10 kelas, 900 siswa, guru per mapel,
4 admin tambahan, dan pola jadwal mingguan.

Keluaran:
  1. sekolah.json  -> aman masuk repo: HANYA hash password (bcrypt). Dibaca `php artisan simba:isi-data-sekolah`.
  2. kredensial.csv -> berisi password ASLI tiap akun. JANGAN di-commit, JANGAN taruh di repo.
                       Bagikan ke pemilik akun lewat jalur terpisah, lalu simpan aman / hapus.

Pemakaian (butuh: pip install bcrypt):
  python3 tools/buat_data_sekolah.py --csv /lokasi/AMAN/di-luar-repo/kredensial.csv
Menjalankan ulang menghasilkan password BARU (nama/kelas/jadwal tetap sama untuk --seed yang sama).
"""
import argparse
import csv
import json
import os
import random
import secrets
import sys
from datetime import date, timedelta
from multiprocessing import Pool

import bcrypt

# ------------------------------------------------------------------ konfigurasi
TAHUN_AJARAN = "2026/2027"
NAMA_SEKOLAH_DOMAIN = "simba.test"  # domain reserved (.test) -> tidak pernah terkirim ke internet
ANGKATAN = (10, 11, 12)
KELAS_PER_ANGKATAN = 10
SISWA_PER_KELAS = 30
# Pemetaan nomor kelas dalam satu angkatan -> peminatan
PEMINATAN = {**{i: "IPA" for i in range(1, 6)}, **{i: "IPS" for i in range(6, 10)}, 10: "Bahasa"}

# jam pelajaran (45 menit) per minggu per kelas
JAM_UMUM = {
    "Matematika": 4, "Sejarah": 2, "Bahasa Indonesia": 4, "Bahasa Inggris": 3, "Bahasa Jawa": 2,
    "Seni Budaya": 2, "Olahraga": 3, "Agama": 2, "PPKn": 2, "Prakarya": 2, "Bimbingan Konseling": 1,
}
JAM_PEMINATAN = {
    "IPA": {"Matematika Peminatan": 3, "Kimia": 3, "Fisika": 3, "Biologi": 3},
    "IPS": {"Sosiologi": 4, "Ekonomi": 4, "Geografi": 4},
    "Bahasa": {"Bahasa Prancis": 4, "Bahasa Indonesia": 2, "Bahasa Inggris": 2},  # tambahan di atas umum
}
# jumlah guru per mapel (1 guru = 1 mapel). Agama diatur terpisah di bawah.
GURU_PER_MAPEL = {
    "Matematika": 5, "Sejarah": 3, "Bahasa Indonesia": 5, "Bahasa Inggris": 4, "Bahasa Jawa": 3,
    "Seni Budaya": 3, "Olahraga": 4, "PPKn": 3, "Prakarya": 3, "Bimbingan Konseling": 2,
    "Matematika Peminatan": 2, "Kimia": 2, "Fisika": 2, "Biologi": 2,
    "Sosiologi": 2, "Ekonomi": 2, "Geografi": 2, "Bahasa Prancis": 1,
}
# Agama: (nama mapel, jumlah guru, jumlah kelas yang diajar dari total 30)
AGAMA = [
    ("Agama Islam", 3, 18), ("Agama Kristen", 1, 4), ("Agama Katolik", 1, 3),
    ("Agama Hindu", 1, 2), ("Agama Budha", 1, 2), ("Agama Konghucu", 1, 1),
]
ADMIN_BARU = ["rudi", "sinta", "bayu", "dewi"]  # -> <nama>.admin.sekolah

# 10 jam pelajaran per hari (menit sejak 00:00). Istirahat 09:15-09:30 dan 11:45-12:15; selesai 15:15.
PERIODE = [420, 465, 510, 570, 615, 660, 735, 780, 825, 870]  # 07:00 07:45 08:30 09:30 10:15 11:00 12:15 13:00 13:45 14:30
DURASI = 45
HARI = (1, 2, 3, 4, 5)  # Senin..Jumat (ISO)
BLOK_2_MULAI = (0, 1, 3, 4, 6, 7, 8)  # blok 2 jam tidak boleh melintasi istirahat
PECAHAN = {1: [1], 2: [2], 3: [2, 1], 4: [2, 2], 5: [2, 2, 1], 6: [2, 2, 2]}

SEMESTER = [
    {"nama": "ganjil", "mulai": "2026-07-13", "selesai": "2026-12-18"},
    {"nama": "genap", "mulai": "2027-01-04", "selesai": "2027-06-25"},
]
# Tanggal tanpa KBM. HANYA libur nasional bertanggal tetap + pekan ujian (ujian di kertas, di luar sistem).
# Libur keagamaan yang tanggalnya bergeser tiap tahun (Idul Fitri, Idul Adha, Waisak, dll.) sengaja TIDAK
# diisi: tambahkan sendiri ke "libur" di sekolah.json bila perlu.
LIBUR = ["2026-08-17", "2026-12-25", "2027-01-01", "2027-05-01", "2027-06-01"]
PEKAN_KOSONG = [  # tanggal hari Senin pekan tanpa KBM
    "2026-09-21",                          # UTS ganjil
    "2026-12-07", "2026-12-14",            # UAS ganjil (+ pekan pembagian rapor)
    "2027-03-22",                          # UTS genap
    "2027-06-07", "2027-06-14",            # UAS genap (+ pekan pembagian rapor)
]

COWOK = """Ilham Reza Satria Aditya Rizky Fajar Dimas Bagas Hendra Yoga Arif Budi Eko Andi Bayu Dani Farhan Galih Haris
Irfan Joko Krisna Lukman Maulana Naufal Oka Putra Rangga Surya Taufik Umar Vino Wahyu Yusuf Zaki Agus Bintang Cahyo Deni
Edo Fikri Gilang Hafiz Ivan Jefri Kevin Luki Mikael Nanda Oscar Prasetyo Rafli Samuel Teguh Wildan Yanuar Alif Bima
Candra Daffa Evan Fauzan Gading Hasan Ikhsan Jibril Kenzo Lutfi Miftah Nico Raka Syahrul Tegar Vicky Yoel Abdul Rendi
Faisal Gunawan Hadi Imam Johan Kurnia Lintang Mario Nandito Radit Sandi Tomi Wawan Yogi""".split()
CEWEK = """Aisyah Putri Dewi Sari Ayu Nabila Salsa Citra Dian Eka Fitri Gita Hana Indah Jihan Kirana Lestari Maya Nadia
Olivia Permata Rani Siti Tiara Uswatun Vina Wulan Yuni Zahra Amelia Bunga Cantika Dinda Elsa Febi Githa Hesti Intan Julia
Karina Laras Mawar Nurul Oktaviani Prisilla Rahma Selvi Tania Vanessa Widya Yasmin Anisa Bella Clara Devi Elisabeth
Felicia Grace Hilda Irma Jessica Keisha Lia Melati Novi Rina Sekar Tasya Vira Yolanda Alya Bianca Dara Eva Farah
Gendis Haifa Imelda Jasmine Kayla Lina Mutiara Naura""".split()
NAMA_BELAKANG = """Pratama Saputra Wijaya Kusuma Santoso Hidayat Nugroho Setiawan Permana Ramadhan Maulana Firmansyah Hakim
Lubis Nasution Siregar Harahap Simanjuntak Sitompul Panjaitan Hutagalung Tambunan Siahaan Sihombing Purba Sembiring
Ginting Tarigan Hasibuan Pane Wibowo Susanto Utomo Prasetyo Hartono Kurniawan Gunawan Wahyudi Suryadi Purnomo Handoko
Wicaksono Cahyono Mulyadi Syahputra Rahman Yusuf Fauzi Hermawan Budiman Lesmana Suwandi Halim Tanuwijaya Sutanto
Darmawan Putra Sanjaya Mahendra Adnyana Wirawan Suardana Widodo Aryanto Rahardjo Kusumo Irawan Saputro Mahardika
Nurhadi Ardiansyah Pangestu Siswanto Alamsyah Baskara Effendi Munthe Rangkuti Damanik Silalahi Manurung""".split()
NAMA_BELAKANG_CEWEK = """Anggraini Lestari Puspitasari Wulandari Rahmawati Handayani Fitriani Maharani Octaviani Safitri
Permatasari Kartika Amalia Novitasari Ningrum Rahayu Sulistyowati Andriani Aprilia Kusumawati Pertiwi""".split()

SANDI_HURUF = "abcdefghjkmnpqrstuvwxyz"
SANDI_BESAR = "ABCDEFGHJKMNPQRSTUVWXYZ"
SANDI_ANGKA = "23456789"  # tanpa 0/1/O/l/I agar mudah dibaca & diketik


# ------------------------------------------------------------------ util
def buat_sandi(dipakai: set) -> str:
    while True:
        s = [secrets.choice(SANDI_HURUF), secrets.choice(SANDI_BESAR), secrets.choice(SANDI_ANGKA)]
        s += [secrets.choice(SANDI_HURUF + SANDI_BESAR + SANDI_ANGKA) for _ in range(7)]
        secrets.SystemRandom().shuffle(s)
        s = "".join(s)
        if s not in dipakai:
            dipakai.add(s)
            return s


def _hash(s: str) -> str:
    h = bcrypt.hashpw(s.encode(), bcrypt.gensalt(rounds=12)).decode()
    return "$2y$" + h[4:]  # PHP/Laravel hanya mengenali awalan $2y$ (setara $2b$)


def jam(menit: int) -> str:
    return f"{menit // 60:02d}:{menit % 60:02d}"


class PembuatNama:
    def __init__(self, rng):
        self.rng = rng
        self.username = set()

    def baru(self, gender=None):
        r = self.rng
        gender = gender or r.choice("LP")
        depan = r.choice(COWOK if gender == "L" else CEWEK)
        belakang = r.choice(NAMA_BELAKANG + (NAMA_BELAKANG_CEWEK if gender == "P" else []))
        dasar = f"{depan}.{belakang}".lower()
        u, n = dasar, 1
        while u in self.username:
            n += 1
            u = f"{dasar}{n}"
        self.username.add(u)
        return f"{depan} {belakang}", u


# ------------------------------------------------------------------ jadwal
def blok_kemungkinan(ukuran):
    mulai = range(len(PERIODE)) if ukuran == 1 else BLOK_2_MULAI
    return [(d, p) for d in HARI for p in mulai]


def coba_jadwal(rng, blok):
    """blok: list (kelas, guru, mapel, ukuran). Penempatan serakah acak; ValueError bila buntu."""
    sibuk_kelas, sibuk_guru = {}, {}
    beban_hari, mapel_hari, guru_hari = {}, {}, {}
    beban_guru = {}
    for _, g, _, u in blok:
        beban_guru[g] = beban_guru.get(g, 0) + u
    urut = sorted(blok, key=lambda b: (-beban_guru[b[1]], -b[3], rng.random()))
    hasil = []
    for kelas, guru, mapel, uk in urut:
        terbaik, skor_terbaik = None, None
        for d, p in blok_kemungkinan(uk):
            ps = range(p, p + uk)
            if any((d, x) in sibuk_kelas.setdefault(kelas, set()) or (d, x) in sibuk_guru.setdefault(guru, set()) for x in ps):
                continue
            ada = {x for (dd, x) in sibuk_kelas[kelas] if dd == d} | set(ps)
            lubang = sum(1 for x in range(max(ada) + 1) if x not in ada)
            skor = (
                lubang * 10
                + (50 if (kelas, mapel, d) in mapel_hari else 0)
                + beban_hari.get((kelas, d), 0) * 2
                + guru_hari.get((guru, d), 0)
                + rng.random() * 3
            )
            if skor_terbaik is None or skor < skor_terbaik:
                terbaik, skor_terbaik = (d, p), skor
        if terbaik is None:
            raise ValueError("buntu")
        d, p = terbaik
        for x in range(p, p + uk):
            sibuk_kelas[kelas].add((d, x))
            sibuk_guru[guru].add((d, x))
        beban_hari[(kelas, d)] = beban_hari.get((kelas, d), 0) + uk
        guru_hari[(guru, d)] = guru_hari.get((guru, d), 0) + uk
        mapel_hari[(kelas, mapel, d)] = True
        hasil.append((kelas, guru, d, p, uk))
    return hasil


# ------------------------------------------------------------------ utama
def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--json", default=os.path.join(os.path.dirname(__file__), "..", "database", "data", "sekolah.json"))
    ap.add_argument("--csv", required=True, help="lokasi kredensial.csv (DI LUAR repo)")
    ap.add_argument("--seed", type=int, default=2026)
    a = ap.parse_args()

    csv_abs, repo_abs = os.path.abspath(a.csv), os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", ".."))
    if os.path.commonpath([csv_abs, repo_abs]) == repo_abs:
        sys.exit("TOLAK: --csv berada di dalam folder proyek. Taruh kredensial.csv di luar repo.")

    rng = random.Random(a.seed)
    nama = PembuatNama(rng)
    sandi_dipakai: set = set()
    akun = []  # semua akun, urutan tetap

    # --- kelas
    kelas = [f"{ang}-{i}" for ang in ANGKATAN for i in range(1, KELAS_PER_ANGKATAN + 1)]
    peminatan = {f"{ang}-{i}": PEMINATAN[i] for ang in ANGKATAN for i in range(1, KELAS_PER_ANGKATAN + 1)}

    # --- guru
    guru = []  # dict(nama, username, mapel)
    for mapel, n in GURU_PER_MAPEL.items():
        for _ in range(n):
            nm, u = nama.baru()
            guru.append({"nama": nm, "username": u, "mapel": mapel})
    for mapel, n, _ in AGAMA:
        for _ in range(n):
            nm, u = nama.baru()
            guru.append({"nama": nm, "username": u, "mapel": mapel})
    for i, g in enumerate(guru, 1):
        g["nip"] = "9999" + f"{i:014d}"
        g["email"] = f"{g['username']}@guru.{NAMA_SEKOLAH_DOMAIN}"
    guru_mapel = {}
    for g in guru:
        guru_mapel.setdefault(g["mapel"], []).append(g["username"])

    # --- Agama: tiap kelas satu varian, guru dalam varian dibagi rata
    label_agama = [m for m, _, k in AGAMA for _ in range(k)]
    assert len(label_agama) == len(kelas)
    rng.shuffle(label_agama)
    agama_kelas = dict(zip(kelas, label_agama))

    # --- pengampu tiap (kelas, mapel): guru dengan beban paling ringan (acak bila seri)
    beban = {g["username"]: 0 for g in guru}
    kebutuhan = []  # (kelas, mapel, jam)
    for k in kelas:
        daftar = dict(JAM_UMUM)
        for m, j in JAM_PEMINATAN[peminatan[k]].items():
            daftar[m] = daftar.get(m, 0) + j
        for m, j in daftar.items():
            kebutuhan.append((k, agama_kelas[k] if m == "Agama" else m, j))
    rng.shuffle(kebutuhan)
    pengampu = {}
    for k, m, j in kebutuhan:
        calon = sorted(guru_mapel[m], key=lambda u: (beban[u], rng.random()))
        pengampu[(k, m)] = calon[0]
        beban[calon[0]] += j
    assert max(beban.values()) <= 30, f"beban guru terlalu tinggi: {max(beban.values())}"

    # --- wali kelas: acak di antara guru yang mengajar kelas itu, tiap guru maksimal 1 kelas
    wali, terpakai = {}, set()
    for k in rng.sample(kelas, len(kelas)):
        calon = sorted({pengampu[(kk, m)] for (kk, m) in pengampu if kk == k} - terpakai)
        w = rng.choice(calon)
        wali[k] = w
        terpakai.add(w)

    # --- jadwal mingguan
    blok = []
    for k, m, j in kebutuhan:
        for u in PECAHAN[j]:
            blok.append((k, pengampu[(k, m)], m, u))
    for percobaan in range(1, 301):
        try:
            pola = coba_jadwal(rng, blok)
            break
        except ValueError:
            continue
    else:
        sys.exit("Gagal menyusun jadwal tanpa bentrok setelah 300 percobaan.")
    pola.sort(key=lambda b: (int(b[0].split("-")[0]), int(b[0].split("-")[1]), b[2], b[3]))

    # --- siswa
    siswa = []
    n = 0
    for k in kelas:
        for _ in range(SISWA_PER_KELAS):
            n += 1
            nm, u = nama.baru()
            siswa.append({"nama": nm, "username": u, "nisn": "9999" + f"{n:06d}", "kelas": k,
                          "email": f"{u}@siswa.{NAMA_SEKOLAH_DOMAIN}"})

    # --- admin tambahan
    admin = []
    for depan in ADMIN_BARU:
        u = f"{depan}.admin.sekolah"
        nama.username.add(u)
        admin.append({"nama": depan.capitalize() + " (Admin)", "username": u, "email": f"{u}@admin.{NAMA_SEKOLAH_DOMAIN}"})

    # --- password unik per akun + hash paralel
    semua = admin + guru + siswa
    plain = [buat_sandi(sandi_dipakai) for _ in semua]
    with Pool() as p:
        hashes = p.map(_hash, plain, chunksize=8)
    for ak, pw, h in zip(semua, plain, hashes):
        ak["_plain"], ak["password"] = pw, h

    # --- tulis sekolah.json (hanya hash)
    data = {
        "versi": 1,
        "tahun_ajaran": TAHUN_AJARAN,
        "catatan": "DATA FIKTIF. Hanya hash password. Dibuat oleh tools/buat_data_sekolah.py.",
        "semester": SEMESTER,
        "libur": LIBUR,
        "pekan_kosong": PEKAN_KOSONG,
        "periode": [{"mulai": jam(m), "selesai": jam(m + DURASI)} for m in PERIODE],
        "admin": [{"username": x["username"], "email": x["email"], "password": x["password"]} for x in admin],
        "guru": [{"nip": x["nip"], "username": x["username"], "email": x["email"], "password": x["password"], "mapel": x["mapel"]} for x in guru],
        "kelas": [{"nama": k, "wali": wali[k], "peminatan": peminatan[k]} for k in kelas],
        "siswa": [{"nisn": x["nisn"], "username": x["username"], "email": x["email"], "password": x["password"], "kelas": x["kelas"]} for x in siswa],
        "pola_jadwal": [
            {"kelas": k, "guru": g, "hari": d, "mulai": jam(PERIODE[p]), "selesai": jam(PERIODE[p] + uk * DURASI)}
            for (k, g, d, p, uk) in pola
        ],
    }
    os.makedirs(os.path.dirname(os.path.abspath(a.json)), exist_ok=True)
    with open(a.json, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, indent=1)
        f.write("\n")

    # --- tulis kredensial.csv (password asli)
    os.makedirs(os.path.dirname(csv_abs), exist_ok=True)
    wali_dari = {v: k for k, v in wali.items()}
    with open(csv_abs, "w", encoding="utf-8-sig", newline="") as f:
        w = csv.writer(f)
        w.writerow(["peran", "nama", "username", "email", "nisn", "nip", "kelas", "mapel", "wali_kelas_dari", "password"])
        for x in admin:
            w.writerow(["admin", x["nama"], x["username"], x["email"], "", "", "", "", "", x["_plain"]])
        for x in guru:
            w.writerow(["guru", x["nama"], x["username"], x["email"], "", x["nip"], "", x["mapel"], wali_dari.get(x["username"], ""), x["_plain"]])
        for x in siswa:
            w.writerow(["siswa", x["nama"], x["username"], x["email"], x["nisn"], "", x["kelas"], "", "", x["_plain"]])
    os.chmod(csv_abs, 0o600)

    print(f"admin baru {len(admin)} | guru {len(guru)} | kelas {len(kelas)} | siswa {len(siswa)} | blok jadwal/pekan {len(pola)}")
    print(f"beban guru (jam/minggu): min {min(beban.values())}, maks {max(beban.values())}")
    print(f"JSON : {os.path.abspath(a.json)}")
    print(f"CSV  : {csv_abs}  (BERISI PASSWORD ASLI - jangan commit)")


if __name__ == "__main__":
    main()
