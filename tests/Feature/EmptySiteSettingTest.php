<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Instalasi baru yang belum di-seed (tabel site_settings kosong).
 *
 * Jalankan dengan SQLite in-memory:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=EmptySiteSettingTest
 */
class EmptySiteSettingTest extends TestCase
{
    use RefreshDatabase;

    /** @dataProvider publicPages */
    public function test_public_page_works_without_site_settings(string $page): void
    {
        $this->assertSame(0, SiteSetting::count());

        $this->get($page)->assertOk();

        $this->assertLessThanOrEqual(1, SiteSetting::count());
    }

    public static function publicPages(): array
    {
        $pages = ['/', '/tentang-kami', '/vision-mission', '/posts', '/announcements', '/galleries',
            '/programs', '/downloads', '/testimonials', '/faqs', '/contacts', '/masuk-admin'];

        return array_combine($pages, array_map(fn ($page) => [$page], $pages));
    }

    public function test_admin_can_fill_settings_from_an_empty_table(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/site-settings')->assertOk();
        $this->put('/admin/site-settings/' . SiteSetting::firstOrFail()->id, ['site_name' => 'MI Uji'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['MI Uji'], SiteSetting::pluck('site_name')->all());
        $this->get('/programs')->assertOk()->assertSee('MI Uji');
    }

    public function test_admin_can_save_texts_from_an_empty_table(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put('/admin/site-texts', ['texts' => ['posts_intro' => 'Pembuka baru']])
            ->assertRedirect('/admin/site-texts');

        $this->assertSame(['posts_intro' => 'Pembuka baru'], SiteSetting::firstOrFail()->texts);
    }
}
