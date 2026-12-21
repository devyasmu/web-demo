<?php

namespace App\Console\Commands;

use App\Services\UpdateService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Pembaruan otomatis lewat cron. Sama dengan tombol "Perbarui Sekarang" di admin.
 */
class UpdateSite extends Command
{
    protected $signature = 'site:update';

    protected $description = 'Pasang versi terbaru website dari GitHub jika ada (untuk cron)';

    public function handle(UpdateService $updates): int
    {
        // File yang dibuat root tidak bisa ditimpa lagi oleh pembaruan dari panel admin.
        if (function_exists('posix_geteuid') && posix_geteuid() === 0 && fileowner(base_path('artisan')) !== 0) {
            $this->error('Jangan jalankan sebagai root. Jalankan sebagai pemilik folder situs, misalnya: sudo -u www php artisan site:update');

            return self::FAILURE;
        }

        try {
            $latest = $updates->latestCommits(true)[0]['sha'];
            if ($updates->currentVersion() === $latest) {
                $this->info('Website sudah versi terbaru (' . substr($latest, 0, 7) . ').');

                return self::SUCCESS;
            }

            $count = $updates->update();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Website berhasil diperbarui ke ' . substr((string) $updates->currentVersion(), 0, 7) . " ($count file berubah).");

        return self::SUCCESS;
    }
}
