<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\UpdateService;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class UpdateController extends Controller
{
    public function __construct(private UpdateService $updates)
    {
    }

    public function index()
    {
        $current = $this->updates->currentVersion();
        $commits = [];
        $checkError = null;

        try {
            $commits = $this->updates->latestCommits();
        } catch (RuntimeException $e) {
            $checkError = $e->getMessage();
        }

        // Commit yang lebih baru dari versi terpasang.
        $position = array_search($current, array_column($commits, 'sha'), true);

        return view('admin.update', [
            'enabled' => config('update.enabled'),
            'current' => $current,
            'lastUpdatedAt' => $this->updates->lastUpdatedAt(),
            'latest' => $commits[0] ?? null,
            'newCommits' => $position === false ? $commits : array_slice($commits, 0, $position),
            'currentIsListed' => $position !== false,
            'checkError' => $checkError,
        ]);
    }

    /**
     * Jumlah pembaruan yang menunggu, untuk badge sidebar yang diperbarui browser.
     */
    public function status()
    {
        return response()->json(['pending' => $this->updates->pendingCount()])
            ->header('Cache-Control', 'no-store');
    }

    public function check()
    {
        try {
            $this->updates->latestCommits(true);
        } catch (RuntimeException) {
            // Pesannya ditampilkan oleh halaman index.
        }

        return redirect()->route('admin.update.index');
    }

    public function store()
    {
        try {
            $count = $this->updates->update();
        } catch (RuntimeException $e) {
            return redirect()->route('admin.update.index')->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Update failed', ['exception' => $e]);

            return redirect()->route('admin.update.index')
                ->with('error', 'Pembaruan gagal karena kesalahan tak terduga. Detail ada di storage/logs/laravel.log.');
        }

        return redirect()->route('admin.update.index')
            ->with('success', "Website berhasil diperbarui ($count file berubah). Buka website untuk memastikan tampilannya normal.");
    }
}
