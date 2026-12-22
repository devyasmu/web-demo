<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Services\News\NewsImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bagian atas beranda: angka ringkasan dan gambar latar saat belum ada slider.
 */
class HomeHeroTest extends TestCase
{
    use RefreshDatabase;

    private ?User $user = null;

    private ?Category $category = null;

    public function test_summary_counts_all_published_news_not_just_what_is_shown(): void
    {
        foreach (range(1, 9) as $i) {
            $this->news("Berita $i", ['is_featured' => true]);
        }
        $this->news('Draf', ['is_published' => false]);
        foreach (range(1, 3) as $i) {
            \App\Models\Gallery::create(['title' => "Album $i", 'slug' => "album-$i", 'image' => 'galleries/a.jpg', 'is_active' => $i !== 3]);
        }

        $this->get(route('home'))->assertOk()
            ->assertSeeInOrder(['home-live-grid', '<b>9</b><span>Berita</span>', '<b>2</b><span>Galeri</span>'], false)
            ->assertDontSee('<span>Akses</span>', false);
    }

    public function test_hero_background_skips_generated_covers_and_government_photos(): void
    {
        $this->news('Kegiatan Sekolah', ['featured_image' => 'posts/kegiatan.jpg', 'created_at' => now()->subDays(3)]);
        $this->news('Sampul Impor', ['featured_image' => NewsImages::COVER_PREFIX.'abc.jpg', 'source_url' => 'https://ditsmp.go.id/a', 'created_at' => now()->subDays(1)]);
        $this->news('Foto Pemerintah', ['featured_image' => 'posts/berita-foto.jpg', 'source_url' => 'https://kemenag.go.id/b']);

        $this->get(route('home'))->assertOk()
            ->assertSee('data-hero-image src="'.asset('storage/posts/kegiatan.jpg').'"', false)
            ->assertDontSee('data-hero-image src="'.asset('storage/'.NewsImages::COVER_PREFIX.'abc.jpg').'"', false)
            ->assertDontSee('data-hero-image src="'.asset('storage/posts/berita-foto.jpg').'"', false);
    }

    public function test_foundation_school_photo_can_be_the_hero_background(): void
    {
        $this->news('Berita SMK', ['featured_image' => 'posts/berita-smk.jpg', 'source_url' => 'https://smkyasmu.sch.id/x', 'canonical_to_source' => true]);

        $this->get(route('home'))->assertOk()
            ->assertSee('data-hero-image src="'.asset('storage/posts/berita-smk.jpg').'"', false);
    }

    private function news(string $title, array $attributes = []): Post
    {
        $user = $this->user ??= User::factory()->create();
        $category = $this->category ??= Category::create(['name' => 'Berita', 'slug' => 'berita']);

        $post = Post::create($attributes + [
            'title' => $title,
            'slug' => \Illuminate\Support\Str::slug($title),
            'content' => '<p>Isi</p>',
            'category_id' => $category->id,
            'user_id' => $user->id,
            'is_published' => true,
            'is_featured' => true,
            'published_at' => now(),
        ]);
        if (isset($attributes['created_at'])) {
            $post->forceFill(['created_at' => $attributes['created_at']])->save();
        }

        return $post;
    }
}
