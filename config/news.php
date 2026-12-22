<?php

/*
|--------------------------------------------------------------------------
| Ambil Berita
|--------------------------------------------------------------------------
|
| Sumber berita untuk menu Konten -> Ambil Berita.
|
| mode "rewrite": situs pemerintah. Isi ditulis ulang AI (5W1H), diberi
|   gambar sampul buatan sistem, dan disembunyikan dari Google (noindex).
| mode "copy": lembaga milik yayasan sendiri. Foto asli diunduh, canonical ke
|   berita aslinya. Isi diparafrase ringan oleh AI (tanpa AI: disalin apa adanya).
|
| Hanya situs yang mengizinkan dibaca program. Dindik Jatim tidak dipakai
|   karena menolak akses otomatis (HTTP 403).
|
| list.type "rss": daftar dari RSS. list.type "html": daftar dari link di
|   halaman yang cocok dengan list.link (regex).
|
*/

return [

    // Daftar key sumber, dipisah koma. Kosong = bawaan di bawah.
    'enabled' => env('NEWS_SOURCES'),

    // Bawaan semua situs.
    'default' => ['kemenag', 'kemenag-jatim', 'kemendikdasmen', 'ditsmp'],

    // Situs yayasan otomatis juga memakai berita lembaganya sendiri.
    'own_hosts' => ['yasmumanyar.or.id', 'www.yasmumanyar.or.id'],
    'own_sources' => ['smk-yasmu', 'ma-yasmu'],

    'sources' => [
        'kemenag' => [
            'name' => 'Kementerian Agama RI',
            'scope' => 'Nasional · Madrasah',
            'mode' => 'rewrite',
            'list' => ['type' => 'rss', 'url' => 'https://kemenag.go.id/rss'],
            'link' => '~^https://(www\.)?kemenag\.go\.id/[a-z0-9-]+/[a-z0-9-]+$~i',
            'kemenag_api' => true,
        ],
        'kemenag-jatim' => [
            'name' => 'Kanwil Kemenag Jawa Timur',
            'scope' => 'Jawa Timur · Madrasah',
            'mode' => 'rewrite',
            'list' => ['type' => 'html', 'url' => 'https://jatim.kemenag.go.id/berita'],
            'link' => '~^https://jatim\.kemenag\.go\.id/berita/\d+/[^/?\s]+$~i',
        ],
        'kemendikdasmen' => [
            'name' => 'Kemendikdasmen',
            'scope' => 'Nasional · SMP/SMA/SMK',
            'mode' => 'rewrite',
            'list' => ['type' => 'html', 'url' => 'https://www.kemendikdasmen.go.id/'],
            'link' => '~^https://www\.kemendikdasmen\.go\.id/siaran-pers/\d+-[^/?\s]+$~i',
        ],
        'ditsmp' => [
            'name' => 'Direktorat SMP Kemendikdasmen',
            'scope' => 'Nasional · SMP',
            'mode' => 'rewrite',
            'list' => ['type' => 'rss', 'url' => 'https://ditsmp.kemendikdasmen.go.id/berita/rss'],
            'link' => '~^https://ditsmp\.kemendikdasmen\.go\.id/berita/[a-z0-9-]+$~i',
        ],
        'smk-yasmu' => [
            'name' => 'SMK YASMU Gresik',
            'scope' => 'Lembaga yayasan',
            'mode' => 'copy',
            'list' => ['type' => 'html', 'url' => 'https://smkyasmu.sch.id/berita'],
            'link' => '~^https://smkyasmu\.sch\.id/berita/[a-z0-9-]+$~i',
        ],
        'ma-yasmu' => [
            'name' => 'MA YASMU',
            'scope' => 'Lembaga yayasan',
            'mode' => 'copy',
            'list' => ['type' => 'rss', 'url' => 'https://aliyahyasmu.sch.id/feed/'],
            'link' => '~^https://aliyahyasmu\.sch\.id/[a-z0-9-]+/?$~i',
        ],
    ],

];
