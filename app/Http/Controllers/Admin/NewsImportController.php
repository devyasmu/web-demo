<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Post;
use App\Services\News\NewsImporter;
use App\Services\News\NewsSources;
use App\Services\News\SumopodWriter;
use Illuminate\Http\Request;

class NewsImportController extends Controller
{
    public function index(Request $request, NewsSources $sources, SumopodWriter $writer)
    {
        $enabled = $sources->enabled($request->getHost());
        $source = $enabled[$request->query('sumber')] ?? reset($enabled) ?: null;

        $items = [];
        $error = null;

        if ($source) {
            try {
                $items = $sources->latest($source, $request->boolean('segarkan'));
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        foreach ($items as $i => $item) {
            $items[$i]['labels'] = $sources->labels($item, $source);
        }
        // Berita pendidikan di atas; urutan terbaru tetap terjaga di tiap kelompok.
        usort($items, fn ($a, $b) => $b['labels']['education'] <=> $a['labels']['education']);

        $categories = Category::orderBy('name')->get();
        $defaultCategory = $categories->first(fn ($c) => str_contains(strtolower($c->name), 'berita')) ?? $categories->first();

        return view('admin.news-import.index', [
            'sources' => $enabled,
            'source' => $source,
            'items' => $items,
            'imported' => Post::whereIn('source_url', array_column($items, 'url'))->pluck('id', 'source_url'),
            'error' => $error,
            'categories' => $categories,
            'defaultCategoryId' => $defaultCategory?->id,
            'aiEnabled' => $writer->enabled(),
            'aiModel' => $writer->model(),
            'maxPerRun' => NewsImporter::MAX_PER_RUN,
        ]);
    }

    public function store(Request $request, NewsSources $sources, NewsImporter $importer)
    {
        $request->validate([
            'source' => 'required|string',
            'urls' => 'required|array|min:1|max:'.NewsImporter::MAX_PER_RUN,
            'urls.*' => 'string|max:500',
            'category_id' => 'required|exists:categories,id',
        ], [
            'urls.required' => 'Pilih minimal satu berita.',
            'urls.max' => 'Paling banyak '.NewsImporter::MAX_PER_RUN.' berita sekali ambil.',
        ]);

        $source = $sources->find($request->input('source'), $request->getHost());
        if (! $source) {
            return back()->with('error', 'Sumber berita tidak dikenal.');
        }

        // AI bisa butuh puluhan detik per berita.
        @set_time_limit(300);

        try {
            $result = $importer->import($source, $request->input('urls'), (int) $request->category_id, (int) auth()->id());
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal mengambil berita: '.$e->getMessage());
        }

        $created = count($result['created']);
        $notes = [];
        if ($result['skipped'] > 0) {
            $notes[] = "{$result['skipped']} berita dilewati karena sudah pernah diambil.";
        }
        if ($result['errors']) {
            $notes[] = 'Gagal: '.implode(' | ', $result['errors']);
        }

        $redirect = redirect()->route('admin.admin-posts.index');
        if ($created > 0) {
            $redirect->with('success', "{$created} berita masuk sebagai draf. Periksa isinya, lalu centang Terbit.");
        }

        return $notes || $created === 0
            ? $redirect->with('error', trim(($created === 0 ? 'Tidak ada berita baru yang disimpan. ' : '').implode(' ', $notes)))
            : $redirect;
    }
}
