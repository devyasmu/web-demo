<?php

namespace App\Helpers;

use App\Models\SiteSetting;

/**
 * Teks halaman publik yang bisa diubah admin lewat menu Teks Website.
 *
 * Hanya teks yang berbeda dari bawaan yang disimpan (site_settings.texts).
 * Untuk menambah teks baru: daftarkan di GROUPS, lalu panggil get() di view.
 */
class SiteText
{
    /**
     * Grup => [kunci => [label, teks bawaan, panjang maksimal, tipe]].
     * Tipe: "line" (satu baris), "text" (paragraf), "list" (satu butir per baris).
     */
    public const GROUPS = [
        'Beranda: bagian atas' => [
            'hero_label' => ['Label kecil di atas judul', 'Selamat Datang', 60, 'line'],
            'hero_button' => ['Tombol ke Galeri', 'Lihat Kegiatan', 30, 'line'],
            'summary_label' => ['Kotak ringkasan: label kecil', 'Informasi', 30, 'line'],
            'summary_title' => ['Kotak ringkasan: judul', 'Tersedia di website', 40, 'line'],
        ],
        'Beranda: fokus pendidikan' => [
            'focus_label' => ['Label kecil', 'Fokus Pendidikan', 40, 'line'],
            'focus_title' => ['Judul besar', 'Belajar, berkarakter, dan berprestasi.', 100, 'line'],
            'focus_points' => ['Poin-poin (satu per baris)', "Pembiasaan ibadah dan karakter\nRelasi dekat dengan wali murid\nAkademik, adab, dan prestasi", 500, 'list'],
        ],
        'Beranda: judul tiap bagian' => [
            'features_label' => ['Keunggulan: label kecil', 'Keunggulan', 40, 'line'],
            'features_title' => ['Keunggulan: judul besar', 'Mengapa memilih kami.', 100, 'line'],
            'programs_label' => ['Program: label kecil', 'Program', 40, 'line'],
            'programs_title' => ['Program: judul besar', 'Program unggulan kami.', 100, 'line'],
            'news_label' => ['Berita: label kecil', 'Kabar Terbaru', 40, 'line'],
            'news_title' => ['Berita: judul besar', 'Berita dan kegiatan terkini.', 100, 'line'],
            'statistics_label' => ['Statistik: label kecil', 'Data Lembaga', 40, 'line'],
            'statistics_title' => ['Statistik: judul besar', 'Sekilas dalam angka.', 80, 'line'],
            'testimonials_label' => ['Testimoni: label kecil', 'Testimoni', 40, 'line'],
            'testimonials_title' => ['Testimoni: judul besar', 'Kesan dari mereka yang mengenal kami.', 100, 'line'],
            'footer_contact' => ['Footer: judul kontak', 'Kontak Kami', 40, 'line'],
        ],
        'Visi, misi, dan nilai' => [
            'vision' => ['Visi', 'Menjadi lembaga pendidikan Islam terdepan yang menghasilkan generasi berkarakter, berprestasi, dan berakhlak mulia.', 1000, 'text'],
            'mission' => ['Misi (satu per baris, boleh "Misi | keterangan")', "Menyelenggarakan pendidikan berkualitas | Dengan kurikulum yang terintegrasi antara ilmu pengetahuan dan nilai-nilai Islam\nMengembangkan karakter Islami | Membentuk pribadi yang berakhlak mulia dan beriman\nMembina akhlak mulia | Menanamkan nilai-nilai kebaikan dan kejujuran\nMenyiapkan generasi unggul | Yang siap menghadapi tantangan masa depan", 4000, 'list'],
            'values' => ['Nilai-nilai (satu per baris, boleh "Nilai | keterangan")', "Kasih Sayang | Mengasihi sesama dengan tulus\nKejujuran | Berbicara dan bertindak dengan benar\nKerjasama | Bekerja sama untuk kebaikan bersama\nKeunggulan | Berusaha menjadi yang terbaik", 2000, 'list'],
            'commitment' => ['Komitmen', 'Kami berkomitmen untuk memberikan pendidikan terbaik yang mengintegrasikan ilmu pengetahuan modern dengan nilai-nilai Islam yang mulia, sehingga menghasilkan generasi yang tidak hanya cerdas secara intelektual, tetapi juga memiliki karakter yang kuat dan akhlak yang mulia.', 1000, 'text'],
        ],
        'Kalimat pembuka halaman' => [
            'posts_intro' => ['Berita', 'Temukan artikel dan berita terbaru dari kami', 150, 'line'],
            'announcements_intro' => ['Pengumuman', 'Informasi dan pengumuman terbaru dari kami', 150, 'line'],
            'galleries_intro' => ['Galeri', 'Koleksi foto dan dokumentasi kegiatan kami', 150, 'line'],
            'programs_intro' => ['Program', 'Program-program terbaik yang kami tawarkan untuk kemajuan pendidikan', 150, 'line'],
            'downloads_intro' => ['Download', 'Dokumen dan file yang dapat diunduh', 150, 'line'],
            'testimonials_intro' => ['Testimoni', 'Kata-kata dari mereka yang telah merasakan manfaat program kami', 150, 'line'],
            'faqs_intro' => ['FAQ', 'Pertanyaan yang sering diajukan dan jawabannya', 150, 'line'],
            'contacts_intro' => ['Kontak', 'Kami siap membantu dan menjawab pertanyaan Anda', 150, 'line'],
        ],
    ];

    /**
     * @return array<string, array{0: string, 1: string, 2: int, 3: string}>
     */
    public static function fields(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /**
     * Teks dari admin, atau teks bawaan jika belum diubah.
     */
    public static function get(?SiteSetting $settings, string $key): string
    {
        return $settings?->texts[$key] ?? self::fields()[$key][1];
    }

    /**
     * Teks bertipe "list" sebagai butir-butir; "Judul | keterangan" dipisah.
     *
     * @return array<int, array{title: string, detail: string}>
     */
    public static function items(?SiteSetting $settings, string $key): array
    {
        $items = [];
        foreach (explode("\n", self::get($settings, $key)) as $line) {
            [$title, $detail] = array_map('trim', explode('|', $line, 2)) + [1 => ''];
            if ($title !== '') {
                $items[] = compact('title', 'detail');
            }
        }

        return $items;
    }
}
