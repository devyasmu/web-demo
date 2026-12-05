<?php

/*
|--------------------------------------------------------------------------
| Pembaruan website dari panel admin
|--------------------------------------------------------------------------
|
| Admin bisa memasang versi terbaru dari repo GitHub (harus publik) lewat menu
| Pembaruan. Sumbernya hanya bisa diatur di sini / .env, tidak dari form.
|
*/

return [

    // Bawaan: aktif kecuali APP_ENV=local, agar kode yang sedang dikerjakan
    // di komputer pengembang tidak tertimpa.
    'enabled' => (bool) env('UPDATE_ENABLED', env('APP_ENV', 'production') !== 'local'),

    'repo' => env('UPDATE_REPO', 'devyasmu/web-demo'),

    'branch' => env('UPDATE_BRANCH', 'main'),

    // Tidak pernah ditimpa atau dihapus. Akhiri dengan "/" untuk folder.
    // .htaccess sering diubah panel hosting (mis. pilihan versi PHP di cPanel).
    'protected' => [
        '.env',
        '.git/',
        '.htaccess',
        '.user.ini',
        'bootstrap/cache/',
        'node_modules/',
        'public/.htaccess',
        'public/.user.ini',
        'public/robots.txt',
        'public/storage/',
        'storage/',
        'vendor/',
    ],

];
