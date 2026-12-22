<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsSource extends Model
{
    // Aturan pembacaan (list_type, list_url, link_pattern) hanya diisi oleh
    // pendeteksi sistem, tidak pernah langsung dari form.
    protected $fillable = [
        'key',
        'builtin',
        'name',
        'scope',
        'mode',
        'list_type',
        'list_url',
        'link_pattern',
        'is_active',
        'permission_confirmed',
        'created_by',
    ];

    protected $casts = [
        'builtin' => 'boolean',
        'is_active' => 'boolean',
        'permission_confirmed' => 'boolean',
    ];

    public function scopeCustom($query)
    {
        return $query->where('builtin', false);
    }

    /**
     * Bentuk yang sama dengan config/news.php.
     *
     * @return array<string, mixed>
     */
    public function toDefinition(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'scope' => $this->scope ?: 'Ditambahkan admin',
            'mode' => $this->mode === 'copy' ? 'copy' : 'rewrite',
            'list' => ['type' => $this->list_type, 'url' => $this->list_url],
            'link' => $this->link_pattern,
            'custom' => true,
        ];
    }
}
