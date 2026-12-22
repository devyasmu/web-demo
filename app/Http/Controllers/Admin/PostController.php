<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ListsContent;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PostController extends Controller
{
    use ListsContent;

    private const STATUSES = [
        'terbit' => 'Terbit',
        'draf' => 'Draf',
        'impor' => 'Hasil Ambil Berita',
        'draf-impor' => 'Draf hasil Ambil Berita',
    ];

    /** Asal berita impor hanya diisi sistem, tidak dari form. */
    private const SOURCE_FIELDS = ['source_name', 'source_url', 'source_excerpt', 'canonical_to_source'];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $filters = $this->listFilters($request, self::STATUSES);

        $query = \App\Models\Post::with('category', 'user')->latest();
        $this->applySearch($query, $filters['q'], ['title']);
        match ($filters['status']) {
            'terbit' => $query->where('is_published', true),
            'draf' => $query->where('is_published', false),
            'impor' => $query->whereNotNull('source_url')->where('source_url', '!=', ''),
            'draf-impor' => $query->where('is_published', false)->whereNotNull('source_url')->where('source_url', '!=', ''),
            default => null,
        };
        if ($filters['kategori']) {
            $query->where('category_id', $filters['kategori']);
        }

        $posts = $this->paginateList($query);
        if ($redirect = $this->outOfRange($posts)) {
            return $redirect;
        }

        return view('admin.admin-posts.index', [
            'posts' => $posts,
            'filters' => $filters,
            'statuses' => self::STATUSES,
            'categories' => $this->usedCategories(\App\Models\Post::class),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = \App\Models\Category::all();
        return view('admin.admin-posts.create', compact('categories'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'excerpt' => 'nullable|string',
            'content' => 'required|string',
            'featured_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'category_id' => 'required|exists:categories,id',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'is_noindex' => 'boolean',
            'published_at' => 'nullable|date',
        ]);

        $data = $request->except(self::SOURCE_FIELDS);
        $data['user_id'] = auth()->id();
        $data['slug'] = $this->uniqueSlug($request->title);
        $data['is_published'] = $request->has('is_published');
        $data['is_featured'] = $request->has('is_featured');
        $data['is_noindex'] = $request->has('is_noindex');
        $data['published_at'] = $this->publishedAt($request);

        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = $request->file('featured_image')->store('posts', 'public');
        }

        \App\Models\Post::create($data);

        return redirect()->route('admin.admin-posts.index')
            ->with('success', 'Post berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(\App\Models\Post $post)
    {
        $categories = \App\Models\Category::all();
        return view('admin.admin-posts.edit', compact('post', 'categories'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, \App\Models\Post $post)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'excerpt' => 'nullable|string',
            'content' => 'required|string',
            'featured_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'category_id' => 'required|exists:categories,id',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'is_noindex' => 'boolean',
            'published_at' => 'nullable|date',
        ]);

        $data = $request->except(self::SOURCE_FIELDS);
        $data['slug'] = $this->uniqueSlug($request->title, $post->id);
        $data['is_published'] = $request->has('is_published');
        $data['is_featured'] = $request->has('is_featured');
        $data['is_noindex'] = $request->has('is_noindex');
        $data['published_at'] = $this->publishedAt($request, $post->published_at);

        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = $request->file('featured_image')->store('posts', 'public');
        }

        $post->update($data);

        return redirect()->route('admin.admin-posts.index')
            ->with('success', 'Post berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(\App\Models\Post $post)
    {
        $this->deleteImportedImage($post);
        $post->delete();

        return $this->backToList('admin.admin-posts.index')
            ->with('success', 'Post berhasil dihapus.');
    }

    /**
     * Hapus beberapa post sekaligus dari daftar.
     */
    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer',
        ], ['ids.required' => 'Pilih minimal satu post.']);

        $posts = \App\Models\Post::whereIn('id', $request->input('ids'))->get();
        foreach ($posts as $post) {
            $this->deleteImportedImage($post);
            $post->delete();
        }

        return $this->backToList('admin.admin-posts.index')
            ->with('success', $posts->count().' post berhasil dihapus.');
    }

    /**
     * Gambar buatan/unduhan fitur Ambil Berita ikut dihapus bila tidak dipakai post lain.
     */
    private function deleteImportedImage(\App\Models\Post $post): void
    {
        $image = $post->featured_image;
        if ($post->isImported() && $image && str_starts_with($image, 'posts/berita-')
            && ! \App\Models\Post::where('featured_image', $image)->where('id', '!=', $post->id)->exists()) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($image);
        }
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($title);
        $slug = $baseSlug;
        $counter = 2;

        while (\App\Models\Post::where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    private function publishedAt(Request $request, $current = null)
    {
        if ($request->filled('published_at')) {
            return $request->published_at;
        }

        if ($request->has('is_published')) {
            return $current ?: now();
        }

        return null;
    }
}
