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

    public function test_message_names_the_contacted_institution_or_uses_the_admin_text(): void
    {
        SiteSetting::create(['site_name' => 'YASMU Manyar Gresik']);
        InstitutionContact::create(['name' => 'SMK YASMU', 'contact_person' => 'Bu Retno', 'phone' => '081222222222', 'is_active' => true]);
        InstitutionContact::create(['name' => 'MA YASMU', 'phone' => '081444444444', 'is_active' => true]);
        InstitutionContact::create(['name' => 'Yayasan', 'phone' => '081555555555', 'is_active' => true,
            'whatsapp_message' => "Assalamu'alaikum, saya ingin bertanya soal pendaftaran & biaya."]);

        $text = fn (string $message) => 'text='.rawurlencode($message);
        $this->get('/')->assertOk()
            ->assertSee($text('Halo Bu Retno, saya ingin bertanya tentang SMK YASMU.'), false)
            ->assertSee($text('Halo, saya ingin bertanya tentang MA YASMU.'), false)
            ->assertSee($text("Assalamu'alaikum, saya ingin bertanya soal pendaftaran & biaya."), false)
            ->assertDontSee(rawurlencode('tentang YASMU Manyar Gresik'), false);
    }

    public function test_admin_can_set_the_opening_message(): void
    {
        $this->actingAs(\App\Models\User::factory()->create());

        $this->post(route('admin.institution-contacts.store'), [
            'name' => 'SMK YASMU', 'phone' => '081222222222', 'icon' => 'bi bi-whatsapp', 'sort_order' => 0, 'is_active' => 1,
            'whatsapp_message' => 'Halo TU SMK, saya mau tanya.',
        ])->assertRedirect(route('admin.institution-contacts.index'))->assertSessionHasNoErrors();
        $this->assertSame('Halo TU SMK, saya mau tanya.', InstitutionContact::where('name', 'SMK YASMU')->sole()->whatsapp_message);

        $this->post(route('admin.institution-contacts.store'), [
            'name' => 'Lain', 'icon' => 'bi bi-whatsapp', 'whatsapp_message' => str_repeat('a', 501),
        ])->assertSessionHasErrors('whatsapp_message');
    }
}
