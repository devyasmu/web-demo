<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sumber berita yang ditambah admin dari menu Sumber Berita, dan status
     * aktif/nonaktif sumber bawaan (baris dengan builtin = true).
     */
    public function up(): void
    {
        Schema::create('news_sources', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->boolean('builtin')->default(false);
            $table->string('name')->nullable();
            $table->string('scope')->nullable();
            $table->string('mode', 20)->default('rewrite');
            $table->string('list_type', 10)->nullable();
            $table->string('list_url', 500)->nullable();
            $table->string('link_pattern', 600)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('permission_confirmed')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_sources');
    }
};
