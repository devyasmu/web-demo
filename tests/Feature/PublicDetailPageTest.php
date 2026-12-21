<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jalankan dengan SQLite in-memory:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=PublicDetailPageTest
 */
class PublicDetailPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_announcement_opens_when_old_ones_have_no_slug(): void
    {
        $this->announcement('Rapat Wali Murid', ['slug' => 'rapat', 'start_date' => '2026-01-15 08:00:00']);
        $this->announcement('Pengumuman Lain', ['slug' => 'lain']);
        $this->announcement('Tanpa Slug');
        $this->announcement('Sudah Lewat', ['slug' => 'lewat', 'end_date' => now()->subDay()]);

        $html = $this->get('/announcements/rapat')->assertOk()
            ->assertSee('Pengumuman Lain')->assertDontSee('Tanpa Slug')->assertDontSee('Sudah Lewat')
            ->assertSee('15')->assertSee('2026')->getContent();
        $this->assertStylesClosed($html);

        $this->get('/announcements')->assertOk()->assertSee('Rapat Wali Murid')->assertDontSee('Tanpa Slug');
    }

    public function test_post_page_closes_its_styles(): void
    {
        $category = Category::create(['name' => 'Berita', 'slug' => 'berita', 'is_active' => true]);
        Post::create([
            'title' => 'Kabar', 'slug' => 'kabar', 'content' => '<p>Isi</p>', 'category_id' => $category->id,
            'user_id' => User::factory()->create()->id, 'is_published' => true, 'published_at' => now()->subDay(),
        ]);

        $this->assertStylesClosed($this->get('/posts/kabar')->assertOk()->getContent());
    }

    private function announcement(string $title, array $data = []): void
    {
        Announcement::create($data + ['title' => $title, 'content' => '<p>Isi</p>', 'priority' => 'high', 'is_active' => true]);
    }

    /** Tag style yang tidak ditutup menelan footer dan tombol di bawahnya. */
    private function assertStylesClosed(string $html): void
    {
        $this->assertSame(substr_count($html, '<style'), substr_count($html, '</style>'));
    }
}
