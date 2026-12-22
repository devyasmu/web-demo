<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Category;
use App\Models\Download;
use App\Models\Gallery;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Daftar konten admin: pagination 20 per halaman, cari, filter, dan kembali ke halaman yang sama.
 * Jalankan: DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=AdminContentListTest
 */
class AdminContentListTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $berita;

    private Category $kegiatan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->berita = Category::create(['name' => 'Berita Pendidikan', 'slug' => 'berita-pendidikan', 'color' => '#123456']);
        $this->kegiatan = Category::create(['name' => 'Kegiatan', 'slug' => 'kegiatan', 'color' => '#654321']);
        Category::create(['name' => 'Tidak Dipakai', 'slug' => 'tidak-dipakai']);
    }

    public function test_posts_are_split_into_pages_of_twenty(): void
    {
        foreach (range(1, 25) as $i) {
            $this->post_(sprintf('Artikel %02d', $i), ['created_at' => now()->subMinutes(100 - $i)]);
        }

        $this->get(route('admin.admin-posts.index'))->assertOk()
            ->assertSee('Menampilkan 1–20 dari 25')
            ->assertSee('Artikel 25')->assertSee('Artikel 06')->assertDontSee('Artikel 05')
            ->assertSee('page=2', false);

        $this->get(route('admin.admin-posts.index', ['page' => 2]))->assertOk()
            ->assertSee('Menampilkan 21–25 dari 25')
            ->assertSee('Artikel 05')->assertDontSee('Artikel 06');

        // Halaman yang sudah tidak ada diarahkan ke halaman terakhir.
        $this->get(route('admin.admin-posts.index', ['page' => 9]))
            ->assertRedirect(route('admin.admin-posts.index', ['page' => 2]));
    }

    public function test_posts_can_be_searched_and_filtered_and_filters_stay_on_other_pages(): void
    {
        $this->post_('Draf Impor Kemenag', ['source_url' => 'https://kemenag.go.id/a', 'is_published' => false]);
        $this->post_('Impor Terbit', ['source_url' => 'https://kemenag.go.id/b', 'is_published' => true]);
        $this->post_('Tulisan Sendiri', ['is_published' => true, 'category_id' => $this->kegiatan->id]);
        $this->post_('Diskon 100% Seragam', ['is_published' => false]);
        foreach (range(1, 22) as $i) {
            $this->post_("Draf Impor Lama $i", ['source_url' => "https://kemenag.go.id/l$i", 'is_published' => false, 'created_at' => now()->subDay()]);
        }

        $this->get(route('admin.admin-posts.index', ['status' => 'draf-impor']))->assertOk()
            ->assertSee('23 hasil ditemukan.')
            ->assertSee('Draf Impor Kemenag')->assertDontSee('Impor Terbit')->assertDontSee('Tulisan Sendiri')
            ->assertSee('status=draf-impor&amp;page=2', false);

        $this->get(route('admin.admin-posts.index', ['status' => 'impor', 'q' => 'terbit']))
            ->assertSee('Impor Terbit')->assertDontSee('Draf Impor Kemenag');

        $this->get(route('admin.admin-posts.index', ['kategori' => $this->kegiatan->id]))
            ->assertSee('Tulisan Sendiri')->assertDontSee('Impor Terbit');

        // Tanda % dicari apa adanya, bukan sebagai karakter pengganti.
        $this->get(route('admin.admin-posts.index', ['q' => '100%']))
            ->assertSee('Diskon 100% Seragam')->assertSee('1 hasil ditemukan.');

        // Status yang tidak dikenal diabaikan; kategori yang tidak dipakai artikel tidak ditawarkan.
        $this->get(route('admin.admin-posts.index', ['status' => "x' OR 1=1", 'kategori' => 'abc']))->assertOk()
            ->assertSee('Menampilkan 1–20 dari 26')
            ->assertDontSee('Tidak Dipakai');

        $this->get(route('admin.admin-posts.index', ['q' => 'tidak ada judul ini']))
            ->assertSee('Tidak ada yang cocok dengan pencarian/filter ini');
    }

    public function test_deleting_returns_to_the_same_page_and_filter(): void
    {
        $posts = collect(range(1, 3))->map(fn ($i) => $this->post_("Draf $i", ['source_url' => "https://x.go.id/$i", 'is_published' => false]));
        $list = route('admin.admin-posts.index', ['status' => 'draf-impor', 'page' => 1]);

        $this->from($list)->post(route('admin.admin-posts.bulk-destroy'), ['ids' => $posts->take(2)->pluck('id')->all()])
            ->assertRedirect($list);
        $this->from($list)->delete(route('admin.admin-posts.destroy', $posts[2]))->assertRedirect($list);
        $this->assertSame(0, Post::count());

        // Dari halaman lain (misal halaman edit) kembali ke daftar biasa.
        $post = $this->post_('Satu Lagi');
        $this->from(route('admin.admin-posts.edit', $post))->delete(route('admin.admin-posts.destroy', $post))
            ->assertRedirect(route('admin.admin-posts.index'));
    }

    public function test_announcements_galleries_and_downloads_are_paginated_and_filterable(): void
    {
        foreach (range(1, 21) as $i) {
            Announcement::create(['title' => "Pengumuman $i", 'slug' => "pengumuman-$i", 'content' => 'Isi', 'is_active' => $i !== 1,
                'end_date' => $i === 2 ? now()->subDay() : null]);
            Gallery::create(['title' => "Album $i", 'slug' => "album-$i", 'image' => 'galleries/a.jpg', 'is_active' => true,
                'category_id' => $i === 1 ? $this->kegiatan->id : null, 'location' => $i === 1 ? 'Aula Gresik' : null]);
            Download::create(['title' => "Berkas $i", 'file_path' => 'downloads/a.pdf', 'file_name' => "berkas-$i.pdf",
                'file_type' => 'pdf', 'file_size' => 100, 'is_active' => $i !== 1]);
        }

        $this->get(route('admin.announcements.index'))->assertOk()->assertSee('Menampilkan 1–20 dari 21');
        $this->get(route('admin.announcements.index', ['status' => 'nonaktif']))->assertSee('1 hasil ditemukan.');
        $this->get(route('admin.announcements.index', ['status' => 'berakhir']))->assertSee('Pengumuman 2')->assertSee('1 hasil ditemukan.');

        $this->get(route('admin.galleries.index'))->assertOk()->assertSee('Menampilkan 1–20 dari 21');
        $this->get(route('admin.galleries.index', ['q' => 'aula']))->assertSee('Album 1')->assertSee('1 hasil ditemukan.');
        $this->get(route('admin.galleries.index', ['kategori' => $this->kegiatan->id]))->assertSee('1 hasil ditemukan.');

        $this->get(route('admin.downloads.index'))->assertOk()->assertSee('Menampilkan 1–20 dari 21');
        $this->get(route('admin.downloads.index', ['q' => 'berkas-21.pdf']))->assertSee('Berkas 21')->assertSee('1 hasil ditemukan.');
        $this->get(route('admin.downloads.index', ['status' => 'nonaktif']))->assertSee('1 hasil ditemukan.');
    }

    private function post_(string $title, array $attributes = []): Post
    {
        $post = Post::create($attributes + [
            'title' => $title,
            'slug' => \Illuminate\Support\Str::slug($title).'-'.\Illuminate\Support\Str::random(4),
            'content' => '<p>Isi</p>',
            'category_id' => $this->berita->id,
            'user_id' => $this->user->id,
            'is_published' => true,
        ]);
        if (isset($attributes['created_at'])) {
            $post->forceFill(['created_at' => $attributes['created_at']])->save();
        }

        return $post;
    }
}
