<?php

return [
    // Alamat API storage yang dipakai backend untuk upload, unduh, dan hapus berkas
    'url' => rtrim(env('STORAGE_API_URL', 'https://storage.sikarski.cloud'), '/'),

    // Alamat storage yang dibuka browser atau HP. Harus bisa diakses dari luar jaringan RS
    'public_url' => rtrim(env('STORAGE_PUBLIC_URL', env('URL_STORAGE', 'https://192.168.0.20/RskiSistem24/file-storage/public')), '/'),

    'username' => env('USERNAME_STORAGE'),
    'password' => env('PASSWORD_STORAGE'),
];
