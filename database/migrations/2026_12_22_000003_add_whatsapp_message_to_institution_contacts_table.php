<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pesan pembuka WhatsApp per kontak lembaga (opsional). Kosong = pesan otomatis
 * yang menyapa nama CP dan menyebut lembaganya. Hanya menambah kolom; data lama tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institution_contacts', function (Blueprint $table) {
            $table->string('whatsapp_message', 500)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('institution_contacts', function (Blueprint $table) {
            $table->dropColumn('whatsapp_message');
        });
    }
};
