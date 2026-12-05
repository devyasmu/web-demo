<?php

namespace Tests\Feature;

use App\Models\InstitutionContact;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jalankan dengan SQLite in-memory:
 *   DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=WhatsappFloatTest
 */
class WhatsappFloatTest extends TestCase
{
    use RefreshDatabase;

    public function test_button_follows_available_numbers(): void
    {
        $settings = SiteSetting::create(['site_name' => 'Sekolah Uji']);

        // Tanpa nomor sama sekali: tidak ada tombol.
        $this->get('/')->assertOk()->assertDontSee('class="wa-float', false)->assertDontSee('Pilih CP lembaga');

        // Hanya nomor umum: langsung ke chat.
        $settings->update(['phone' => '0811-1111-111']);
        $this->get('/')->assertSee('https://wa.me/628111111111', false)->assertDontSee('id="waFloat"', false);

        // Satu CP aktif: langsung ke nomor CP, yang nonaktif diabaikan.
        InstitutionContact::create(['name' => 'PPDB', 'phone' => '081222222222', 'is_active' => true]);
        InstitutionContact::create(['name' => 'Lama', 'phone' => '081333333333', 'is_active' => false]);
        $this->get('/')->assertSee('wa.me/6281222222222', false)->assertDontSee('id="waFloat"', false);

        // Beberapa CP: tampil pilihan, juga di halaman selain beranda.
        InstitutionContact::create(['name' => 'Tata Usaha', 'phone' => '081444444444', 'is_active' => true]);
        $this->get('/posts')->assertOk()->assertSee('id="waFloat"', false)
            ->assertSee('wa.me/6281222222222', false)->assertSee('wa.me/6281444444444', false)
            ->assertDontSee('wa.me/6281333333333', false);
    }
}
