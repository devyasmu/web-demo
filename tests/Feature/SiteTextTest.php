<?php

namespace Tests\Feature;

use App\Helpers\SiteText;
use App\Models\SiteSetting;
use App\Models\Statistic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jalankan dengan SQLite in-memory:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=SiteTextTest
 */
class SiteTextTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/', '/tentang-kami', '/vision-mission', '/posts', '/announcements', '/galleries',
        '/programs', '/downloads', '/testimonials', '/faqs', '/contacts'];

    public function test_public_pages_use_neutral_default_texts(): void
    {
        SiteSetting::create(['site_name' => 'MTs Uji', 'site_description' => 'Deskripsi.']);

        foreach (self::PAGES as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/yayasan|web demo|demo pulse|webdemo\.test/i', $html, $page);
        }
    }

    public function test_every_text_can_be_edited_and_reset(): void
    {
        SiteSetting::create(['site_name' => 'MTs Uji']);
        $this->put('/admin/site-texts', ['texts' => ['vision' => 'Tamu']])->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->get('/admin/site-texts')->assertOk()->assertSee('Simpan Semua');

        $this->put('/admin/site-texts', ['texts' => [
            'vision' => 'Visi <b>baru</b>',
            'mission' => "Misi satu | Keterangan satu\r\n\r\nMisi dua",
            'values' => str_replace("\n", "\r\n", SiteText::fields()['values'][1]),
            'posts_intro' => 'Pembuka baru',
            'statistics_title' => 'Prestasi kami',
            'tidak_dikenal' => 'x',
        ]])->assertRedirect('/admin/site-texts')->assertSessionHas('success');

        // Teks yang sama dengan bawaan dan kunci tak dikenal tidak disimpan.
        $this->assertEqualsCanonicalizing(['vision', 'mission', 'posts_intro', 'statistics_title'], array_keys(SiteSetting::first()->texts));

        $this->get('/vision-mission')->assertSee('Visi <b>baru</b>')->assertSee('Misi satu')->assertSee('Keterangan satu')
            ->assertSee('Misi dua')->assertSee('Kejujuran')->assertDontSee('Membina akhlak mulia');
        $this->get('/tentang-kami')->assertSee('Visi <b>baru</b>')->assertSee('Misi dua');
        $this->get('/posts')->assertSee('Pembuka baru');
        // Bagian statistik hanya tampil jika ada datanya.
        $this->get('/')->assertDontSee('Prestasi kami');
        Statistic::create(['title' => 'Siswa', 'value' => '120', 'is_active' => true]);
        $this->get('/')->assertSee('Prestasi kami')->assertDontSee('Sekilas dalam angka.');

        $this->put('/admin/site-texts', ['texts' => ['posts_intro' => str_repeat('x', 151)]])->assertSessionHasErrors('texts.posts_intro');
        $this->put('/admin/site-texts', ['texts' => ['vision' => ['x']]])->assertSessionHasErrors('texts.vision');

        $this->put('/admin/site-texts', ['texts' => ['vision' => '']]);
        $this->assertNull(SiteSetting::first()->texts);
        $this->get('/')->assertSee('Sekilas dalam angka.');
    }
}
