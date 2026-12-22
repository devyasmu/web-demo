<?php

namespace App\Services\News;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Gambar utama berita impor:
 * - foto asli dari berita sumber, diunduh dan disimpan di situs ini (bukan ditautkan),
 *   ditampilkan dengan keterangan "Foto: nama sumber";
 * - sampul buatan sistem (judul di atas warna tema) bila berita tidak punya foto yang layak.
 * Hasilnya path di disk "public", atau null bila gagal (berita tetap tersimpan).
 */
class NewsImages
{
    private const WIDTH = 1200;
    private const HEIGHT = 630;
    private const MAX_DOWNLOAD_BYTES = 5 * 1024 * 1024;

    /** Awalan nama file sampul buatan sistem, untuk membedakannya dari foto sumber. */
    public const COVER_PREFIX = 'posts/berita-sampul-';

    public function __construct(private SafeFetcher $fetcher)
    {
    }

    public function cover(string $title, string $sourceName): ?string
    {
        $font = resource_path('fonts/Poppins-Bold.ttf');
        if (! function_exists('imagettftext') || ! is_file($font)) {
            return null;
        }

        $settings = SiteSetting::current();
        [$r1, $g1, $b1] = $this->rgb($settings->primary_color, [13, 110, 253]);
        [$r2, $g2, $b2] = $this->rgb($settings->secondary_color, [7, 55, 126]);

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);

        // Gradasi diagonal dari warna utama ke warna kedua (digelapkan sedikit).
        for ($x = 0; $x < self::WIDTH; $x += 4) {
            $t = $x / self::WIDTH;
            $color = imagecolorallocate($image,
                (int) (($r1 * (1 - $t) + $r2 * $t) * 0.85),
                (int) (($g1 * (1 - $t) + $g2 * $t) * 0.85),
                (int) (($b1 * (1 - $t) + $b2 * $t) * 0.85));
            imagefilledrectangle($image, $x, 0, $x + 3, self::HEIGHT, $color);
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        $soft = imagecolorallocatealpha($image, 255, 255, 255, 50);
        $accent = imagecolorallocatealpha($image, 255, 255, 255, 100);

        imagefilledellipse($image, self::WIDTH - 60, 40, 380, 380, $accent);
        imagefilledrectangle($image, 80, 120, 200, 128, $white);

        imagettftext($image, 22, 0, 80, 95, $soft, $font, Str::upper(Str::limit((string) $settings->site_name, 45)));

        // Judul: ukuran huruf mengecil sampai muat 4 baris.
        $maxWidth = self::WIDTH - 160;
        foreach ([54, 48, 42, 36, 32] as $size) {
            $lines = $this->wrap($title, $font, $size, $maxWidth);
            if (count($lines) <= 4) {
                break;
            }
        }
        $lines = array_slice($lines, 0, 4);
        $y = 200 + $size;
        foreach ($lines as $line) {
            imagettftext($image, $size, 0, 80, (int) $y, $white, $font, $line);
            $y += $size * 1.45;
        }

        imagettftext($image, 20, 0, 80, self::HEIGHT - 60, $soft, $font, 'Diolah dari: '.Str::limit($sourceName, 60));

        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($image);

        $path = self::COVER_PREFIX.Str::random(12).'.jpg';

        return Storage::disk('public')->put($path, $jpeg) ? $path : null;
    }

    /**
     * Unduh foto dari situs lembaga sendiri.
     */
    /**
     * Unduh foto. $minWidth menolak gambar kecil (ikon, logo, thumbnail).
     */
    public function download(?string $url, int $minWidth = 0): ?string
    {
        if (! $url || ! preg_match('#^https?://#i', $url)) {
            return null;
        }
        // Logo/ikon situs sering dipakai sebagai og:image bila berita tidak punya foto.
        if ($minWidth > 0 && preg_match('~(logo|icon|favicon|avatar|placeholder|default)[^/]*$~i', (string) parse_url($url, PHP_URL_PATH))) {
            return null;
        }

        try {
            $response = $this->fetcher->get($url);
        } catch (\Throwable) {
            return null;
        }

        $bytes = $response->successful() ? $response->body() : '';
        if ($bytes === '' || strlen($bytes) > self::MAX_DOWNLOAD_BYTES) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        $ext = match ($info['mime'] ?? null) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => null,
        };
        if (! $ext || ($info[0] ?? 0) < $minWidth || ($info[1] ?? 0) < $minWidth / 3) {
            return null;
        }

        $path = 'posts/berita-'.Str::random(12).'.'.$ext;

        return Storage::disk('public')->put($path, $bytes) ? $path : null;
    }

    /**
     * @return array<int, string>
     */
    private function wrap(string $text, string $font, int $size, int $maxWidth): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $try = $line === '' ? $word : "{$line} {$word}";
            $box = imagettfbbox($size, 0, $font, $try);
            if ($line !== '' && ($box[2] - $box[0]) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        if (count($lines) > 4) {
            $lines = array_slice($lines, 0, 4);
            $lines[3] = rtrim($lines[3], ' ,.;:').'…';
        }

        return $lines;
    }

    /**
     * @return array{0:int, 1:int, 2:int}
     */
    private function rgb(?string $hex, array $default): array
    {
        if (! is_string($hex) || ! preg_match('/^#?([0-9a-f]{6})$/i', trim($hex), $m)) {
            return $default;
        }

        return array_map('hexdec', str_split($m[1], 2));
    }
}
