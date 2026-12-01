<?php

namespace App\Http\Requests\Api\Pengaturan;

use App\Enums\Semester;
use App\Models\PengaturanSekolah;
use App\Rules\TahunAjaranValid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PATCH /pengaturan (admin) — sebagian atau seluruh field; minimal satu harus dikirim.
 * Field lain di body (mis. id_pengaturan) diabaikan karena validated() hanya memuat field di bawah.
 */
class UbahPengaturanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', PengaturanSekolah::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nama_sekolah' => ['required_without_all:tahun_ajaran,semester', 'string', 'max:150'],
            'tahun_ajaran' => ['required_without_all:nama_sekolah,semester', 'string', new TahunAjaranValid],
            'semester' => ['required_without_all:nama_sekolah,tahun_ajaran', 'string', Rule::in(Semester::values())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $minimalSatu = 'Isi minimal satu dari: nama_sekolah, tahun_ajaran, semester.';

        return [
            'nama_sekolah.required_without_all' => $minimalSatu,
            'tahun_ajaran.required_without_all' => $minimalSatu,
            'semester.required_without_all' => $minimalSatu,
            'nama_sekolah.max' => 'Nama sekolah maksimal 150 karakter.',
            'semester.in' => 'Semester harus ganjil atau genap.',
        ];
    }
}
