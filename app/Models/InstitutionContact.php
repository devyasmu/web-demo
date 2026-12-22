<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InstitutionContact extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'contact_person',
        'phone',
        'description',
        'whatsapp_message',
        'icon',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Pesan yang sudah terisi saat pengunjung membuka WhatsApp: pesan pembuka dari admin,
     * atau otomatis menyapa CP dan menyebut lembaga ini (bukan nama situs).
     */
    public function whatsappMessage(): string
    {
        if (filled($this->whatsapp_message)) {
            return trim($this->whatsapp_message);
        }

        $greeting = filled($this->contact_person) ? 'Halo '.trim($this->contact_person) : 'Halo';

        return $greeting.', saya ingin bertanya tentang '.trim($this->name).'.';
    }
}
