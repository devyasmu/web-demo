<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Jalankan dengan SQLite in-memory:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=AdminSidebarTest
 */
class AdminSidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_menu_is_listed_and_opens_its_own_group(): void
    {
        Http::fake(); // halaman Pembaruan menghubungi GitHub
        SiteSetting::create(['site_name' => 'Sekolah Uji']);
        $this->actingAs(User::factory()->create());

        $html = $this->get('/admin')->assertOk()->getContent();
        $this->assertSame(0, preg_match_all('/<details class="sidebar-group"[^>]* open/', $html));

        $pages = collect(Route::getRoutes())->map->getName()
            ->filter(fn ($name) => $name === 'admin.guide' || preg_match('/^admin\..+\.index$/', (string) $name));
        $this->assertGreaterThan(20, $pages->count());

        foreach ($pages as $name) {
            $response = $this->get(route($name));
            $this->assertSame(200, $response->status(), $name . ': ' . $response->exception?->getMessage());
            $html = $response->getContent();
            $this->assertSame(1, preg_match_all('/<details class="sidebar-group"[^>]* open/', $html), $name);
            $this->assertSame(1, preg_match('/<a class="nav-link active" href="([^"]+)"\s+aria-current="page"/', $html, $match), $name);
            $this->assertSame(route($name), $match[1]);
        }
    }
}
