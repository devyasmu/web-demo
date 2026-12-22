<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\NewsSource;
use App\Models\Post;
use App\Models\User;
use App\Services\News\NewsSources;
use App\Services\News\SafeFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Jalankan dengan SQLite in-memory:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=NewsSourceTest
 */
class NewsSourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Cache::flush();
        config(['services.sumopod.key' => null, 'news.enabled' => null]);
        SafeFetcher::resolveUsing(fn () => ['93.184.216.34']);
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        SafeFetcher::resolveUsing(null);
        parent::tearDown();
    }

    /**
     * @dataProvider unsafeUrls
     */
    public function test_internal_and_odd_addresses_are_refused(string $url): void
    {
        $this->expectException(RuntimeException::class);
        app(SafeFetcher::class)->check($url);
    }

    public static function unsafeUrls(): array
    {
        return [
            'localhost' => ['http://localhost/berita'],
            'loopback' => ['http://127.0.0.1/'],
            'jaringan lokal' => ['http://10.0.0.5/feed'],
            'router rumah' => ['http://192.168.1.1/'],
            'metadata cloud' => ['http://169.254.169.254/latest/meta-data/'],
            'cgnat' => ['http://100.64.0.1/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'ipv4 dalam ipv6' => ['http://[::ffff:127.0.0.1]/'],
            'file lokal' => ['file:///etc/passwd'],
            'ftp' => ['ftp://contoh.go.id/'],
            'kredensial' => ['https://admin:rahasia@contoh.go.id/'],
            'port lain' => ['https://contoh.go.id:8080/'],
            'domain .local' => ['http://printer.local/'],
        ];
    }

    public function test_domain_pointing_to_private_ip_is_refused(): void
    {
        SafeFetcher::resolveUsing(fn () => ['192.168.10.20']);
        Http::fake();

        $this->post(route('admin.news-sources.check'), ['url' => 'https://jebakan.contoh.id/berita'])
            ->assertRedirect(route('admin.news-sources.index'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'internal'));

        Http::assertNothingSent();
    }

    public function test_rss_site_is_detected_previewed_and_saved(): void
    {
        $this->fakeRssSite();

        $this->post(route('admin.news-sources.check'), ['url' => 'https://dinas.contoh.go.id/'])
            ->assertOk()
            ->assertSee('Sumber dikenali')
            ->assertSee('RSS')
            ->assertSee('Rapat Koordinasi Kepala Sekolah')
            ->assertSee('Dinas Pendidikan Contoh');

        // Pola link dari browser diabaikan: hanya hasil deteksi yang disimpan.
        $this->post(route('admin.news-sources.store'), [
            'token' => session('news_source_detect.token'),
            'name' => 'Dinas Pendidikan Contoh <b>',
            'scope' => 'Kab. Contoh · SMP',
            'mode' => 'rewrite',
            'confirm' => '1',
            'link_pattern' => '~.*~',
            'list_url' => 'http://127.0.0.1/',
        ])->assertRedirect(route('admin.news-sources.index'))->assertSessionHas('success');

        $source = NewsSource::sole();
        $this->assertSame('situs-dinas-contoh-go-id', $source->key);
        $this->assertSame('Dinas Pendidikan Contoh', trim($source->name));
        $this->assertSame('rss', $source->list_type);
        $this->assertSame('https://dinas.contoh.go.id/feed', $source->list_url);
        $this->assertSame('~^https?://(www\.)?dinas\.contoh\.go\.id/.+$~i', $source->link_pattern);
        $this->assertTrue($source->permission_confirmed);

        // Langsung bisa dipakai di Ambil Berita.
        $category = Category::create(['name' => 'Berita', 'slug' => 'berita']);
        $this->get(route('admin.news-import.index', ['sumber' => $source->key]))->assertOk()
            ->assertSee('Rapat Koordinasi Kepala Sekolah');

        $this->post(route('admin.news-import.store'), [
            'source' => $source->key, 'urls' => ['https://dinas.contoh.go.id/berita/rapat-koordinasi-kepala-sekolah'], 'category_id' => $category->id,
        ])->assertSessionHas('success');
        $this->assertSame('Dinas Pendidikan Contoh', trim(Post::sole()->source_name));
        $this->assertTrue(Post::sole()->is_noindex);
    }

    public function test_html_site_gets_a_link_pattern(): void
    {
        $list = '<html><head><title>Kabar - SMP Contoh</title></head><body>'
            .'<nav><a href="/profil">Profil</a><a href="/kontak">Kontak</a><a href="/tentang-kami-dan-visi-misi">Visi</a></nav>';
        foreach (['siswa-juara-lomba-sains', 'guru-ikuti-pelatihan-kurikulum', 'peringatan-hari-guru-nasional', 'kunjungan-ke-museum-kota', 'pentas-seni-akhir-semester'] as $i => $slug) {
            $list .= '<a href="https://smp.contoh.sch.id/kabar/'.(100 + $i).'/'.$slug.'">'.ucfirst(str_replace('-', ' ', $slug)).' di sekolah</a>';
        }
        $list .= '</body></html>';
        $article = '<html><body><article><p>'.str_repeat('Siswa SMP Contoh meraih juara pertama lomba sains tingkat kabupaten pekan lalu. ', 8).'</p></article></body></html>';

        Http::fake([
            'smp.contoh.sch.id/robots.txt' => Http::response('User-agent: *'."\n".'Disallow: /admin', 200),
            'smp.contoh.sch.id/kabar' => Http::response($list),
            'smp.contoh.sch.id/kabar/*' => Http::response($article),
            'smp.contoh.sch.id/*' => Http::response('tidak ada', 404),
        ]);

        $this->post(route('admin.news-sources.check'), ['url' => 'smp.contoh.sch.id/kabar'])
            ->assertOk()->assertSee('Halaman berita (pola link otomatis)')->assertSee('Siswa juara lomba sains di sekolah');

        $this->post(route('admin.news-sources.store'), [
            'token' => session('news_source_detect.token'), 'name' => 'SMP Contoh', 'mode' => 'copy', 'confirm' => '1',
        ])->assertSessionHas('success');

        $source = NewsSource::sole();
        $this->assertSame('html', $source->list_type);
        $this->assertSame('~^https?://(www\.)?smp\.contoh\.sch\.id/kabar/\d+/[^/?#\s]+/?$~i', $source->link_pattern);
        $this->assertSame('copy', $source->mode);
        $this->assertSame(1, preg_match($source->link_pattern, 'https://smp.contoh.sch.id/kabar/7/judul-berita-baru'));
        $this->assertSame(0, preg_match($source->link_pattern, 'https://lain.contoh.id/kabar/7/judul-berita-baru'));
    }

    public function test_sites_that_refuse_bots_or_need_javascript_are_rejected(): void
    {
        Http::fake([
            'tolak.contoh.go.id/robots.txt' => Http::response('', 404),
            'tolak.contoh.go.id/*' => Http::response('Forbidden', 403),
            'robot.contoh.go.id/robots.txt' => Http::response("User-agent: *\nDisallow: /", 200),
            'js.contoh.go.id/robots.txt' => Http::response('', 404),
            'js.contoh.go.id/feed' => Http::response($this->feed('js.contoh.go.id')),
            'js.contoh.go.id/berita/*' => Http::response('<html><body><div id="app"></div></body></html>'),
            'js.contoh.go.id/*' => Http::response('<html><head><link rel="alternate" type="application/rss+xml" href="/feed"></head><body></body></html>'),
        ]);

        $this->post(route('admin.news-sources.check'), ['url' => 'https://tolak.contoh.go.id/berita'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'HTTP 403'));
        $this->post(route('admin.news-sources.check'), ['url' => 'https://robot.contoh.go.id/berita'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'robots.txt'));
        $this->post(route('admin.news-sources.check'), ['url' => 'https://js.contoh.go.id/'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'JavaScript'));

        $this->assertSame(0, NewsSource::count());
    }

    public function test_save_requires_confirmation_and_a_valid_preview(): void
    {
        $this->fakeRssSite();
        $this->post(route('admin.news-sources.check'), ['url' => 'https://dinas.contoh.go.id/'])->assertOk();

        $this->post(route('admin.news-sources.store'), [
            'token' => session('news_source_detect.token'), 'name' => 'Dinas', 'mode' => 'rewrite',
        ])->assertSessionHasErrors('confirm');

        $this->post(route('admin.news-sources.store'), [
            'token' => 'token-palsu', 'name' => 'Dinas', 'mode' => 'rewrite', 'confirm' => '1',
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'kedaluwarsa'));

        $this->assertSame(0, NewsSource::count());
    }

    public function test_sources_can_be_switched_off_per_site_and_custom_ones_deleted(): void
    {
        $sources = app(NewsSources::class);

        $this->post(route('admin.news-sources.toggle', 'kemendikdasmen'))->assertSessionHas('success');
        $this->assertArrayNotHasKey('kemendikdasmen', $sources->enabled('min3lamongan.sch.id'));
        $this->get(route('admin.news-sources.index'))->assertOk()->assertSee('Nonaktif');

        $this->post(route('admin.news-sources.toggle', 'kemendikdasmen'));
        $this->assertArrayHasKey('kemendikdasmen', $sources->enabled('min3lamongan.sch.id'));

        // Sumber lembaga yayasan tidak bisa diaktifkan dari situs lain.
        $this->post('http://min3lamongan.sch.id/admin/sumber-berita/smk-yasmu/aktif')->assertNotFound();

        $custom = NewsSource::create([
            'key' => 'situs-contoh', 'name' => 'Contoh', 'mode' => 'rewrite', 'list_type' => 'rss',
            'list_url' => 'https://contoh.go.id/feed', 'link_pattern' => '~^https?://(www\.)?contoh\.go\.id/.+$~i',
        ]);
        $this->assertArrayHasKey('situs-contoh', $sources->enabled());

        $builtinRow = NewsSource::where('key', 'kemendikdasmen')->sole();
        $this->delete(route('admin.news-sources.destroy', $builtinRow))->assertNotFound();
        $this->delete(route('admin.news-sources.destroy', $custom))->assertSessionHas('success');
        $this->assertArrayNotHasKey('situs-contoh', $sources->enabled());
    }

    public function test_duplicate_source_is_refused(): void
    {
        $this->fakeRssSite();
        NewsSource::create([
            'key' => 'situs-dinas', 'name' => 'Dinas Lama', 'mode' => 'rewrite', 'list_type' => 'rss',
            'list_url' => 'https://dinas.contoh.go.id/feed', 'link_pattern' => '~^https?://(www\.)?dinas\.contoh\.go\.id/.+$~i',
        ]);

        $this->post(route('admin.news-sources.check'), ['url' => 'https://dinas.contoh.go.id/'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah ada'));
    }

    public function test_guests_cannot_reach_the_menu(): void
    {
        auth()->logout();

        $this->get(route('admin.news-sources.index'))->assertNotFound();
        $this->post(route('admin.news-sources.check'), ['url' => 'https://contoh.go.id'])->assertNotFound();
    }

    private function fakeRssSite(): void
    {
        $home = '<html><head><meta property="og:site_name" content="Dinas Pendidikan Contoh">'
            .'<link rel="alternate" type="application/rss+xml" title="Komentar" href="/comments/feed">'
            .'<link rel="alternate" type="application/rss+xml" title="Berita" href="/feed"></head><body></body></html>';
        $article = '<html><body><article><p>'.str_repeat('Dinas Pendidikan Contoh menggelar rapat koordinasi kepala sekolah SMP se-kabupaten di aula dinas. ', 6).'</p></article></body></html>';

        Http::fake([
            'dinas.contoh.go.id/robots.txt' => Http::response("User-agent: *\nDisallow: /wp-admin/", 200),
            'dinas.contoh.go.id/feed' => Http::response($this->feed('dinas.contoh.go.id'), 200, ['Content-Type' => 'application/rss+xml']),
            'dinas.contoh.go.id/berita/*' => Http::response($article),
            'dinas.contoh.go.id/' => Http::response($home),
            'dinas.contoh.go.id/*' => Http::response('', 404),
        ]);
    }

    private function feed(string $host): string
    {
        $items = '';
        foreach (['Rapat Koordinasi Kepala Sekolah', 'Pelatihan Guru Penggerak', 'Lomba Literasi Siswa SMP', 'Penerimaan Murid Baru'] as $title) {
            $slug = \Illuminate\Support\Str::slug($title);
            $items .= "<item><title>{$title}</title><link>https://{$host}/berita/{$slug}</link><description>Ringkasan {$title}.</description><pubDate>Mon, 21 Dec 2026 08:00:00 +0700</pubDate></item>";
        }

        return '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title>'.$items.'</channel></rss>';
    }
}
