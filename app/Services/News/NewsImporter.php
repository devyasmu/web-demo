<?php

namespace App\Services\News;

use App\Models\Post;
use Illuminate\Support\Str;

/**
 * Menyimpan berita terpilih sebagai draf Post. Tidak pernah menerbitkan:
 * admin memeriksa lalu menerbitkan sendiri.
 */
class NewsImporter
{
    public const MAX_PER_RUN = 5;

    public function __construct(
        private NewsSources $sources,
        private SumopodWriter $writer,
        private NewsImages $images,
    ) {
    }

    /**
     * @param  array<string, mixed>  $source  sumber dari NewsSources::enabled()
     * @param  array<int, string>  $urls  link berita yang dipilih admin
     * @return array{created: array<int, Post>, skipped: int, errors: array<int, string>}
     */
    public function import(array $source, array $urls, int $categoryId, int $userId): array
    {
        $urls = array_slice(array_values(array_unique(array_filter($urls, fn ($url) => is_string($url) && preg_match($source['link'], $url)))), 0, self::MAX_PER_RUN);
        $feed = collect($this->sources->latest($source))->keyBy('url');
        $result = ['created' => [], 'skipped' => 0, 'errors' => []];

        foreach ($urls as $url) {
            $item = $feed->get($url);

            // Hanya berita yang memang ada di daftar sumber, dan belum pernah diambil (sebelum AI dipanggil).
            if (! $item || Post::where('source_url', $url)->exists()) {
                $result['skipped']++;
                continue;
            }

            // Opini/feature adalah karya pribadi penulisnya: tidak disadur.
            if ($this->sources->labels($item, $source)['opinion']) {
                $result['errors'][] = Str::limit($item['title'], 60).': opini/tulisan pribadi tidak bisa diambil.';
                continue;
            }

            try {
                $result['created'][] = $this->createDraft($source, $item, $categoryId, $userId);
            } catch (\Throwable $e) {
                $result['errors'][] = Str::limit($item['title'], 60).': '.$e->getMessage();
            }
        }

        return $result;
    }

    private function createDraft(array $source, array $item, int $categoryId, int $userId): Post
    {
        $article = $this->sources->article($source, $item);
        $text = $article['text'] ?: $item['summary'];
        $copy = $source['mode'] === 'copy';

        if ($copy) {
            // Lembaga sendiri: foto asli, Google diarahkan ke berita asli. Isi diparafrase AI bila aktif.
            $title = $article['title'] ?: $item['title'];
            $written = $this->writer->enabled()
                ? $this->writer->rewrite($title, $text, $source['name'], 'lembaga')
                : [
                    'title' => $title,
                    'excerpt' => Str::limit(str_replace("\n", ' ', $text), 250),
                    'meta_title' => Str::limit($title, 60, ''),
                    'meta_description' => Str::limit($article['summary'] ?: str_replace("\n", ' ', $text), 155, ''),
                    'content' => $article['html'] ?: '<p>'.e($text).'</p>',
                ];
            if ($this->writer->enabled()) {
                $written['content'] .= $this->photos($article['html'], $article['image']);
            }
            $image = $this->images->download($article['image']);
        } else {
            $item['title'] = $article['title'] ?: $item['title'];
            $item['summary'] = $item['summary'] ?: (string) $article['summary'];
            $written = $this->writer->enabled()
                ? $this->writer->rewrite($item['title'], $text, $source['name'])
                : $this->withoutAi($item, $text);
            // Foto asli berita (diunduh, dengan keterangan sumber); sampul buatan sistem bila tidak ada.
            $image = $this->images->download($article['image'], 400)
                ?? $this->images->cover($written['title'], $source['name']);
        }

        return Post::create($written + [
            'slug' => $this->uniqueSlug($written['title']),
            'featured_image' => $image,
            'category_id' => $categoryId,
            'user_id' => $userId,
            'is_published' => false,
            'is_featured' => false,
            'is_noindex' => ! $copy,
            'canonical_to_source' => $copy,
            'published_at' => null,
            'source_name' => $source['name'],
            'source_url' => $item['url'],
            'source_excerpt' => Str::limit($text, 3000),
        ]);
    }

    /**
     * Foto di dalam berita asli (selain foto utama) ditaruh di akhir isi hasil AI, paling banyak 3.
     */
    private function photos(string $html, ?string $featured): string
    {
        preg_match_all('/<img src="([^"]+)"[^>]*>/', $html, $matches, PREG_SET_ORDER);

        $photos = collect($matches)
            ->reject(fn ($m) => $featured && html_entity_decode($m[1]) === $featured)
            ->unique(fn ($m) => $m[1])
            ->take(3)
            ->map(fn ($m) => '<figure>'.$m[0].'</figure>')
            ->implode('');

        return $photos;
    }

    /**
     * Tanpa AI: hanya ringkasan. Admin menulis sendiri sebelum terbit.
     */
    private function withoutAi(array $item, string $text): array
    {
        $summary = $item['summary'] ?: Str::limit(str_replace("\n", ' ', $text), 400);

        return [
            'title' => $item['title'],
            'excerpt' => Str::limit($summary, 250),
            'meta_title' => Str::limit($item['title'], 60, ''),
            'meta_description' => Str::limit($summary, 155, ''),
            'content' => '<p>'.e($summary ?: $item['title']).'</p>',
        ];
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 180, '') ?: 'berita';
        $slug = $base;
        $counter = 2;

        while (Post::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
