<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use ParseError;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Memasang versi terbaru dari GitHub memakai PHP saja (tanpa git, composer,
 * atau exec), karena sebagian hosting mematikan fungsi-fungsi tersebut.
 *
 * RuntimeException dari kelas ini berisi pesan yang aman ditampilkan ke admin.
 */
class UpdateService
{
    private const CACHE_KEY = 'update.commits';

    private const BADGE_CACHE_KEY = 'update.badge';

    /** Seberapa sering GitHub dicek untuk badge (menit). */
    private const BADGE_MINUTES = 10;

    private string $basePath;

    private string $workPath;

    public function __construct(?string $basePath = null)
    {
        $this->basePath = $basePath ?? base_path();
        $this->workPath = $this->basePath . '/storage/app/updates';
    }

    /**
     * Versi (SHA commit) yang terpasang, atau null jika tidak diketahui.
     */
    public function currentVersion(): ?string
    {
        $state = $this->state();
        $gitHead = $this->gitHead();

        // Jika HEAD git berubah sejak pembaruan terakhir, berarti situs
        // diperbarui manual lewat git sesudahnya; pakai versi dari git.
        if ($state && $state['git_head'] === $gitHead) {
            return $state['sha'];
        }

        return $gitHead;
    }

    /**
     * Waktu pembaruan terakhir lewat panel admin (ISO 8601).
     */
    public function lastUpdatedAt(): ?string
    {
        return $this->state()['updated_at'] ?? null;
    }

    /**
     * Commit terbaru di GitHub (maksimal 20), urut dari yang paling baru.
     *
     * Memakai feed Atom, bukan API: API tanpa token dibatasi 60 permintaan per
     * jam per IP, cepat habis di server yang berisi banyak situs.
     *
     * @return array<int, array{sha: string, title: string, date: string}>
     */
    public function latestCommits(bool $fresh = false, int $timeout = 15): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function () use ($timeout) {
            $url = sprintf('https://github.com/%s/commits/%s.atom', config('update.repo'), config('update.branch'));

            try {
                $body = Http::timeout($timeout)->get($url)->throw()->body();
            } catch (Throwable $e) {
                Log::warning('Update check failed', ['error' => $e->getMessage()]);
                throw new RuntimeException('Tidak bisa menghubungi GitHub. Coba lagi beberapa menit lagi.');
            }

            $feed = @simplexml_load_string($body);
            $commits = [];
            foreach ($feed ? $feed->entry : [] as $entry) {
                if (preg_match('~/([0-9a-f]{40})$~', (string) $entry->id, $match)) {
                    $commits[] = [
                        'sha' => $match[1],
                        'title' => trim((string) $entry->title),
                        'date' => (string) $entry->updated,
                    ];
                }
            }

            if (! $commits) {
                throw new RuntimeException('Jawaban dari GitHub tidak dikenali. Hubungi pengelola teknis.');
            }

            Cache::put(self::BADGE_CACHE_KEY, $commits, now()->addMinutes(self::BADGE_MINUTES));

            return $commits;
        });
    }

    /**
     * Jumlah versi baru yang belum terpasang, untuk badge di sidebar admin.
     *
     * GitHub dicek paling sering sekali per 10 menit dengan batas waktu pendek,
     * dan kegagalannya ikut di-cache. Dengan $cachedOnly, GitHub tidak dihubungi
     * sama sekali (dipakai saat merender halaman agar tidak tertahan); badge
     * lalu diperbarui browser lewat route admin.update.status.
     */
    public function pendingCount(bool $cachedOnly = false): int
    {
        if (! config('update.enabled')) {
            return 0;
        }

        $commits = Cache::get(self::BADGE_CACHE_KEY);
        if ($commits === null) {
            if ($cachedOnly) {
                return 0;
            }
            try {
                $commits = $this->latestCommits(true, 3);
            } catch (RuntimeException) {
                $commits = [];
                Cache::put(self::BADGE_CACHE_KEY, $commits, now()->addMinutes(self::BADGE_MINUTES));
            }
        }

        $position = array_search($this->currentVersion(), array_column($commits, 'sha'), true);

        return $position === false ? count($commits) : $position;
    }

    /**
     * Pasang versi terbaru. Mengembalikan jumlah file yang berubah.
     */
    public function update(): int
    {
        if (! config('update.enabled')) {
            throw new RuntimeException('Pembaruan dari panel admin dinonaktifkan di situs ini.');
        }
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP "zip" belum aktif di server. Minta pengelola hosting mengaktifkannya.');
        }

        // Jangan berhenti di tengah jalan jika browser ditutup.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        if (! is_dir($this->workPath) && ! @mkdir($this->workPath, 0755, true)) {
            throw new RuntimeException('Folder storage/app tidak bisa ditulis oleh web server.');
        }

        $lock = @fopen($this->workPath . '/lock', 'c');
        if (! $lock) {
            throw new RuntimeException('Folder storage/app/updates tidak bisa ditulis oleh web server.');
        }
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new RuntimeException('Pembaruan lain sedang berjalan. Tunggu sebentar lalu muat ulang halaman.');
        }

        try {
            return $this->install($this->latestCommits(true)[0]['sha']);
        } finally {
            File::deleteDirectory($this->workPath . '/tmp');
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function install(string $sha): int
    {
        // Semua pemeriksaan dilakukan sebelum satu file pun diubah.
        $source = $this->download($sha);
        $this->ensureDependenciesUnchanged($source);

        $files = $this->releaseFiles($source);
        $changed = array_values(array_filter($files, fn ($file) => ! is_file("{$this->basePath}/$file")
            || hash_file('sha256', "$source/$file") !== hash_file('sha256', "{$this->basePath}/$file")));
        // File dari versi sebelumnya yang sudah dihapus di versi baru.
        $removed = array_values(array_filter(
            array_diff($this->state()['files'] ?? [], $files),
            fn ($file) => ! $this->isProtected($file) && is_file("{$this->basePath}/$file")
        ));

        $this->ensureValidPhp($source, $changed);
        $this->ensureWritable([...$changed, ...$removed]);

        $existing = array_values(array_filter([...$changed, ...$removed], fn ($file) => is_file("{$this->basePath}/$file")));
        $backup = $this->workPath . '/backup';
        File::deleteDirectory($backup);
        foreach ($existing as $file) {
            $this->copyFile("{$this->basePath}/$file", "$backup/$file");
        }

        try {
            foreach ($changed as $file) {
                $this->copyFile("$source/$file", "{$this->basePath}/$file");
            }
            foreach ($removed as $file) {
                if (! @unlink("{$this->basePath}/$file")) {
                    throw new RuntimeException("Gagal menghapus $file.");
                }
            }
            $this->finalize();
            $this->saveState($sha, $files);
        } catch (Throwable $e) {
            Log::error('Update failed, restoring previous files', ['sha' => $sha, 'exception' => $e]);
            $this->restore($backup, $existing, $changed);
            throw new RuntimeException('Pembaruan gagal dan file versi sebelumnya sudah dikembalikan. Detail ada di storage/logs/laravel.log.', 0, $e);
        }

        Log::info('Website updated', ['sha' => $sha, 'changed' => count($changed), 'removed' => count($removed)]);

        return count($changed) + count($removed);
    }

    /**
     * Unduh dan ekstrak kode; mengembalikan folder hasil ekstrak.
     */
    private function download(string $sha): string
    {
        $tmp = $this->workPath . '/tmp';
        File::deleteDirectory($tmp);
        File::ensureDirectoryExists($tmp);

        try {
            Http::timeout(180)->withOptions(['sink' => "$tmp/release.zip"])
                ->get(sprintf('https://codeload.github.com/%s/zip/%s', config('update.repo'), $sha))
                ->throw();
        } catch (Throwable $e) {
            Log::warning('Update download failed', ['error' => $e->getMessage()]);
            throw new RuntimeException('Gagal mengunduh pembaruan dari GitHub. Website tidak berubah, silakan coba lagi.');
        }

        $zip = new ZipArchive();
        $extracted = $zip->open("$tmp/release.zip") === true && $zip->extractTo("$tmp/release");
        $root = glob("$tmp/release/*", GLOB_ONLYDIR)[0] ?? null;

        if (! $extracted || ! $root || ! is_file("$root/artisan") || ! is_file("$root/composer.lock") || ! is_file("$root/public/index.php")) {
            throw new RuntimeException('File pembaruan rusak atau tidak lengkap. Website tidak berubah, silakan coba lagi.');
        }

        return $root;
    }

    /**
     * Folder vendor tidak ada di repo dan composer belum tentu tersedia, jadi
     * versi yang mengubah dependensi harus dipasang manual.
     */
    private function ensureDependenciesUnchanged(string $source): void
    {
        $read = function (string $root) {
            $lock = json_decode((string) @file_get_contents("$root/composer.lock"), true);
            $packages = array_column($lock['packages'] ?? [], 'version', 'name');
            ksort($packages);

            return [$packages, json_decode((string) @file_get_contents("$root/composer.json"), true)['autoload'] ?? null];
        };

        if ($read($source) !== $read($this->basePath)) {
            throw new RuntimeException('Versi ini mengubah pustaka PHP (composer), jadi harus dipasang langsung di server. Website tidak berubah. Hubungi pengelola teknis.');
        }
    }

    /**
     * Tolak versi yang tidak bisa dibaca oleh versi PHP di server ini.
     */
    private function ensureValidPhp(string $source, array $files): void
    {
        foreach ($files as $file) {
            if (! str_ends_with($file, '.php') || str_ends_with($file, '.blade.php')) {
                continue;
            }
            try {
                token_get_all(file_get_contents("$source/$file"), TOKEN_PARSE);
            } catch (ParseError $e) {
                Log::error('Update rejected: PHP syntax error', ['file' => $file, 'error' => $e->getMessage()]);
                throw new RuntimeException("Versi baru tidak cocok dengan PHP " . PHP_VERSION . " di server ini ($file). Website tidak berubah.");
            }
        }
    }

    private function ensureWritable(array $files): void
    {
        $blocked = [];
        foreach ([...$files, 'bootstrap/cache/x'] as $file) {
            $dir = dirname("{$this->basePath}/$file");
            while (! file_exists($dir)) {
                $dir = dirname($dir);
            }
            if (! is_dir($dir) || ! is_writable($dir)) {
                $blocked[substr($dir, strlen($this->basePath) + 1) ?: '(folder utama)'] = true;
            }
        }

        if ($blocked) {
            throw new RuntimeException('Web server tidak punya izin menulis ke: ' . implode(', ', array_slice(array_keys($blocked), 0, 5))
                . '. Website tidak berubah. Minta pengelola server menyesuaikan pemilik folder (chown), lihat INSTALL.md.');
        }
    }

    /**
     * @return array<int, string> path relatif, tanpa file yang dilindungi
     */
    private function releaseFiles(string $source): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            $path = str_replace('\\', '/', substr($item->getPathname(), strlen($source) + 1));
            if ($item->isFile() && ! $item->isLink() && ! $this->isProtected($path)) {
                $files[] = $path;
            }
        }
        sort($files);

        return $files;
    }

    private function isProtected(string $path): bool
    {
        foreach (config('update.protected') as $protected) {
            if ($path === $protected || (str_ends_with($protected, '/') && str_starts_with($path, $protected))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Salin lewat file sementara + rename, agar pengunjung tidak pernah
     * mendapat file yang baru tertulis sebagian.
     */
    private function copyFile(string $from, string $to): void
    {
        $mode = is_file($to) ? fileperms($to) & 0777 : 0644;
        $temp = $to . '.update-tmp';

        if ((! is_dir(dirname($to)) && ! @mkdir(dirname($to), 0755, true))
            || ! @copy($from, $temp) || filesize($temp) !== filesize($from)
            || ! @rename($temp, $to)) {
            @unlink($temp);
            throw new RuntimeException("Gagal menulis $to. Periksa izin folder dan sisa ruang disk.");
        }
        @chmod($to, $mode);
    }

    private function restore(string $backup, array $existing, array $changed): void
    {
        foreach (array_diff($changed, $existing) as $file) {
            @unlink("{$this->basePath}/$file");
        }
        foreach ($existing as $file) {
            try {
                $this->copyFile("$backup/$file", "{$this->basePath}/$file");
            } catch (Throwable $e) {
                Log::critical('Update restore failed', ['file' => $file, 'error' => $e->getMessage()]);
            }
        }
        try {
            $this->clearCaches();
        } catch (Throwable $e) {
            Log::error('Cache clear after restore failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Langkah setelah file diganti.
     */
    protected function finalize(): void
    {
        $this->clearCaches();

        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('Migrasi database gagal: ' . Artisan::output());
        }
    }

    protected function clearCaches(): void
    {
        Artisan::call('optimize:clear');
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function state(): ?array
    {
        $state = json_decode((string) @file_get_contents($this->workPath . '/state.json'), true);

        return is_array($state) && isset($state['sha']) ? $state + ['git_head' => null, 'files' => []] : null;
    }

    private function saveState(string $sha, array $files): void
    {
        $json = json_encode([
            'sha' => $sha,
            'git_head' => $this->gitHead(),
            'updated_at' => now()->toIso8601String(),
            'files' => $files,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (@file_put_contents($this->workPath . '/state.json', $json) === false) {
            throw new RuntimeException('Gagal menyimpan catatan versi di storage/app/updates.');
        }
    }

    /**
     * Baca commit aktif langsung dari folder .git, tanpa perintah git.
     */
    private function gitHead(): ?string
    {
        $git = $this->basePath . '/.git';
        $head = trim((string) @file_get_contents("$git/HEAD"));

        if (str_starts_with($head, 'ref: ')) {
            $ref = substr($head, 5);
            $head = trim((string) @file_get_contents("$git/$ref"));
            if ($head === '' && preg_match('~^([0-9a-f]{40}) ' . preg_quote($ref, '~') . '$~m', (string) @file_get_contents("$git/packed-refs"), $match)) {
                $head = $match[1];
            }
        }

        return preg_match('~^[0-9a-f]{40}$~', $head) ? $head : null;
    }
}
