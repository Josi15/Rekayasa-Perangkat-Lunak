<?php

namespace App\Models;

use App\Enums\Semester;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan sekolah (identitas + tahun ajaran aktif). Singleton: hanya baris dengan id_pengaturan = 1.
 * Baca/ubah lewat PengaturanSekolahService, bukan query langsung.
 */
class PengaturanSekolah extends Model
{
    public const ID = 1;

    protected $table = 'pengaturan_sekolah';

    protected $primaryKey = 'id_pengaturan';

    public $incrementing = false;

    protected $fillable = ['nama_sekolah', 'tahun_ajaran', 'semester'];

    protected function casts(): array
    {
        return ['semester' => Semester::class];
    }
}
