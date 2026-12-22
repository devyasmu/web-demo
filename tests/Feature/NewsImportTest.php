<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Services\News\NewsSources;
use App\Services\News\SafeFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Jalankan dengan SQLite in-memory:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=NewsImportTest
 */
class NewsImportTest extends TestCase
{
    use RefreshDatabase;

    private const URL_A = 'https://kemenag.go.id/nasional/pendaftaran-ppg-madrasah-dibuka-ab12c';
    private const URL_B = 'https://kemenag.go.id/opini/esensi-kepengasuhan-xy9zq';
    private const SMK_URL = 'https://smkyasmu.sch.id/berita/kunjungan-industri-ke-pt-yakult';
    private const SMK_IMAGE = 'https://smkyasmu.sch.id/uploads/berita/yakult.jpg';

    private User $admin;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Cache::flush();
        SafeFetcher::resolveUsing(fn () => ['93.184.216.34']); // tanpa DNS sungguhan
        config(['services.sumopod.key' => 'sk-uji', 'services.sumopod.model' => 'model-uji', 'news.enabled' => null]);
        $this->admin = User::factory()->create();
        $this->category = Category::create(['name' => 'Berita Pendidikan', 'slug' => 'berita-pendidikan']);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        SafeFetcher::resolveUsing(null);
        parent::tearDown();
    }

    public function test_page_lists_feed_with_labels_and_marks_imported_items(): void
    {
        $this->fakeSources();
        $this->importedPost(self::URL_B);

        $this->get(route('admin.news-import.index', ['sumber' => 'kemenag']))->assertOk()
            ->assertSee('Pendaftaran PPG Madrasah Dibuka')
            ->assertSee('Pendidikan')
            ->assertSee('Opini/Feature')
            ->assertSee('Sudah diambil')
            ->assertSee('model-uji');
    }

    public function test_opinion_pieces_cannot_be_picked_or_imported(): void
    {
        $this->fakeSources();

        $html = $this->get(route('admin.news-import.index', ['sumber' => 'kemenag']))->assertOk()
            ->assertSee('tulisan pribadi, tidak bisa diambil')->getContent();
        $this->assertMatchesRegularExpression('~value="'.preg_quote(self::URL_B, '~').'"\s+disabled~', $html);

        // Dikirim paksa tetap ditolak server, tanpa memanggil AI.
        $this->importKemenag([self::URL_B])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'opini/tulisan pribadi tidak bisa diambil'));

        $this->assertSame(0, Post::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sumopod'));
    }

    public function test_bulk_delete_removes_posts_and_their_import_images(): void
    {
        Storage::disk('public')->put('posts/berita-aaa.jpg', 'x');
        Storage::disk('public')->put('posts/foto-sendiri.jpg', 'x');
        $imported = $this->importedPost(self::URL_A, ['featured_image' => 'posts/berita-aaa.jpg']);
        $own = $this->importedPost(self::URL_B, ['featured_image' => 'posts/foto-sendiri.jpg']);
        $keep = $this->importedPost('https://kemenag.go.id/nasional/lain-cc33d');

        $this->post(route('admin.admin-posts.bulk-destroy'), ['ids' => [$imported->id, $own->id]])
            ->assertRedirect(route('admin.admin-posts.index'))
            ->assertSessionHas('success', '2 post berhasil dihapus.');

        $this->assertSame([$keep->id], Post::pluck('id')->all());
        Storage::disk('public')->assertMissing('posts/berita-aaa.jpg');
        // Foto yang diganti admin sendiri tidak ikut dihapus.
        Storage::disk('public')->assertExists('posts/foto-sendiri.jpg');

        $this->post(route('admin.admin-posts.bulk-destroy'), [])->assertSessionHasErrors('ids');
        $this->get(route('admin.admin-posts.index'))->assertOk()->assertSee('Hapus terpilih')->assertSee('form="bulkDeleteForm"', false);
    }

    public function test_foundation_site_also_gets_its_own_schools(): void
    {
        $sources = app(NewsSources::class);

        $this->assertSame(['kemenag', 'kemenag-jatim', 'kemendikdasmen', 'ditsmp'], array_keys($sources->enabled('min3lamongan.sch.id')));
        $this->assertSame(['smk-yasmu', 'ma-yasmu', 'kemenag', 'kemenag-jatim', 'kemendikdasmen', 'ditsmp'], array_keys($sources->enabled('yasmumanyar.or.id')));

        config(['news.enabled' => 'kemenag, kemenag-jatim, tidak-ada']);
        $this->assertSame(['kemenag', 'kemenag-jatim'], array_keys($sources->enabled('yasmumanyar.or.id')));
    }

    public function test_other_sites_cannot_import_foundation_schools(): void
    {
        $this->fakeSources();

        $this->post('http://min3lamongan.sch.id/admin/ambil-berita', [
            'source' => 'smk-yasmu', 'urls' => [self::SMK_URL], 'category_id' => $this->category->id,
        ])->assertSessionHas('error', 'Sumber berita tidak dikenal.');

        $this->assertSame(0, Post::count());
    }

    public function test_government_news_becomes_noindex_draft_written_by_ai_with_cover(): void
    {
        $this->fakeSources(aiReply: json_encode([
            'judul' => 'Kemenag Buka Pendaftaran PPG Guru Madrasah',
            'ringkasan' => 'Pendaftaran PPG dibuka hingga 30 Desember.',
            'meta_judul' => 'Pendaftaran PPG Guru Madrasah Dibuka',
            'meta_deskripsi' => 'Kemenag membuka pendaftaran PPG bagi guru madrasah.',
            'bagian' => [
                ['subjudul' => '', 'paragraf' => ['Kemenag membuka pendaftaran PPG.', '<script>alert(1)</script>']],
                ['subjudul' => 'Cara Mendaftar', 'paragraf' => ['Daftar lewat laman resmi.']],
            ],
        ]));

        $this->importKemenag([self::URL_A])
            ->assertRedirect(route('admin.admin-posts.index'))
            ->assertSessionHas('success');

        $post = Post::sole();
        $this->assertSame('Kemenag Buka Pendaftaran PPG Guru Madrasah', $post->title);
        $this->assertSame('kemenag-buka-pendaftaran-ppg-guru-madrasah', $post->slug);
        $this->assertFalse($post->is_published);
        $this->assertNull($post->published_at);
        $this->assertTrue($post->is_noindex);
        $this->assertFalse($post->canonical_to_source);
        $this->assertSame(self::URL_A, $post->source_url);
        $this->assertSame('Kementerian Agama RI', $post->source_name);
        $this->assertStringContainsString('Isi lengkap berita PPG', $post->source_excerpt);
        $this->assertStringContainsString('<h2>Cara Mendaftar</h2>', $post->content);
        $this->assertStringNotContainsString('<script>', $post->content);

        // Berita tanpa foto: sampul buatan sistem.
        $this->assertStringStartsWith(\App\Services\News\NewsImages::COVER_PREFIX, $post->featured_image);
        Storage::disk('public')->assertExists($post->featured_image);
        $this->assertSame('image/jpeg', getimagesizefromstring(Storage::disk('public')->get($post->featured_image))['mime']);

        // AI menerima teks lengkap dari API Kemenag, dengan kunci dan model dari .env.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ai.sumopod.com/v1/chat/completions')
            && $r->hasHeader('Authorization', 'Bearer sk-uji')
            && $r['model'] === 'model-uji'
            && str_contains($r['messages'][1]['content'], 'Isi lengkap berita PPG'));
    }

    /**
     * @dataProvider governmentPhotos
     */
    public function test_government_news_uses_original_photo_with_credit_when_suitable(string $imageUrl, int $width, bool $used): void
    {
        config(['services.sumopod.key' => null]);
        ob_start();
        imagejpeg(imagecreatetruecolor($width, (int) ($width * 0.6)));
        $photo = ob_get_clean();
        Http::fake([
            'kemenag.go.id/api/articles/ab12c' => Http::response(['data' => [
                'content' => '<p>Isi lengkap berita PPG.</p>',
                'image' => ['thumbnail' => 'https://cms.kemenag.go.id/kecil.jpg', 'full' => $imageUrl],
            ]]),
            'cms.kemenag.go.id/*' => Http::response($photo, 200, ['Content-Type' => 'image/jpeg']),
        ]);
        $this->fakeSources(); // didaftarkan sesudahnya: tiruan di atas yang dipakai lebih dulu

        $this->importKemenag([self::URL_A])->assertSessionHas('success');

        $post = Post::sole();
        $isCover = str_starts_with($post->featured_image, \App\Services\News\NewsImages::COVER_PREFIX);
        $this->assertSame($used, ! $isCover);
        Storage::disk('public')->assertExists($post->featured_image);
        if ($used) {
            $this->assertSame($photo, Storage::disk('public')->get($post->featured_image)); // disimpan di situs sendiri
        }

        $post->update(['is_published' => true, 'published_at' => now()]);
        $page = $this->get(route('posts.show', $post->slug))->assertOk();
        $used ? $page->assertSee('Foto: Kementerian Agama RI') : $page->assertDontSee('Foto: Kementerian Agama RI');
    }

    public static function governmentPhotos(): array
    {
        return [
            'foto berita' => ['https://cms.kemenag.go.id/storage/posts/ppg.jpg', 800, true],
            'logo situs' => ['https://cms.kemenag.go.id/images/logo-kemenag.jpg', 800, false],
            'gambar kecil' => ['https://cms.kemenag.go.id/storage/posts/ikon.jpg', 120, false],
        ];
    }

    public function test_foundation_school_news_is_paraphrased_with_photo_and_canonical(): void
    {
        $this->fakeSources(aiReply: json_encode([
            'judul' => 'Siswa SMK YASMU Belajar Produksi di PT Yakult Indonesia',
            'ringkasan' => 'Siswa kelas XI berkunjung ke PT Yakult.',
            'meta_judul' => 'Kunjungan Industri SMK YASMU ke PT Yakult',
            'meta_deskripsi' => 'Siswa SMK YASMU melihat proses produksi PT Yakult.',
            'bagian' => [['subjudul' => '', 'paragraf' => ['Siswa kelas XI SMK YASMU berkunjung ke PT Yakult di Mojokerto.']]],
        ]));

        $this->post('http://yasmumanyar.or.id/admin/ambil-berita', [
            'source' => 'smk-yasmu', 'urls' => [self::SMK_URL], 'category_id' => $this->category->id,
        ])->assertSessionHas('success');

        $post = Post::sole();
        $this->assertSame('Siswa SMK YASMU Belajar Produksi di PT Yakult Indonesia', $post->title);
        $this->assertStringContainsString('<p>Siswa kelas XI SMK YASMU berkunjung', $post->content);
        // Foto lain di dalam berita asli tetap ikut; foto utama diunduh dan tidak diulang di isi.
        $this->assertStringContainsString('<figure><img src="https://smkyasmu.sch.id/uploads/berita/yakult-2.jpg"', $post->content);
        $this->assertStringNotContainsString('<img src="'.self::SMK_IMAGE.'"', $post->content);
        $this->assertFalse($post->is_noindex);
        $this->assertTrue($post->canonical_to_source);
        $this->assertSame('SMK YASMU Gresik', $post->source_name);
        Storage::disk('public')->assertExists($post->featured_image);

        // Gaya parafrase ringan untuk lembaga sendiri, dengan judul asli dari halaman berita.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sumopod')
            && str_contains($r['messages'][0]['content'], 'sekolah milik yayasan sendiri')
            && str_contains($r['messages'][1]['content'], 'Judul asli: Siswa SMK YASMU Kunjungi PT Yakult Indonesia')
            && str_contains($r['messages'][1]['content'], 'kunjungan industri ke PT Yakult'));

        $post->update(['is_published' => true, 'published_at' => now()->subHour()]);
        $this->get(route('posts.show', $post->slug))->assertOk()
            ->assertSee('<link rel="canonical" href="'.self::SMK_URL.'">', false)
            ->assertDontSee('name="robots"', false);
    }

    public function test_foundation_school_news_is_copied_as_is_without_api_key(): void
    {
        config(['services.sumopod.key' => null]);
        $this->fakeSources();

        $this->post('http://yasmumanyar.or.id/admin/ambil-berita', [
            'source' => 'smk-yasmu', 'urls' => [self::SMK_URL], 'category_id' => $this->category->id,
        ])->assertSessionHas('success');

        $post = Post::sole();
        $this->assertSame('Siswa SMK YASMU Kunjungi PT Yakult Indonesia', $post->title);
        $this->assertStringContainsString('<p>Siswa kelas XI melakukan kunjungan industri', $post->content);
        $this->assertStringContainsString('<h2>Kegiatan</h2>', $post->content);
        $this->assertStringContainsString('<img src="'.self::SMK_IMAGE.'"', $post->content);
        $this->assertStringNotContainsString('onclick', $post->content);
        $this->assertStringNotContainsString('<script', $post->content);
        $this->assertStringNotContainsString('Menu Navigasi', $post->content);
        $this->assertTrue($post->canonical_to_source);
        Storage::disk('public')->assertExists($post->featured_image);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sumopod'));
    }

    public function test_without_api_key_draft_uses_feed_summary(): void
    {
        config(['services.sumopod.key' => null]);
        $this->fakeSources();

        $this->importKemenag([self::URL_A]);

        $post = Post::sole();
        $this->assertSame('Pendaftaran PPG Madrasah Dibuka', $post->title);
        $this->assertStringContainsString('Ringkasan PPG dari RSS', $post->content);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sumopod'));
    }

    public function test_already_imported_news_is_skipped_before_calling_ai(): void
    {
        $this->fakeSources();
        $this->importedPost(self::URL_A);

        $this->importKemenag([self::URL_A])->assertSessionHas('error');

        $this->assertSame(1, Post::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sumopod'));
    }

    public function test_ai_failure_is_reported_and_saves_nothing(): void
    {
        $this->fakeSources(aiStatus: 402, aiReply: json_encode(['error' => ['message' => 'Saldo AI habis']]));

        $this->importKemenag([self::URL_A])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Saldo AI habis'));

        $this->assertSame(0, Post::count());
    }

    public function test_links_outside_the_feed_are_ignored(): void
    {
        $this->fakeSources();

        $this->importKemenag(['https://contoh.test/berita-palsu', 'https://kemenag.go.id/nasional/tidak-ada-di-rss-zz9zz']);

        $this->assertSame(0, Post::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sumopod'));
    }

    public function test_too_many_selected_news_are_rejected(): void
    {
        Http::fake();

        $this->importKemenag(array_fill(0, 6, self::URL_A))->assertSessionHasErrors('urls');

        Http::assertNothingSent();
    }

    public function test_public_page_shows_source_and_noindex(): void
    {
        $post = $this->importedPost(self::URL_A, ['is_published' => true, 'published_at' => now()->subHour()]);

        $this->get(route('posts.show', $post->slug))->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('Kementerian Agama RI')
            ->assertSee(self::URL_A);

        $post->update(['is_noindex' => false]);
        $this->get(route('posts.show', $post->slug))->assertOk()->assertDontSee('name="robots"', false);
    }

    public function test_admin_edit_toggles_noindex_but_cannot_change_source(): void
    {
        $post = $this->importedPost(self::URL_A);

        $this->get(route('admin.admin-posts.edit', $post))->assertOk()->assertSee('Teks asli berita');

        $this->put(route('admin.admin-posts.update', $post), [
            'title' => 'Judul Baru', 'content' => '<p>Isi baru</p>', 'category_id' => $this->category->id,
            'source_url' => 'https://contoh.test/palsu', 'canonical_to_source' => '1', 'is_published' => '1',
        ])->assertRedirect(route('admin.admin-posts.index'));

        $post->refresh();
        $this->assertFalse($post->is_noindex);
        $this->assertFalse($post->canonical_to_source);
        $this->assertTrue($post->is_published);
        $this->assertSame(self::URL_A, $post->source_url);
    }

    private function importKemenag(array $urls)
    {
        return $this->post(route('admin.news-import.store'), [
            'source' => 'kemenag', 'urls' => $urls, 'category_id' => $this->category->id,
        ]);
    }

    private function fakeSources(int $aiStatus = 200, ?string $aiReply = null): void
    {
        $rss = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Kemenag</title>'
            .'<item><title><![CDATA[Pendaftaran PPG Madrasah Dibuka]]></title><link>'.self::URL_A.'</link>'
            .'<description><![CDATA[<p>Ringkasan PPG dari RSS &amp; lainnya.</p>]]></description><pubDate>Tue, 22 Dec 2026 01:15:00 +0700</pubDate></item>'
            .'<item><title><![CDATA[Esensi Kepengasuhan Ibu]]></title><link>'.self::URL_B.'</link>'
            .'<description><![CDATA[Renungan tentang ibu.]]></description><pubDate>Mon, 21 Dec 2026 10:00:00 +0700</pubDate></item>'
            .'</channel></rss>';

        $smkList = '<html><body><nav><a href="/berita">Berita</a></nav>'
            .'<a href="'.self::SMK_URL.'"><img src="x.jpg"></a>'
            .'<a href="'.self::SMK_URL.'">Siswa SMK YASMU Kunjungi PT Yakult Indonesia</a>'
            .'<a href="'.self::SMK_URL.'">Baca selengkapnya</a></body></html>';

        $smkArticle = '<html><head><title>Siswa SMK YASMU Kunjungi PT Yakult Indonesia — SMK YASMU Gresik</title>'
            .'<meta property="og:image" content="'.self::SMK_IMAGE.'"></head><body>'
            .'<header><p>Menu Navigasi Profil Sejarah Sambutan Guru dan Tendik Berita Terkini Jurusan</p></header>'
            .'<article><div class="isi"><p onclick="x()">Siswa kelas XI melakukan kunjungan industri ke PT Yakult Indonesia di Mojokerto pada Senin pagi.</p>'
            .'<h2>Kegiatan</h2><p>Mereka melihat proses produksi dan pengemasan secara langsung bersama pembimbing pabrik.</p>'
            .'<figure><img src="/uploads/berita/yakult.jpg" alt="Kunjungan"></figure><p><img src="/uploads/berita/yakult-2.jpg" alt="Foto bersama"></p>'
            .'<script>alert(1)</script></div></article></body></html>';

        $aiBody = $aiStatus === 200
            ? ['choices' => [['message' => ['role' => 'assistant', 'content' => "```json\n".($aiReply ?? '{}')."\n```"], 'finish_reason' => 'stop']]]
            : json_decode($aiReply, true);

        ob_start();
        imagejpeg(imagecreatetruecolor(4, 4));
        $jpeg = ob_get_clean();

        Http::fake([
            'kemenag.go.id/rss' => Http::response($rss, 200, ['Content-Type' => 'application/rss+xml']),
            'kemenag.go.id/api/articles/ab12c' => Http::response(['data' => ['content' => '<p>Isi lengkap berita PPG.</p><p>Paragraf kedua.</p>']]),
            'kemenag.go.id/api/articles/*' => Http::response(['message' => 'Post not found.'], 404),
            'kemenag.go.id/*' => Http::response('<html><body></body></html>'),
            'smkyasmu.sch.id/berita' => Http::response($smkList),
            'smkyasmu.sch.id/uploads/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
            self::SMK_URL => Http::response($smkArticle),
            'ai.sumopod.com/*' => Http::response($aiBody, $aiStatus),
        ]);
    }

    private function importedPost(string $url, array $attributes = []): Post
    {
        return Post::create($attributes + [
            'title' => 'Berita Impor', 'slug' => 'berita-impor-'.substr(md5($url), 0, 6),
            'content' => '<p>Isi</p>', 'category_id' => $this->category->id, 'user_id' => $this->admin->id,
            'is_noindex' => true, 'source_name' => 'Kementerian Agama RI', 'source_url' => $url,
            'source_excerpt' => 'Teks asli berita',
        ]);
    }
}
