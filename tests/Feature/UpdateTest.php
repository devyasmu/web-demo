<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Jalankan dengan SQLite in-memory:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=UpdateTest
 *
 * Pembaruan selalu dijalankan di folder sementara, bukan di folder proyek.
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const NEW = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private string $site;

    private array $release = [
        'artisan' => 'artisan',
        'composer.json' => '{}',
        'composer.lock' => '{"packages":[{"name":"a/b","version":"1.0"}]}',
        'public/index.php' => '<?php // baru',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['update.enabled' => true]);

        $this->site = sys_get_temp_dir() . '/update-test-' . uniqid();
        foreach ([
            '.env' => 'RAHASIA',
            '.htaccess' => 'milik hosting',
            '.git/HEAD' => "ref: refs/heads/main\n",
            '.git/refs/heads/main' => self::OLD . "\n",
            'bootstrap/cache/.gitignore' => '*',
            'storage/app/public/foto.jpg' => 'foto',
            'composer.json' => '{}',
            'composer.lock' => $this->release['composer.lock'],
            'public/index.php' => '<?php // lama',
        ] as $path => $content) {
            $this->writeFile($path, $content);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->site);
        parent::tearDown();
    }

    public function test_update_replaces_code_but_keeps_site_data(): void
    {
        $service = $this->service([
            'app/Baru.php' => '<?php class Baru {}',
            '.env' => 'ditimpa', '.htaccess' => 'ditimpa', 'storage/app/public/foto.jpg' => 'ditimpa',
        ]);

        $this->assertSame(self::OLD, $service->currentVersion());
        $service->update();

        $this->assertSame(self::NEW, $service->currentVersion());
        $this->assertSame('<?php // baru', $this->readFile('public/index.php'));
        $this->assertFileExists("$this->site/app/Baru.php");
        $this->assertSame('RAHASIA', $this->readFile('.env'));
        $this->assertSame('milik hosting', $this->readFile('.htaccess'));
        $this->assertSame('foto', $this->readFile('storage/app/public/foto.jpg'));
        $this->assertDirectoryDoesNotExist("$this->site/storage/app/updates/tmp");

        // Pembaruan manual lewat git sesudahnya menjadi versi terpasang.
        $this->writeFile('.git/refs/heads/main', str_repeat('c', 40));
        $this->assertSame(str_repeat('c', 40), $service->currentVersion());
    }

    public function test_files_dropped_from_the_release_are_removed_but_site_files_stay(): void
    {
        $this->writeFile('storage/app/updates/state.json', json_encode([
            'sha' => self::OLD, 'git_head' => self::OLD, 'files' => ['app/Usang.php', '.env'],
        ]));
        $this->writeFile('app/Usang.php', '<?php');
        $this->writeFile('public/buatan-admin.html', 'x');

        $this->service()->update();

        $this->assertFileDoesNotExist("$this->site/app/Usang.php");
        $this->assertFileExists("$this->site/public/buatan-admin.html");
        $this->assertFileExists("$this->site/.env");
    }

    public function test_failed_migration_restores_previous_files(): void
    {
        $service = $this->service(['app/Baru.php' => '<?php class Baru {}'], failing: true);

        $this->assertUpdateFails($service, 'sudah dikembalikan');
        $this->assertFileDoesNotExist("$this->site/app/Baru.php");
    }

    public function test_release_with_changed_dependencies_is_rejected(): void
    {
        $this->assertUpdateFails(
            $this->service(['composer.lock' => '{"packages":[{"name":"a/b","version":"2.0"}]}']),
            'composer'
        );
    }

    public function test_release_with_php_syntax_error_is_rejected(): void
    {
        $this->assertUpdateFails($this->service(['app/Rusak.php' => '<?php class {']), 'app/Rusak.php');
    }

    public function test_corrupt_download_and_disabled_updates_are_rejected(): void
    {
        $service = $this->service();
        config(['update.enabled' => false]);
        $this->assertUpdateFails($service, 'dinonaktifkan');

        config(['update.enabled' => true]);
        unset($this->release['artisan']);
        $this->assertUpdateFails($this->service(), 'tidak lengkap');
    }

    public function test_page_is_hidden_from_guests_and_shows_update_to_admin(): void
    {
        $this->app->instance(UpdateService::class, $this->service());

        $this->get('/admin/pembaruan')->assertNotFound();
        $this->post('/admin/pembaruan')->assertNotFound();
        $this->assertSame('<?php // lama', $this->readFile('public/index.php'));

        $this->actingAs(User::factory()->create());
        $this->get('/admin/pembaruan')->assertOk()
            ->assertSee('Versi baru tersedia')->assertSee('Perubahan baru')->assertDontSee('Perubahan lama');

        $this->post('/admin/pembaruan')->assertRedirect('/admin/pembaruan')->assertSessionHas('success');
        $this->get('/admin/pembaruan')->assertOk()->assertSee('sudah versi terbaru');
        $this->get('/admin/panduan')->assertOk()->assertSee('Pembaruan website');
    }

    public function test_page_still_opens_when_github_is_unreachable(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->app->instance(UpdateService::class, new UpdateService($this->site));

        $this->actingAs(User::factory()->create())->get('/admin/pembaruan')
            ->assertOk()->assertSee('Tidak bisa menghubungi GitHub')->assertDontSee('Perbarui Sekarang');
    }

    public function test_sidebar_badge_shows_pending_updates_until_installed(): void
    {
        $service = $this->service();
        $this->app->instance(UpdateService::class, $service);

        $this->assertSame(1, $service->pendingCount());
        $this->actingAs(User::factory()->create())->get('/admin/panduan')->assertOk()
            ->assertSeeInOrder(['Pembaruan', 'data-update-badge>1<'], false);

        $service->update();
        $this->assertSame(0, $service->pendingCount());

        config(['update.enabled' => false]);
        $this->writeFile('.git/refs/heads/main', self::OLD);
        $this->assertSame(0, $service->pendingCount());
    }

    public function test_admin_pages_do_not_wait_for_github_and_badge_updates_from_status(): void
    {
        $service = $this->service();
        $this->app->instance(UpdateService::class, $service);
        Http::assertNothingSent();

        // Halaman admin hanya membaca cache: belum ada data, belum ada badge.
        $this->actingAs(User::factory()->create())->get('/admin/panduan')->assertOk()
            ->assertSee('ms-1 d-none" data-update-badge>0<', false)
            ->assertSee('admin\/pembaruan\/status', false);
        Http::assertNothingSent();

        // Browser menanyakan status: badge muncul tanpa membuka menu Pembaruan.
        $this->getJson(route('admin.update.status'))->assertOk()->assertExactJson(['pending' => 1]);
        $this->get('/admin/panduan')->assertSee('ms-1 " data-update-badge>1<', false);

        auth()->logout();
        $this->get(route('admin.update.status'))->assertNotFound();
    }

    public function test_badge_does_not_retry_github_on_every_page(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response('', 500)]);
        $service = new UpdateService($this->site);

        $this->assertSame(0, $service->pendingCount());
        $this->assertSame(0, $service->pendingCount());
        Http::assertSentCount(1);
    }

    public function test_command_installs_update_once(): void
    {
        $this->app->instance(UpdateService::class, $this->service());

        $this->artisan('site:update')->expectsOutputToContain('berhasil diperbarui')->assertSuccessful();
        $this->assertSame('<?php // baru', $this->readFile('public/index.php'));
        $this->artisan('site:update')->expectsOutputToContain('sudah versi terbaru')->assertSuccessful();
    }

    public function test_command_reports_failure(): void
    {
        $this->app->instance(UpdateService::class, $this->service(failing: true));

        $this->artisan('site:update')->expectsOutputToContain('sudah dikembalikan')->assertFailed();
        $this->assertSame('<?php // lama', $this->readFile('public/index.php'));
    }

    private function assertUpdateFails(UpdateService $service, string $message): void
    {
        try {
            $service->update();
            $this->fail('Pembaruan seharusnya gagal.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame('<?php // lama', $this->readFile('public/index.php'));
        $this->assertSame(self::OLD, $service->currentVersion());
    }

    private function service(array $files = [], bool $failing = false): UpdateService
    {
        $zipPath = "$this->site/release-test.zip";
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files + $this->release as $path => $content) {
            $zip->addFromString("web-demo/$path", $content);
        }
        $zip->close();

        $entry = fn ($sha, $title) => "<entry><id>tag:github.com,2008:Grit::Commit/$sha</id><title> $title </title><updated>2026-12-01T00:00:00Z</updated></entry>";
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'codeload.github.com/*' => Http::response(file_get_contents($zipPath)),
            'github.com/*' => Http::response('<feed xmlns="http://www.w3.org/2005/Atom">'
                . $entry(self::NEW, 'Perubahan baru') . $entry(self::OLD, 'Perubahan lama') . '</feed>'),
        ]);

        return new class($this->site, $failing) extends UpdateService
        {
            public function __construct(string $path, private bool $failing)
            {
                parent::__construct($path);
            }

            protected function finalize(): void
            {
                if ($this->failing) {
                    throw new RuntimeException('migrasi gagal');
                }
            }

            protected function clearCaches(): void
            {
            }
        };
    }

    private function writeFile(string $path, string $content): void
    {
        File::ensureDirectoryExists(dirname("$this->site/$path"));
        file_put_contents("$this->site/$path", $content);
    }

    private function readFile(string $path): string
    {
        return file_get_contents("$this->site/$path");
    }
}
