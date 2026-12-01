<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan sekolah: tepat SATU baris (id_pengaturan = 1). Aturan bentuk data dijaga database,
 * bukan hanya validasi aplikasi, supaya jalur lain (seeder, tinker, SQL manual) tidak bisa merusaknya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan_sekolah', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id_pengaturan')->primary();
            $table->string('nama_sekolah', 150);
            $table->string('tahun_ajaran', 9); // 2026/2027
            $table->string('semester', 10);    // ganjil | genap
            $table->timestamps();
        });

        DB::statement('ALTER TABLE pengaturan_sekolah ADD CONSTRAINT pengaturan_sekolah_satu_baris_check CHECK (id_pengaturan = 1)');
        DB::statement("ALTER TABLE pengaturan_sekolah ADD CONSTRAINT pengaturan_sekolah_semester_check CHECK (semester IN ('ganjil', 'genap'))");
        DB::statement('ALTER TABLE pengaturan_sekolah ADD CONSTRAINT pengaturan_sekolah_nama_check CHECK (length(btrim(nama_sekolah)) > 0)');
        // CASE menjamin pencocokan format dievaluasi lebih dulu, sebelum substr(...)::int (yang akan error bila bukan angka).
        DB::statement("ALTER TABLE pengaturan_sekolah ADD CONSTRAINT pengaturan_sekolah_tahun_ajaran_check CHECK (
            CASE WHEN tahun_ajaran ~ '^[0-9]{4}/[0-9]{4}$'
                THEN substr(tahun_ajaran, 6, 4)::int = substr(tahun_ajaran, 1, 4)::int + 1
                ELSE false
            END)");
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan_sekolah');
    }
};
