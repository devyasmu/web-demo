<?php

namespace App\Services\News;

use App\Models\NewsSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Daftar sumber berita (config/news.php), daftar berita terbarunya, dan isi
 * lengkap tiap berita.
 */
class NewsSources
{
    private const LIST_CACHE_SECONDS = 600;

    public function __construct(
        private HtmlExtractor $extractor,
        private SafeFetcher $fetcher,
    ) {
    }

    /**
     * Semua sumber yang tersedia untuk situs ini beserta statusnya (untuk menu Sumber Berita).
     * Sumber bawaan dari config/news.php, sumber tambahan dari tabel news_sources.
     *
     * @return array<string, array<string, mixed>>
     */
    public function catalog(?string $host = null): array
    {
        $host = strtolower((string) ($host ?? parse_url((string) config('app.url'), PHP_URL_HOST)));
        $builtinKeys = config('news.default', []);
        if (in_array($host, config('news.own_hosts', []), true)) {
            $builtinKeys = array_merge(config('news.own_sources', []), $builtinKeys);
        }

        $rows = $this->storedRows();
        $allow = array_filter(array_map('trim', explode(',', (string) config('news.enabled'))));

        $catalog = [];
        foreach ($builtinKeys as $key) {
            if ($definition = config("news.sources.{$key}")) {
                $catalog[$key] = $definition + ['key' => $key, 'builtin' => true, 'active' => $rows[$key]->is_active ?? true];
            }
        }
        foreach ($rows as $key => $row) {
            if (! $row->builtin && $row->list_url && $row->link_pattern) {
                $catalog[$key] = $row->toDefinition() + ['builtin' => false, 'active' => $row->is_active, 'id' => $row->id];
            }
        }

        // NEWS_SOURCES di .env (opsional) membatasi sumber yang boleh dipakai situs ini.
        foreach ($catalog as $key => $source) {
            $catalog[$key]['env_blocked'] = $allow && ! in_array($key, $allow, true);
        }

        return $catalog;
    }

    /**
     * Sumber yang aktif untuk situs ini, urut sesuai daftar.
     *
     * @return array<string, array<string, mixed>>
     */
    public function enabled(?string $host = null): array
    {
        return array_filter($this->catalog($host), fn ($source) => $source['active'] && ! $source['env_blocked']);
    }

    /**
     * @return array<string, NewsSource>
     */
    private function storedRows(): array
    {
        try {
            return NewsSource::all()->keyBy('key')->all();
        } catch (\Illuminate\Database\QueryException) {
            return []; // tabel belum dimigrasi
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $key, ?string $host = null): ?array
    {
        return $this->enabled($host)[$key] ?? null;
    }

    /**
     * Berita terbaru sebuah sumber (disimpan 10 menit agar situs sumber tidak dibebani).
     *
     * @return array<int, array{title:string, url:string, summary:string, published_at:?Carbon, section:string, html:?string}>
     */
    public function latest(array $source, bool $fresh = false): array
    {
        $cacheKey = 'news-list:'.$source['key'].':'.md5($source['list']['url']);
        if (! $fresh && is_array($cached = Cache::get($cacheKey))) {
            return $this->hydrate($cached);
        }

        $response = $this->get($source['list']['url']);
        if (! $response->successful()) {
            throw new RuntimeException("{$source['name']} tidak bisa diambil (HTTP {$response->status()}).");
        }

        $items = $source['list']['type'] === 'rss'
            ? $this->fromRss($response->body(), $source)
            : $this->fromHtml($response->body(), $source);

        if (! $items) {
            throw new RuntimeException("Tidak ada berita yang dikenali di {$source['name']}. Mungkin tampilan situsnya berubah.");
        }

        Cache::put($cacheKey, $items, self::LIST_CACHE_SECONDS);

        return $this->hydrate($items);
    }

    /**
     * Isi lengkap berita: teks polos (untuk AI), HTML bersih (untuk disalin), dan foto.
     *
     * @return array{text:string, html:string, image:?string, title:?string, summary:?string}
     */
    public function article(array $source, array $item): array
    {
        $result = ['text' => '', 'html' => '', 'image' => null, 'title' => null, 'summary' => null];

        // Sebagian RSS sudah memuat isi lengkap; yang pendek (cuplikan) diabaikan.
        if (filled($item['html'] ?? null)) {
            $html = $this->extractor->sanitizeHtml($item['html'], $item['url']);
            if (mb_strlen($text = $this->extractor->toText($html)) >= 500) {
                $result['html'] = $html;
                $result['text'] = $text;
            }
        }

        if (! empty($source['kemenag_api']) && $result['text'] === '') {
            $result = $this->fromKemenagApi($item['url']) + $result;
        }

        if ($result['text'] === '' || ! $result['image']) {
            try {
                $response = $this->get($item['url']);
                if ($response->successful()) {
                    $page = $this->extractor->article($response->body(), $item['url']);
                    $result['image'] ??= $page['image'];
                    $result['title'] ??= $page['title'];
                    $result['summary'] ??= $page['description'];
                    if ($result['text'] === '') {
                        $result['html'] = $page['html'];
                        $result['text'] = $page['text'];
                    }
                }
            } catch (\Throwable) {
                // Pakai ringkasan dari daftar.
            }
        }

        if (mb_strlen($result['text']) < 200) {
            $fallback = trim(($result['summary'] ?: '')."\n".($item['summary'] ?? ''));
            if (mb_strlen($fallback) > mb_strlen($result['text'])) {
                $result['text'] = $fallback;
                $result['html'] = '<p>'.e($fallback).'</p>';
            }
        }

        return $result;
    }

    /**
     * Label untuk memudahkan admin memilih: jenjang, relevan pendidikan, opini.
     *
     * @return array{education: bool, levels: array<int, string>, opinion: bool}
     */
    public function labels(array $item, array $source): array
    {
        $text = ' '.Str::lower($item['title'].' '.$item['summary']).' ';
        $has = fn (string $pattern) => (bool) preg_match($pattern, $text);

        $levels = array_keys(array_filter([
            'MI/SD' => $has('/\b(mi|min|sd|sdn|ibtidaiyah|sekolah dasar)\b/u'),
            'MTs/SMP' => $has('/\b(mts|mtsn|smp|smpn|tsanawiyah)\b/u'),
            'MA/SMA' => $has('/\b(ma|man|sma|sman|aliyah)\b/u'),
            'SMK' => $has('/\b(smk|smkn|vokasi|kejuruan)\b/u'),
            'Pesantren' => $has('/\b(pesantren|ponpes|santri|muadalah)\b/u'),
        ]));

        $education = $levels || $has('/\b(madrasah|sekolah|siswa|murid|guru|pendidik|pendidikan|pelajar|kurikulum|beasiswa|ppg|spmb|ppdb|ujian|asesmen|tka|emis|pip|kip|literasi|numerasi|pembelajaran|belajar|akreditasi|olimpiade|kompetisi|lomba)\b/u');

        return [
            'education' => $source['mode'] === 'copy' || $education,
            'levels' => $levels,
            'opinion' => in_array(Str::lower($item['section'] ?? ''), ['opini', 'feature', 'kolom pendidik'], true)
                || (bool) preg_match('~/(opini|feature|kolom)/~', $item['url']),
        ];
    }

    private function fromRss(string $body, array $source): array
    {
        $xml = $this->parseFeed($body);
        if (! $xml) {
            throw new RuntimeException("RSS {$source['name']} tidak dikenali.");
        }

        $items = [];
        foreach ($this->feedEntries($xml) as $entry) {
            if (! preg_match($source['link'], $entry['url'])) {
                continue;
            }
            $items[] = $entry + ['section' => $this->section($entry['url'], $source)];
        }

        return $items;
    }

    /**
     * RSS 2.0 atau Atom, atau null bila bukan feed.
     */
    public function parseFeed(string $body): ?\SimpleXMLElement
    {
        if (! preg_match('/<(rss|feed)[\s>]/i', substr($body, 0, 2000))) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        libxml_use_internal_errors($previous);

        return ($xml && (isset($xml->channel->item) || isset($xml->entry) || $xml->getName() === 'feed')) ? $xml : null;
    }

    /**
     * @return array<int, array{title:string, url:string, summary:string, published_at:?string, html:?string}>
     */
    public function feedEntries(\SimpleXMLElement $xml): array
    {
        $entries = [];

        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $entry) {
                $content = $entry->children('http://purl.org/rss/1.0/modules/content/');
                $entries[] = [
                    'title' => $this->plain((string) $entry->title),
                    'url' => trim((string) $entry->link),
                    'summary' => Str::limit($this->plain((string) $entry->description), 500),
                    'published_at' => $this->date((string) $entry->pubDate),
                    'html' => isset($content->encoded) ? (string) $content->encoded : null,
                ];
            }

            return $entries;
        }

        foreach ($xml->entry as $entry) {
            $url = '';
            foreach ($entry->link as $link) {
                if (in_array((string) $link['rel'], ['', 'alternate'], true)) {
                    $url = trim((string) $link['href']);
                    break;
                }
            }
            $entries[] = [
                'title' => $this->plain((string) $entry->title),
                'url' => $url,
                'summary' => Str::limit($this->plain((string) ($entry->summary ?: $entry->content)), 500),
                'published_at' => $this->date((string) ($entry->published ?: $entry->updated)),
                'html' => isset($entry->content) ? (string) $entry->content : null,
            ];
        }

        return $entries;
    }

    private function fromHtml(string $body, array $source): array
    {
        $items = [];
        foreach (array_slice($this->extractor->links($body, $source['list']['url'], $source['link']), 0, 20) as $link) {
            $items[] = $link + ['summary' => '', 'published_at' => null, 'section' => '', 'html' => null];
        }

        return $items;
    }

    private function fromKemenagApi(string $url): array
    {
        $slug = basename((string) parse_url($url, PHP_URL_PATH));
        $code = substr((string) strrchr('-'.$slug, '-'), 1);
        if (! preg_match('/^[a-z0-9]{3,12}$/i', $code)) {
            return [];
        }

        try {
            $response = $this->get('https://kemenag.go.id/api/articles/'.$code);
        } catch (\Throwable) {
            return [];
        }

        $content = $response->successful() ? $response->json('data.content') : null;
        if (! is_string($content) || trim($content) === '') {
            return [];
        }

        $html = $this->extractor->sanitizeHtml($content, $url);
        $image = $response->json('data.image.full') ?: $response->json('data.image.medium') ?: $response->json('data.image.thumbnail');

        return array_filter([
            'html' => $html,
            'text' => $this->extractor->toText($html),
            'image' => is_string($image) && preg_match('#^https?://#i', $image) ? $image : null,
        ], fn ($value) => $value !== null);
    }

    private function section(string $url, array $source): string
    {
        if (! empty($source['kemenag_api'])) {
            return ucfirst((string) (explode('/', (string) parse_url($url, PHP_URL_PATH))[1] ?? ''));
        }

        return '';
    }

    private function hydrate(array $items): array
    {
        return array_map(function ($item) {
            $item['published_at'] = $item['published_at'] ? Carbon::parse($item['published_at']) : null;

            return $item;
        }, $items);
    }

    private function get(string $url)
    {
        return $this->fetcher->get($url);
    }

    private function plain(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)));
    }

    private function date(string $date): ?string
    {
        try {
            return $date !== '' ? Carbon::parse($date)->toIso8601String() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
