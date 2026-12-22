<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsSource;
use App\Services\News\NewsSources;
use App\Services\News\SourceDetector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class NewsSourceController extends Controller
{
    private const SESSION_KEY = 'news_source_detect';

    public function index(Request $request, NewsSources $sources)
    {
        return view('admin.news-sources.index', [
            'catalog' => $sources->catalog($request->getHost()),
            'envList' => trim((string) config('news.enabled')),
        ]);
    }

    /**
     * Langkah 1: deteksi otomatis dari URL, tampilkan pratinjau.
     */
    public function check(Request $request, SourceDetector $detector, NewsSources $sources)
    {
        $request->validate(['url' => 'required|string|max:500'], ['url.required' => 'Masukkan alamat situs.']);

        try {
            $detected = $detector->detect($request->input('url'));
        } catch (\Throwable $e) {
            return redirect()->route('admin.news-sources.index')->withInput()
                ->with('error', 'Gagal mengenali sumber: '.$e->getMessage());
        }

        foreach ($sources->catalog($request->getHost()) as $source) {
            if ($source['list']['url'] === $detected['list']['url']) {
                return redirect()->route('admin.news-sources.index')->withInput()
                    ->with('error', "Sumber ini sudah ada: {$source['name']}.");
            }
        }

        // Aturan hasil deteksi disimpan di sesi server, bukan di form, agar tidak bisa diubah dari browser.
        $token = Str::random(32);
        $request->session()->put(self::SESSION_KEY, [
            'token' => $token,
            'name' => $detected['name'],
            'list_type' => $detected['list']['type'],
            'list_url' => $detected['list']['url'],
            'link_pattern' => $detected['link'],
        ]);

        return view('admin.news-sources.preview', ['detected' => $detected, 'token' => $token]);
    }

    /**
     * Langkah 2: simpan setelah admin memeriksa pratinjau.
     */
    public function store(Request $request)
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        $request->validate([
            'token' => 'required|string',
            'name' => 'required|string|max:80',
            'scope' => 'nullable|string|max:60',
            'mode' => 'required|in:rewrite,copy',
            'confirm' => 'accepted',
        ], [
            'confirm.accepted' => 'Centang pernyataan izin terlebih dahulu.',
        ]);

        if (! $pending || ! hash_equals($pending['token'], (string) $request->input('token'))) {
            return redirect()->route('admin.news-sources.index')
                ->with('error', 'Pratinjau sudah kedaluwarsa. Periksa ulang alamatnya.');
        }

        $host = Str::slug(str_replace('.', '-', preg_replace('/^www\./', '', (string) parse_url($pending['list_url'], PHP_URL_HOST))));
        $key = 'situs-'.Str::limit($host, 40, '');
        for ($i = 2; NewsSource::where('key', $key)->exists() || config("news.sources.{$key}"); $i++) {
            $key = 'situs-'.Str::limit($host, 40, '').'-'.$i;
        }

        NewsSource::create([
            'key' => $key,
            'builtin' => false,
            'name' => strip_tags($request->input('name')),
            'scope' => strip_tags((string) $request->input('scope')) ?: null,
            'mode' => $request->input('mode'),
            'list_type' => $pending['list_type'],
            'list_url' => $pending['list_url'],
            'link_pattern' => $pending['link_pattern'],
            'is_active' => true,
            'permission_confirmed' => true,
            'created_by' => auth()->id(),
        ]);

        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('admin.news-sources.index')
            ->with('success', 'Sumber "'.strip_tags($request->input('name')).'" ditambahkan dan bisa dipakai di menu Ambil Berita.');
    }

    /**
     * Aktifkan / matikan sumber (bawaan maupun tambahan) untuk situs ini.
     */
    public function toggle(Request $request, NewsSources $sources, string $key)
    {
        $source = $sources->catalog($request->getHost())[$key] ?? null;
        abort_unless($source, 404);

        if ($source['builtin']) {
            NewsSource::updateOrCreate(['key' => $key], ['builtin' => true, 'is_active' => ! $source['active']]);
        } else {
            NewsSource::where('key', $key)->update(['is_active' => ! $source['active']]);
        }

        return redirect()->route('admin.news-sources.index')
            ->with('success', "{$source['name']} ".($source['active'] ? 'dimatikan.' : 'diaktifkan.'));
    }

    public function destroy(NewsSource $newsSource)
    {
        abort_if($newsSource->builtin, 404);

        Cache::forget('news-list:'.$newsSource->key.':'.md5((string) $newsSource->list_url));
        $newsSource->delete();

        return redirect()->route('admin.news-sources.index')
            ->with('success', "Sumber {$newsSource->name} dihapus. Berita yang sudah diambil tidak ikut terhapus.");
    }
}
