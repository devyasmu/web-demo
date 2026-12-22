<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ListsContent;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AnnouncementController extends Controller
{
    use ListsContent;

    private const STATUSES = [
        'aktif' => 'Aktif',
        'nonaktif' => 'Nonaktif',
        'berakhir' => 'Sudah berakhir',
    ];

    public const PRIORITIES = [
        'low' => 'Rendah',
        'normal' => 'Normal',
        'high' => 'Tinggi',
        'urgent' => 'Penting / Mendesak',
    ];

    public function index(Request $request)
    {
        $filters = $this->listFilters($request, self::STATUSES);

        $query = Announcement::latest();
        $this->applySearch($query, $filters['q'], ['title']);
        match ($filters['status']) {
            'aktif' => $query->where('is_active', true),
            'nonaktif' => $query->where('is_active', false),
            'berakhir' => $query->whereNotNull('end_date')->where('end_date', '<', now()),
            default => null,
        };

        $announcements = $this->paginateList($query);
        if ($redirect = $this->outOfRange($announcements)) {
            return $redirect;
        }

        return view('admin.announcements.index', [
            'announcements' => $announcements,
            'filters' => $filters,
            'statuses' => self::STATUSES,
        ]);
    }

    public function create()
    {
        return view('admin.announcements.create', ['announcement' => new Announcement(['priority' => 'normal', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['title']);

        Announcement::create($data);

        return redirect()->route('admin.announcements.index')
            ->with('success', 'Pengumuman berhasil ditambahkan.');
    }

    public function show(Announcement $announcement)
    {
        return redirect()->route('admin.announcements.edit', $announcement);
    }

    public function edit(Announcement $announcement)
    {
        return view('admin.announcements.edit', compact('announcement'));
    }

    public function update(Request $request, Announcement $announcement)
    {
        $data = $this->validated($request);
        if ($announcement->title !== $data['title'] || !$announcement->slug) {
            $data['slug'] = $this->uniqueSlug($data['title'], $announcement->id);
        }

        $announcement->update($data);

        return redirect()->route('admin.announcements.index')
            ->with('success', 'Pengumuman berhasil diperbarui.');
    }

    public function destroy(Announcement $announcement)
    {
        $announcement->delete();

        return $this->backToList('admin.announcements.index')
            ->with('success', 'Pengumuman berhasil dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'priority' => 'required|in:' . implode(',', array_keys(self::PRIORITIES)),
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ], [
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'pengumuman';
        $slug = $base;
        $n = 2;

        while (Announcement::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $n++;
        }

        return $slug;
    }
}
