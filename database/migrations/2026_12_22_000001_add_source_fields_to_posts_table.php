<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom untuk berita yang diambil dari situs lain: asal berita, teks aslinya
     * untuk dicek admin, tanda noindex, dan canonical ke berita asli (lembaga sendiri).
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('source_name')->nullable()->after('meta_description');
            $table->string('source_url', 500)->nullable()->after('source_name');
            $table->text('source_excerpt')->nullable()->after('source_url');
            $table->boolean('is_noindex')->default(false)->after('is_featured');
            $table->boolean('canonical_to_source')->default(false)->after('is_noindex');
            $table->index('source_url');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['source_url']);
            $table->dropColumn(['source_name', 'source_url', 'source_excerpt', 'is_noindex', 'canonical_to_source']);
        });
    }
};
