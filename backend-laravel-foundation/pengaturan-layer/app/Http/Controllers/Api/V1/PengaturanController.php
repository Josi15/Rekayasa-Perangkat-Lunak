<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\Pengaturan\UbahPengaturanRequest;
use App\Http\Resources\PengaturanSekolahResource;
use App\Models\PengaturanSekolah;
use App\Services\PengaturanSekolahService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Identitas sekolah dan tahun ajaran aktif (satu set untuk seluruh aplikasi; tidak ada id di URL). */
class PengaturanController extends ApiController
{
    public function __construct(private readonly PengaturanSekolahService $layanan) {}

    /** GET /pengaturan — semua peran login; nilai bawaan dari tanggal bila admin belum menyimpan. */
    public function show(): JsonResponse
    {
        Gate::authorize('view', PengaturanSekolah::class);

        return PengaturanSekolahResource::make($this->layanan->ambil())->response();
    }

    /** PATCH /pengaturan (admin) — sebagian atau seluruh field: nama_sekolah, tahun_ajaran, semester. */
    public function update(UbahPengaturanRequest $request): JsonResponse
    {
        return PengaturanSekolahResource::make($this->layanan->ubah($request->validated()))->response();
    }
}
