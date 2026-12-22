<?php

namespace App\Services\News;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Menulis ulang berita dengan pola 5W1H lewat Sumopod (API format OpenAI).
 * Satu permintaan per berita: judul, isi, ringkasan, dan meta dibuat sekaligus.
 */
class SumopodWriter
{
    /** Batas teks sumber yang dikirim ke AI, agar token tidak boros. */
    public const MAX_SOURCE_CHARS = 6000;

    public function enabled(): bool
    {
        return filled(config('services.sumopod.key'));
    }

    public function model(): string
    {
        return (string) config('services.sumopod.model');
    }

    /**
     * @return array{title:string, excerpt:string, meta_title:string, meta_description:string, content:string}
     */
    /**
     * @param  string  $style  "5w1h" (berita pemerintah) atau "lembaga" (parafrase ringan berita lembaga sendiri)
     */
    public function rewrite(string $title, string $text, string $sourceName, string $style = '5w1h'): array
    {
        $source = Str::limit($text, self::MAX_SOURCE_CHARS, '');

        try {
            $response = Http::timeout(90)
                ->withToken((string) config('services.sumopod.key'))
                ->acceptJson()
                ->post(rtrim((string) config('services.sumopod.base_url'), '/').'/chat/completions', array_filter([
                    'reasoning_effort' => config('services.sumopod.reasoning_effort') ?: null,
                    'model' => $this->model(),
                    'temperature' => 0.5,
                    'max_tokens' => (int) config('services.sumopod.max_tokens', 2500),
                    'messages' => [
                        ['role' => 'system', 'content' => $this->instructions($style)],
                        ['role' => 'user', 'content' => "Sumber: {$sourceName}\nJudul asli: {$title}\n\nIsi berita:\n{$source}"],
                    ],
                ], fn ($value) => $value !== null));
        } catch (\Throwable $e) {
            throw new RuntimeException('AI tidak bisa dihubungi: '.$e->getMessage());
        }

        if (! $response->successful()) {
            $message = $response->json('error.message') ?: 'HTTP '.$response->status();
            throw new RuntimeException('AI menolak permintaan: '.Str::limit((string) $message, 200));
        }

        if ($response->json('choices.0.finish_reason') === 'length') {
            throw new RuntimeException('Jawaban AI terpotong. Naikkan SUMOPOD_MAX_TOKENS di .env.');
        }

        return $this->parse((string) $response->json('choices.0.message.content'));
    }

    private function instructions(string $style): string
    {
        $task = $style === 'lembaga'
            ? <<<'TXT'
Anda humas yayasan pendidikan. Berita berikut berasal dari sekolah milik yayasan sendiri. Tulis ulang supaya tidak sama persis dengan aslinya:
- Ubah judul sedikit dengan kata-kata lain; maksudnya tetap sama dan tetap menyebut nama sekolah.
- Susun ulang kalimat dan urutan paragraf dengan gaya berita sekolah yang hangat dan lugas.
- Pertahankan semua nama orang, nama sekolah, jabatan, tanggal, tempat, angka, dan kutipan langsung apa adanya.
- Panjang kurang lebih sama dengan aslinya, paling banyak 400 kata.
TXT
            : <<<'TXT'
Anda wartawan situs web sekolah/madrasah. Tulis ulang berita yang diberikan menjadi artikel baru dengan kata-kata sendiri, memakai pola 5W1H (apa, siapa, kapan, di mana, mengapa, bagaimana):
- Paragraf pertama menjawab apa, siapa, kapan, dan di mana.
- Unsur 5W1H yang tidak ada di sumber dilewati, jangan dikarang.
- Jangan menyalin kalimat sumber; susun ulang kalimat dan urutan penyampaian. Kutipan langsung paling banyak satu, pendek, dengan nama pembicaranya.
- Panjang 250-350 kata; jika sumbernya pendek, tulis lebih pendek daripada mengarang.
TXT;

        return $task.<<<'TXT'


Aturan isi:
- Hanya pakai fakta dari sumber. Jangan menambah nama, angka, tanggal, kutipan, imbauan, atau latar belakang umum yang tidak ada di sumber.

Gaya bahasa (harus terasa ditulis manusia, bukan AI):
- Bahasa Indonesia baku yang luwes, seperti berita di koran daerah. Panjang kalimat bervariasi, ada yang pendek.
- Jangan memakai frasa klise seperti "Dalam era", "Di era digital", "Tidak hanya itu", "Selain itu" di awal banyak paragraf, "Hal ini menunjukkan", "menjadi bukti nyata", "Secara keseluruhan", "Dengan demikian", "Pada akhirnya", "momen berharga", "langkah strategis", "sinergi", "komitmen nyata".
- Jangan menutup dengan paragraf kesimpulan, harapan, atau ajakan moral yang tidak ada di sumber.
- Jangan memakai tanda pisah panjang (—), poin-poin, atau emoji.
- Subjudul hanya untuk isi di atas 300 kata, paling banyak 3. Berita pendek tanpa subjudul (isi "subjudul" dengan "").

Balas HANYA dengan JSON valid tanpa teks lain, dengan bentuk:
{"judul":"judul baru, maks 90 karakter","ringkasan":"1-2 kalimat","meta_judul":"maks 60 karakter","meta_deskripsi":"maks 155 karakter","bagian":[{"subjudul":"","paragraf":["...","..."]}]}
TXT;
    }

    /**
     * @return array{title:string, excerpt:string, meta_title:string, meta_description:string, content:string}
     */
    private function parse(string $reply): array
    {
        $json = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($reply)));
        $start = strpos($json, '{');
        $end = strrpos($json, '}');
        $data = ($start !== false && $end !== false) ? json_decode(substr($json, $start, $end - $start + 1), true) : null;

        if (! is_array($data) || blank($data['judul'] ?? null) || empty($data['bagian']) || ! is_array($data['bagian'])) {
            throw new RuntimeException('Jawaban AI tidak sesuai format.');
        }

        // HTML disusun sendiri dari teks polos agar aman dari skrip sisipan.
        $html = '';
        foreach ($data['bagian'] as $section) {
            if (! is_array($section)) {
                continue;
            }
            if (filled($section['subjudul'] ?? null) && is_string($section['subjudul'])) {
                $html .= '<h2>'.e(trim($section['subjudul'])).'</h2>';
            }
            foreach ((array) ($section['paragraf'] ?? []) as $paragraph) {
                if (is_string($paragraph) && trim($paragraph) !== '') {
                    $html .= '<p>'.e(trim($paragraph)).'</p>';
                }
            }
        }

        if ($html === '') {
            throw new RuntimeException('Jawaban AI kosong.');
        }

        $title = Str::limit(trim((string) $data['judul']), 250, '');

        return [
            'title' => $title,
            'excerpt' => trim((string) ($data['ringkasan'] ?? '')),
            'meta_title' => Str::limit(trim((string) ($data['meta_judul'] ?? '')) ?: $title, 60, ''),
            'meta_description' => Str::limit(trim((string) ($data['meta_deskripsi'] ?? '')), 160, ''),
            'content' => $html,
        ];
    }
}
