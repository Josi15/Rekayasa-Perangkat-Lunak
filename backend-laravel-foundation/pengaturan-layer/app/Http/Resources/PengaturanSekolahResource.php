<?php

namespace App\Http\Resources;

use App\Models\PengaturanSekolah;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * "updated_at" bernilai null selama admin belum pernah menyimpan (nilai yang tampil masih bawaan).
 *
 * @mixin PengaturanSekolah
 */
class PengaturanSekolahResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'nama_sekolah' => $this->nama_sekolah,
            'tahun_ajaran' => $this->tahun_ajaran,
            'semester' => $this->semester->value,
            'updated_at' => $this->updated_at,
        ];
    }
}
