{{--
    Menu sidebar admin, dikelompokkan dan bisa dibuka-tutup.
    Menu baru: tambahkan [label, ikon, route, pola route aktif] ke salah satu kelompok.
    Atribut "name" yang sama membuat browser hanya membuka satu kelompok.
--}}
@php
    $badges = [
        'admin.contacts.index' => \App\Models\Contact::unread()->count(),
        'admin.comments.index' => \App\Models\Comment::where('is_approved', false)->count(),
        // Hanya dari cache agar halaman tidak menunggu GitHub; skrip di bawah memperbaruinya.
        'admin.update.index' => app(\App\Services\UpdateService::class)->pendingCount(true),
    ];

    $menuGroups = [
        ['Tampilan', 'bi bi-palette', [
            ['Pengaturan Website', 'bi bi-gear', 'admin.site-settings.index', 'admin.site-settings*'],
            ['Teks Website', 'bi bi-fonts', 'admin.site-texts.index', 'admin.site-texts*'],
            ['Slider', 'bi bi-images', 'admin.sliders.index', 'admin.sliders*'],
            ['Running Text', 'bi bi-text-paragraph', 'admin.running-texts.index', 'admin.running-texts*'],
            ['Menu', 'bi bi-list-ul', 'admin.menus.index', 'admin.menus*'],
            ['Akses Cepat', 'bi bi-lightning-charge', 'admin.quick-links.index', 'admin.quick-links*'],
        ]],
        ['Konten', 'bi bi-newspaper', [
            ['Post/Artikel', 'bi bi-newspaper', 'admin.admin-posts.index', 'admin.admin-posts*'],
            ['Ambil Berita', 'bi bi-cloud-download', 'admin.news-import.index', 'admin.news-import*'],
            ['Sumber Berita', 'bi bi-rss', 'admin.news-sources.index', 'admin.news-sources*'],
            ['Kategori', 'bi bi-tags', 'admin.categories.index', 'admin.categories*'],
            ['Pengumuman', 'bi bi-megaphone', 'admin.announcements.index', 'admin.announcements*'],
            ['Galeri', 'bi bi-collection', 'admin.galleries.index', 'admin.galleries*'],
            ['Download', 'bi bi-download', 'admin.downloads.index', 'admin.downloads*'],
            ['Halaman', 'bi bi-file-text', 'admin.pages.index', 'admin.pages*'],
        ]],
        ['Profil Lembaga', 'bi bi-building', [
            ['Program', 'bi bi-book', 'admin.admin-programs.index', 'admin.admin-programs*'],
            ['Fitur', 'bi bi-star', 'admin.features.index', 'admin.features*'],
            ['Statistik', 'bi bi-graph-up', 'admin.statistics.index', 'admin.statistics*'],
            ['Testimoni', 'bi bi-chat-quote', 'admin.testimonials.index', 'admin.testimonials*'],
            ['FAQ', 'bi bi-question-circle', 'admin.faqs.index', 'admin.faqs*'],
            ['CP Lembaga', 'bi bi-whatsapp', 'admin.institution-contacts.index', 'admin.institution-contacts*'],
        ]],
        ['Pesan Masuk', 'bi bi-inbox', [
            ['Kontak', 'bi bi-envelope', 'admin.contacts.index', 'admin.contacts*'],
            ['Komentar', 'bi bi-chat-dots', 'admin.comments.index', 'admin.comments*'],
        ]],
        ['Bantuan & Sistem', 'bi bi-tools', [
            ['Panduan', 'bi bi-journal-text', 'admin.guide', 'admin.guide'],
            ['Pembaruan', 'bi bi-cloud-download', 'admin.update.index', 'admin.update*'],
        ]],
    ];
@endphp

<ul class="nav flex-column">
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
            <i class="bi bi-speedometer2"></i>
            Dashboard
        </a>
    </li>

    @foreach($menuGroups as [$groupLabel, $groupIcon, $items])
        @php
            $isOpen = request()->routeIs(array_column($items, 3));
            $groupBadge = array_sum(array_intersect_key($badges, array_flip(array_column($items, 2))));
            $hasUpdateItem = in_array('admin.update.index', array_column($items, 2), true);
        @endphp
        <li class="nav-item">
            <details class="sidebar-group" name="admin-menu" @if($isOpen) open @endif>
                <summary class="nav-link">
                    <i class="{{ $groupIcon }}"></i>
                    <span>{{ $groupLabel }}</span>
                    @if($hasUpdateItem)
                        <span class="badge bg-warning text-dark sidebar-group-badge {{ $groupBadge > 0 ? '' : 'd-none' }}"
                              data-update-group-badge data-base="{{ $groupBadge - $badges['admin.update.index'] }}">{{ $groupBadge }}</span>
                    @elseif($groupBadge > 0)
                        <span class="badge bg-warning text-dark sidebar-group-badge">{{ $groupBadge }}</span>
                    @endif
                    <i class="bi bi-chevron-down sidebar-group-arrow" aria-hidden="true"></i>
                </summary>
                <ul class="nav flex-column sidebar-submenu">
                    @foreach($items as [$label, $icon, $routeName, $pattern])
                        @php $isActive = request()->routeIs($pattern); @endphp
                        <li class="nav-item">
                            <a class="nav-link {{ $isActive ? 'active' : '' }}" href="{{ route($routeName) }}" @if($isActive) aria-current="page" @endif>
                                <i class="{{ $icon }}"></i>
                                {{ $label }}
                                @if($routeName === 'admin.update.index')
                                    <span class="badge bg-warning text-dark ms-1 {{ $badges[$routeName] > 0 ? '' : 'd-none' }}" data-update-badge>{{ $badges[$routeName] }}</span>
                                @elseif(($badges[$routeName] ?? 0) > 0)
                                    <span class="badge bg-warning text-dark ms-1">{{ $badges[$routeName] }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </details>
        </li>
    @endforeach

    <li class="nav-item mt-3">
        <a class="nav-link" href="{{ route('home') }}" target="_blank">
            <i class="bi bi-eye"></i>
            Lihat Website
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link" href="{{ route('logout') }}"
           onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
            <i class="bi bi-box-arrow-right"></i>
            Logout
        </a>
    </li>
</ul>

@if(config('update.enabled'))
<script>
// Badge Pembaruan muncul sendiri tanpa membuka menu Pembaruan:
// dicek saat halaman dibuka, tiap 10 menit, dan saat tab admin kembali dilihat.
(function () {
    var url = @json(route('admin.update.status'));
    var interval = 10 * 60 * 1000;
    var last = 0;

    function show(el, count) {
        el.textContent = count;
        el.classList.toggle('d-none', count < 1);
    }

    function refresh() {
        last = Date.now();
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || typeof data.pending !== 'number') return;
                document.querySelectorAll('[data-update-badge]').forEach(function (el) { show(el, data.pending); });
                document.querySelectorAll('[data-update-group-badge]').forEach(function (el) {
                    show(el, (parseInt(el.dataset.base, 10) || 0) + data.pending);
                });
            })
            .catch(function () {});
    }

    refresh();
    setInterval(function () { if (!document.hidden) refresh(); }, interval);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && Date.now() - last > interval) refresh();
    });
})();
</script>
@endif
