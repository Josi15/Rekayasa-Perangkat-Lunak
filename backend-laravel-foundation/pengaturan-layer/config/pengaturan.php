<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Nama sekolah bawaan
    |--------------------------------------------------------------------------
    | Dipakai GET /pengaturan selama admin belum pernah menyimpan pengaturan.
    | Tidak menggantikan nilai yang sudah disimpan di database.
    */
    'nama_sekolah_awal' => env('SCHOOL_NAME', 'SMA Simba'),

];
