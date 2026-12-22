<?php

namespace App\Services\News;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Mengenali sumber berita dari satu URL yang diketik admin:
 * RSS/Atom bila ada, atau pola link berita di halaman HTML.
 * Aturan yang dihasilkan selalu dibuat sistem (regex di-escape, terkunci ke domain).
 */
class SourceDetector
{
    private const COMMON_FEEDS = ['/feed', '/rss', '/feed/', '/rss.xml', '/atom.xml', '/index.xml'];

    public function __construct(
        private SafeFetcher $fetcher,
        private NewsSources $sources,
        private HtmlExtractor $extractor,
    ) {
    }

    /**
     * @return array{name:string, list:array{type:string, url:string}, link:string, items:array, sample:array}
     */
    public function detect(string $url): array
    {
        $url = trim($url);
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }
        $this->fetcher->check($url);

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $this->assertRobotsAllow($url);

        $response = $this->fetch($url);
        $body = $response->body();

        $detected = $this->sources->parseFeed($body)
            ? ['type' => 'rss', 'url' => $url]
            : ($this->feedFromPage($body, $url) ?? $this->commonFeed($url) ?? $this->htmlPattern($body, $url));

        if (! $detected) {
            throw new RuntimeException('Tidak menemukan RSS maupun daftar link berita di halaman itu. Coba masukkan alamat halaman daftar berita (misal .../berita), bukan beranda.');
        }

        $definition = [
            'key' => 'deteksi',
            'name' => $this->siteName($body, $host),
            'mode' => 'rewrite',
            'list' => ['type' => $detected['type'], 'url' => $detected['url']],
            'link' => $detected['link'] ?? $this->hostPattern($host),
        ];

        $items = $this->sources->latest($definition, true);
        if (count($items) < 3) {
            throw new RuntimeException('Hanya menemukan '.count($items).' berita. Masukkan alamat halaman daftar berita yang memuat banyak berita.');
        }

        $sampleItem = collect($items)->first(fn ($item) => ! $this->sources->labels($item, $definition)['opinion']) ?? $items[0];
        $article = $this->sources->article($definition, $sampleItem);
        if (mb_strlen($article['text']) < 300) {
            throw new RuntimeException('Daftar berita terbaca, tetapi isi beritanya tidak (mungkin dimuat dengan JavaScript). Situs ini belum bisa dipakai.');
        }

        return $definition + [
            'items' => array_slice($items, 0, 8),
            'sample' => [
                'title' => $article['title'] ?: $sampleItem['title'],
                'url' => $sampleItem['url'],
                'text' => Str::limit($article['text'], 600),
                'length' => mb_strlen($article['text']),
                'image' => $article['image'],
            ],
        ];
    }

    private function fetch(string $url)
    {
        try {
            $response = $this->fetcher->get($url);
        } catch (RuntimeException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new RuntimeException('Situs tidak bisa dihubungi.');
        }

        if (in_array($response->status(), [401, 403, 429], true)) {
            throw new RuntimeException("Situs menolak akses otomatis (HTTP {$response->status()}). Situs ini tidak bisa dipakai.");
        }
        if (! $response->successful()) {
            throw new RuntimeException("Halaman tidak bisa dibuka (HTTP {$response->status()}).");
        }

        return $response;
    }

    /**
     * Menghormati robots.txt: tolak bila halaman itu dilarang untuk semua bot.
     */
    private function assertRobotsAllow(string $url): void
    {
        $parts = parse_url($url);
        $path = ($parts['path'] ?? '/') ?: '/';

        try {
            $response = $this->fetcher->get($parts['scheme'].'://'.$parts['host'].'/robots.txt', 10);
        } catch (\Throwable) {
            return;
        }
        if (! $response->successful()) {
            return;
        }

        $applies = false;
        foreach (preg_split('/\r?\n/', $response->body()) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (preg_match('/^user-agent:\s*(.+)$/i', $line, $m)) {
                $applies = trim($m[1]) === '*';
            } elseif ($applies && preg_match('/^disallow:\s*(\S+)/i', $line, $m) && str_starts_with($path, $m[1])) {
                throw new RuntimeException('robots.txt situs itu melarang halaman ini dibaca program. Situs ini tidak bisa dipakai.');
            }
        }
    }

    private function feedFromPage(string $body, string $url): ?array
    {
        $xpath = new DOMXPath($this->dom($body));
        foreach ($xpath->query('//link[@rel="alternate"][@href]') as $link) {
            $type = strtolower($link->getAttribute('type'));
            $title = strtolower($link->getAttribute('title'));
            if (! str_contains($type, 'rss') && ! str_contains($type, 'atom')) {
                continue;
            }
            if (str_contains($title, 'comment') || str_contains($title, 'komentar')) {
                continue;
            }
            $feedUrl = $this->extractor->absoluteUrl($link->getAttribute('href'), $url);
            if ($feedUrl && $this->isFeed($feedUrl, $url)) {
                return ['type' => 'rss', 'url' => $feedUrl];
            }
        }

        return null;
    }

    private function commonFeed(string $url): ?array
    {
        $parts = parse_url($url);
        $base = $parts['scheme'].'://'.$parts['host'];
        foreach (self::COMMON_FEEDS as $path) {
            if ($this->isFeed($base.$path, $url)) {
                return ['type' => 'rss', 'url' => $base.$path];
            }
        }

        return null;
    }

    /**
     * Feed dianggap cocok bila berisi minimal 3 berita dari domain yang sama.
     */
    private function isFeed(string $feedUrl, string $pageUrl): bool
    {
        if (! $this->sameSite($feedUrl, $pageUrl)) {
            return false;
        }

        try {
            $response = $this->fetcher->get($feedUrl, 10);
        } catch (\Throwable) {
            return false;
        }

        $xml = $response->successful() ? $this->sources->parseFeed($response->body()) : null;
        if (! $xml) {
            return false;
        }

        $sameSite = array_filter($this->sources->feedEntries($xml), fn ($entry) => $this->sameSite($entry['url'], $pageUrl));

        return count($sameSite) >= 3;
    }

    /**
     * Cari bentuk link yang paling sering berulang, misal /berita/{slug} atau /news/{id}/{slug}.
     */
    private function htmlPattern(string $body, string $url): ?array
    {
        $xpath = new DOMXPath($this->dom($body));
        $groups = [];

        foreach ($xpath->query('//a[@href]') as $a) {
            $link = $this->extractor->absoluteUrl($a->getAttribute('href'), $url);
            if (! $link || ! $this->sameSite($link, $url)) {
                continue;
            }

            $path = trim((string) parse_url($link, PHP_URL_PATH), '/');
            $segments = $path === '' ? [] : explode('/', $path);
            if (! $segments || count($segments) > 5) {
                continue;
            }

            $shape = array_map(fn ($segment) => $this->segmentShape($segment), $segments);
            if (! in_array('{slug}', $shape, true)) {
                continue; // halaman berita hampir selalu punya slug judul
            }

            $key = implode('/', $shape);
            $groups[$key][strtok($link, '?#')] = true;
        }

        if (! $groups) {
            return null;
        }

        uasort($groups, fn ($a, $b) => count($b) <=> count($a));
        $shape = array_key_first($groups);
        if (count($groups[$shape]) < 4) {
            return null;
        }

        $parts = array_map(fn ($segment) => match ($segment) {
            '{slug}' => '[^/?#\s]+',
            '{id}' => '\d+',
            default => preg_quote(rawurldecode($segment), '~'),
        }, explode('/', $shape));

        return [
            'type' => 'html',
            'url' => $url,
            'link' => $this->hostPrefix($url).'/'.implode('/', $parts).'/?$~i',
        ];
    }

    private function segmentShape(string $segment): string
    {
        $segment = rawurldecode($segment);
        if (ctype_digit($segment)) {
            return '{id}';
        }
        // Slug judul: beberapa kata dipisah tanda hubung.
        if (substr_count($segment, '-') >= 2 && mb_strlen($segment) >= 15) {
            return '{slug}';
        }

        return $segment;
    }

    private function sameSite(string $a, string $b): bool
    {
        $host = fn ($url) => preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));

        return $host($a) !== '' && $host($a) === $host($b);
    }

    private function hostPrefix(string $url): string
    {
        $host = preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));

        return '~^https?://(www\.)?'.preg_quote($host, '~');
    }

    private function hostPattern(string $host): string
    {
        return $this->hostPrefix('https://'.$host).'/.+$~i';
    }

    private function siteName(string $body, string $host): string
    {
        $xpath = new DOMXPath($this->dom($body));
        $name = trim((string) $xpath->evaluate('string(//meta[@property="og:site_name"]/@content)'));
        if ($name === '') {
            $title = trim(preg_replace('/\s+/', ' ', (string) $xpath->evaluate('string(//title)')));
            $name = trim((string) last(preg_split('/\s+[-|–—]\s+/u', $title))) ?: $host;
        }

        return Str::limit(html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 80, '');
    }

    private function dom(string $html): DOMDocument
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }
}
