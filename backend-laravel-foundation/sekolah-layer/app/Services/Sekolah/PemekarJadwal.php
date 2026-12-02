<?php

namespace App\Services\Sekolah;

use DateTimeImmutable;
use DateTimeZone;
use Generator;

/**
 * Memekarkan pola jadwal mingguan menjadi baris jadwal per tanggal untuk tiap semester.
 * Melewati Sabtu/Minggu, tanggal libur, dan pekan kosong (diberi tanggal Senin pekannya).
 * Waktu ditulis dengan offset zona sekolah (Asia/Jakarta = +07:00) sehingga kolom timestamptz tepat.
 */
class PemekarJadwal
{
    public function __construct(private readonly DataSekolah $data, private readonly string $zona = 'Asia/Jakarta')
    {
    }

    /** @return Generator<int,array{kelas:string,guru:string,mulai:string,selesai:string,semester:string}> */
    public function baris(): Generator
    {
        $d = $this->data->data;
        $tz = new DateTimeZone($this->zona);
        $libur = array_flip($d['libur']);
        $kosong = array_flip($d['pekan_kosong']);

        $perHari = [];
        foreach ($d['pola_jadwal'] as $p) {
            $perHari[(int) $p['hari']][] = $p;
        }

        foreach ($d['semester'] as $sm) {
            $tgl = new DateTimeImmutable($sm['mulai'].' 00:00:00', $tz);
            $akhir = new DateTimeImmutable($sm['selesai'].' 00:00:00', $tz);
            for (; $tgl <= $akhir; $tgl = $tgl->modify('+1 day')) {
                $hari = (int) $tgl->format('N');
                if ($hari > 5 || isset($libur[$tgl->format('Y-m-d')])) {
                    continue;
                }
                if (isset($kosong[$tgl->modify('monday this week')->format('Y-m-d')])) {
                    continue;
                }
                foreach ($perHari[$hari] ?? [] as $p) {
                    yield [
                        'kelas' => $p['kelas'],
                        'guru' => $p['guru'],
                        'mulai' => $tgl->format('Y-m-d').'T'.$p['mulai'].':00'.$tgl->format('P'),
                        'selesai' => $tgl->format('Y-m-d').'T'.$p['selesai'].':00'.$tgl->format('P'),
                        'semester' => $sm['nama'],
                    ];
                }
            }
        }
    }

    /** @return array<string,int> jumlah baris per semester */
    public function hitung(): array
    {
        $n = [];
        foreach ($this->baris() as $b) {
            $n[$b['semester']] = ($n[$b['semester']] ?? 0) + 1;
        }

        return $n;
    }
}
