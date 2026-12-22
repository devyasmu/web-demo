<?php

namespace App\Services\News;

use Closure;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/**
 * Semua permintaan ke situs luar untuk fitur berita lewat sini.
 *
 * Mencegah server dipakai membuka alamat internal (SSRF): hanya http/https di
 * port 80/443, host harus mengarah ke IP publik, IP itu dikunci saat koneksi
 * (mencegah DNS rebinding), setiap redirect diperiksa ulang, dan ukuran
 * jawaban dibatasi.
 */
class SafeFetcher
{
    public const MAX_BYTES = 6 * 1024 * 1024;

    private static ?Closure $resolver = null;

    /**
     * Untuk tes: ganti cara host diterjemahkan ke IP.
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    public function get(string $url, int $timeout = 20): Response
    {
        [$uri, $ip] = $this->check($url);

        return Http::timeout($timeout)
            ->withUserAgent('Mozilla/5.0 (compatible; '.config('app.name', 'Laravel').' news importer)')
            ->withOptions([
                'curl' => [CURLOPT_RESOLVE => [$uri->getHost().':'.$this->port($uri).':'.(str_contains($ip, ':') ? "[{$ip}]" : $ip)]],
                'allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $next) {
                        $this->check((string) $next);
                    },
                ],
                'on_headers' => function (ResponseInterface $response) {
                    if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BYTES) {
                        throw new RuntimeException('Ukuran halaman terlalu besar.');
                    }
                },
                'progress' => function ($total, $downloaded) {
                    if ($downloaded > self::MAX_BYTES) {
                        throw new RuntimeException('Ukuran halaman terlalu besar.');
                    }
                },
            ])
            ->get($url);
    }

    /**
     * Pastikan URL boleh dibuka. Mengembalikan [uri, ip publik].
     *
     * @return array{0: Uri, 1: string}
     */
    public function check(string $url): array
    {
        try {
            $uri = new Uri(trim($url));
        } catch (\Throwable) {
            throw new RuntimeException('Alamat tidak valid.');
        }

        $scheme = strtolower($uri->getScheme());
        $host = strtolower(trim($uri->getHost(), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || $uri->getUserInfo() !== '') {
            throw new RuntimeException('Alamat harus diawali http:// atau https:// tanpa nama pengguna.');
        }
        if (! in_array($this->port($uri), [80, 443], true)) {
            throw new RuntimeException('Hanya port standar (80/443) yang diizinkan.');
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new RuntimeException('Alamat internal tidak diizinkan.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);
        if (! $ips) {
            throw new RuntimeException("Domain {$host} tidak ditemukan.");
        }
        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new RuntimeException('Alamat internal tidak diizinkan.');
            }
        }

        return [$uri, $ips[0]];
    }

    public function isPublicIp(string $ip): bool
    {
        // IPv6 yang membungkus IPv4 (::ffff:127.0.0.1) diperiksa sebagai IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        // Rentang khusus yang tidak tertangkap filter bawaan PHP.
        foreach (['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '224.0.0.0/4', '240.0.0.0/4'] as $cidr) {
            if ($this->inV4Range($ip, $cidr)) {
                return false;
            }
        }
        if (str_contains($ip, ':') && preg_match('/^(fc|fd|fe8|fe9|fea|feb|ff)/i', $ip)) {
            return false;
        }

        return true;
    }

    private function inV4Range(string $ip, string $cidr): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        [$net, $bits] = explode('/', $cidr);
        $mask = -1 << (32 - (int) $bits);

        return (ip2long($ip) & $mask) === (ip2long($net) & $mask);
    }

    /**
     * @return array<int, string>
     */
    private function resolve(string $host): array
    {
        if (self::$resolver) {
            return (self::$resolver)($host);
        }

        $ips = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    private function port(UriInterface $uri): int
    {
        return $uri->getPort() ?? (strtolower($uri->getScheme()) === 'https' ? 443 : 80);
    }
}
