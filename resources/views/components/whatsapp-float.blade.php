@props(['settings' => null])

{{-- Tombol WhatsApp mengambang. Isinya dari menu admin CP Lembaga; jika kosong,
     memakai nomor telepon di Pengaturan Website. Tanpa nomor, tombol tidak tampil. --}}
@php
    // Tanpa $settings berarti database bermasalah (lihat HomeController): jangan query lagi.
    $message = 'Halo, saya ingin bertanya tentang ' . ($settings->site_name ?? 'sekolah ini') . '.';
    $contacts = $settings
        ? \App\Models\InstitutionContact::active()->ordered()->get()
            ->map(fn ($contact) => (object) [
                'name' => $contact->name,
                'detail' => implode(' - ', array_filter([$contact->contact_person, $contact->description])),
                'icon' => $contact->icon ?: 'bi bi-whatsapp',
                'url' => \App\Helpers\ContactHelper::whatsappUrl($contact->phone, "Halo {$contact->name}, saya ingin bertanya tentang {$settings->site_name}."),
            ])
            ->filter(fn ($contact) => $contact->url)->values()
        : collect();
    $singleUrl = $contacts->count() > 1
        ? null
        : ($contacts->first()->url ?? \App\Helpers\ContactHelper::whatsappUrl($settings->phone ?? null, $message));
@endphp

@if($contacts->count() > 1)
    <details class="wa-float" id="waFloat">
        <summary class="wa-float-btn" aria-label="Hubungi via WhatsApp" title="Hubungi via WhatsApp">
            <i class="bi bi-whatsapp" aria-hidden="true"></i>
        </summary>
        <div class="wa-float-panel">
            <strong class="wa-float-title">Hubungi via WhatsApp</strong>
            @foreach($contacts as $contact)
                <a href="{{ $contact->url }}" target="_blank" rel="noopener noreferrer">
                    <i class="{{ $contact->icon }}" aria-hidden="true"></i>
                    <span>
                        <strong>{{ $contact->name }}</strong>
                        @if($contact->detail)<small>{{ $contact->detail }}</small>@endif
                    </span>
                </a>
            @endforeach
        </div>
    </details>
    <script>
    (function () {
        var box = document.getElementById('waFloat');
        document.addEventListener('click', function (e) {
            if (!box.contains(e.target) || e.target.closest('.wa-float-panel a')) box.open = false;
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && box.open) {
                box.open = false;
                box.querySelector('summary').focus();
            }
        });
    })();
    </script>
@elseif($singleUrl)
    <div class="wa-float">
        <a class="wa-float-btn" href="{{ $singleUrl }}" target="_blank" rel="noopener noreferrer" aria-label="Hubungi via WhatsApp" title="Hubungi via WhatsApp">
            <i class="bi bi-whatsapp" aria-hidden="true"></i>
        </a>
    </div>
@endif
