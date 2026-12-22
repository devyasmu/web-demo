<?php

namespace App\Services\News;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * Membaca daftar link dan isi berita dari halaman HTML biasa.
 * Isi berita = elemen yang paling banyak memuat paragraf; HTML-nya disusun
 * ulang hanya dari tag yang aman.
 */
class HtmlExtractor
{
    private const KEEP = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'blockquote', 'figure', 'figcaption', 'br', 'a', 'img', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];
    private const DROP = ['script', 'style', 'noscript', 'iframe', 'form', 'button', 'input', 'select', 'textarea', 'svg', 'nav', 'header', 'footer', 'aside', 'object', 'embed'];
    private const RENAME = ['h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4'];

    /**
     * Link berita di sebuah halaman, urut sesuai tampilannya.
     *
     * @return array<int, array{url:string, title:string}>
     */
    public function links(string $html, string $baseUrl, string $pattern): array
    {
        $xpath = new DOMXPath($this->load($html));
        $found = [];

        foreach ($xpath->query('//a[@href]') as $a) {
            $url = $this->absoluteUrl(trim($a->getAttribute('href')), $baseUrl);
            if (! $url || ! preg_match($pattern, $url)) {
                continue;
            }

            $found[$url] ??= ['title' => '', 'score' => 0.0];
            $text = $this->clean($a->textContent);
            if (preg_match('/(\.\.\.|…)$/u', $text)) {
                continue; // judul terpotong
            }

            // Teks link yang paling mirip slug-nya, bukan label kategori atau tombol "Baca".
            $score = $this->slugMatch($text, $url);
            if ($score >= 0.6 && ($score > $found[$url]['score'] || ($score === $found[$url]['score'] && mb_strlen($text) > mb_strlen($found[$url]['title'])))) {
                $found[$url] = ['title' => $text, 'score' => $score];
            }
        }

        $links = [];
        foreach ($found as $url => $match) {
            $links[] = ['url' => $url, 'title' => $match['title'] !== '' ? $match['title'] : $this->titleFromUrl($url)];
        }

        return $links;
    }

    /**
     * @return array{title:?string, description:?string, image:?string, published_at:?string, html:string, text:string}
     */
    public function article(string $html, string $url): array
    {
        $dom = $this->load($html);
        $xpath = new DOMXPath($dom);
        $meta = fn (string $name) => $this->metaContent($xpath, $name);

        $body = $this->mainContainer($xpath);
        $clean = $body ? $this->sanitize($body, $url) : '';

        $title = $meta('og:title') ?: $this->clean((string) $xpath->evaluate('string(//title)'));
        $title = $title ? $this->stripSiteSuffix($title, $url) : null;

        $image = $this->absoluteUrl((string) $meta('og:image'), $url);
        if (! $image && preg_match('/<img src="([^"]+)"/', $clean, $m)) {
            $image = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return [
            'title' => $title ?: null,
            'description' => $meta('og:description') ?: $meta('description'),
            'image' => $image,
            'published_at' => $meta('article:published_time') ?: $this->jsonLdDate($xpath),
            'html' => $clean,
            'text' => $this->toText($clean),
        ];
    }

    /**
     * Membersihkan potongan HTML (misal content:encoded dari RSS WordPress).
     */
    public function sanitizeHtml(string $html, string $baseUrl): string
    {
        $dom = $this->load('<div id="__berita">'.$html.'</div>');
        $root = $dom->getElementById('__berita');

        return $root ? $this->sanitize($root, $baseUrl) : '';
    }

    public function toText(string $html): string
    {
        $html = preg_replace('#</(p|li|h[1-6]|blockquote|figcaption|tr)>|<br\s*/?>#i', "$0\n", $html);

        return $this->clean(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
    }

    private function mainContainer(DOMXPath $xpath): ?DOMElement
    {
        $scores = [];
        $nodes = [];

        foreach ($xpath->query('//body//p') as $p) {
            $length = mb_strlen($this->clean($p->textContent));
            $parent = $p->parentNode;
            if ($length < 40 || ! $parent instanceof DOMElement || $this->insideDropped($p)) {
                continue;
            }
            $key = spl_object_id($parent);
            $nodes[$key] = $parent;
            $scores[$key] = ($scores[$key] ?? 0) + $length;
        }

        if (! $scores) {
            return null;
        }

        arsort($scores);

        return $nodes[array_key_first($scores)];
    }

    private function sanitize(DOMNode $node, string $baseUrl): string
    {
        $html = '';

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $html .= e($child->textContent, false);
                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            $tag = self::RENAME[$tag] ?? $tag;

            if (in_array($tag, self::DROP, true)) {
                continue;
            }

            if ($tag === 'img') {
                $src = $this->absoluteUrl($child->getAttribute('data-src') ?: $child->getAttribute('src'), $baseUrl);
                if ($src) {
                    $html .= '<img src="'.e($src).'" alt="'.e($child->getAttribute('alt')).'" loading="lazy">';
                }
                continue;
            }

            if ($tag === 'br') {
                $html .= '<br>';
                continue;
            }

            $inner = $this->sanitize($child, $baseUrl);

            if (! in_array($tag, self::KEEP, true)) {
                $html .= $inner; // div, span, dll: buang tag, simpan isi
                continue;
            }

            if (trim(strip_tags($inner, '<img>')) === '' && ! str_contains($inner, '<img')) {
                continue;
            }

            if ($tag === 'a') {
                $href = $this->absoluteUrl($child->getAttribute('href'), $baseUrl);
                $html .= $href ? '<a href="'.e($href).'" target="_blank" rel="noopener">'.$inner.'</a>' : $inner;
                continue;
            }

            $html .= "<{$tag}>{$inner}</{$tag}>";
        }

        return $html;
    }

    /**
     * "Judul Berita - Nama Situs" -> "Judul Berita", bila akhiran memuat kata dari domainnya.
     */
    private function stripSiteSuffix(string $title, string $url): string
    {
        if (! preg_match('/^(.{20,}?)\s+[-|–—]\s+([^-|–—]{2,50})$/u', $title, $m)) {
            return $title;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (preg_split('/[^a-z0-9]+/', strtolower($m[2])) as $word) {
            if (strlen($word) >= 4 && str_contains($host, $word)) {
                return trim($m[1]);
            }
        }

        return $title;
    }

    private function insideDropped(DOMNode $node): bool
    {
        for ($n = $node->parentNode; $n instanceof DOMElement; $n = $n->parentNode) {
            if (in_array(strtolower($n->tagName), self::DROP, true)) {
                return true;
            }
        }

        return false;
    }

    private function metaContent(DOMXPath $xpath, string $name): ?string
    {
        foreach (['property', 'name'] as $attribute) {
            $value = $xpath->evaluate('string(//meta[@'.$attribute.'="'.$name.'"]/@content)');
            if (trim($value) !== '') {
                return $this->clean($value);
            }
        }

        return null;
    }

    private function jsonLdDate(DOMXPath $xpath): ?string
    {
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            if (preg_match('/"datePublished"\s*:\s*"([^"]+)"/', $script->textContent, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    public function absoluteUrl(string $url, string $baseUrl): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || str_starts_with($url, 'data:') || str_starts_with($url, '#')) {
            return null;
        }

        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        } elseif (str_starts_with($url, '/')) {
            $parts = parse_url($baseUrl);
            $url = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').$url;
        } elseif (! preg_match('#^https?://#i', $url)) {
            return null;
        }

        return preg_replace('/\s/', '%20', $url);
    }

    private function titleFromUrl(string $url): string
    {
        $slug = Str::slug(urldecode(basename((string) parse_url($url, PHP_URL_PATH))));

        return ucfirst(str_replace('-', ' ', preg_replace('/^\d{3,}-/', '', $slug)));
    }

    /**
     * @return array<int, string>
     */
    private function slugWords(string $url): array
    {
        $slug = Str::slug(urldecode(basename((string) parse_url($url, PHP_URL_PATH))));

        return array_values(array_filter(explode('-', preg_replace('/^\d+-/', '', $slug)), fn ($w) => $w !== '' && ! ctype_digit($w)));
    }

    /**
     * Seberapa banyak kata di slug URL yang muncul di teks (0-1).
     */
    private function slugMatch(string $text, string $url): float
    {
        $words = $this->slugWords($url);
        if (mb_strlen($text) < 15 || ! $words) {
            return 0.0;
        }

        $textWords = array_flip(explode('-', Str::slug($text)));
        $hits = count(array_filter($words, fn ($w) => isset($textWords[$w])));

        return $hits / count($words);
    }

    private function load(string $html): DOMDocument
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    private function clean(string $text, bool $keepLines = false): string
    {
        $text = str_replace("\u{00A0}", ' ', $text);
        if ($keepLines) {
            $text = preg_replace("/[ \t]+/", ' ', $text);

            return trim(preg_replace("/\s*\n\s*/", "\n", $text));
        }

        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
