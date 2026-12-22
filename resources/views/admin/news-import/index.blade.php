@extends('layouts.admin')

@section('title', 'Ambil Berita')
@section('page-title', 'Ambil Berita')

@section('content')
<div class="row">
    <div class="col-12">
        @if(empty($sources))
            <div class="alert alert-warning">Tidak ada sumber berita yang aktif. Aktifkan atau tambahkan sumber di menu <a href="{{ route('admin.news-sources.index') }}">Sumber Berita</a>.</div>
        @else
            <ul class="nav nav-pills flex-wrap gap-1 mb-3">
                @foreach($sources as $key => $item)
                    <li class="nav-item">
                        <a class="nav-link py-1 px-3 {{ $source['key'] === $key ? 'active' : 'border' }}" href="{{ route('admin.news-import.index', ['sumber' => $key]) }}">
                            {{ $item['name'] }}
                            <small class="d-block {{ $source['key'] === $key ? 'text-white-50' : 'text-muted' }}" style="font-size:.72rem">{{ $item['scope'] }}</small>
                        </a>
                    </li>
                @endforeach
            </ul>

            @if($source['mode'] === 'copy')
                <div class="alert alert-success">
                    <i class="bi bi-building"></i>
                    <strong>{{ $source['name'] }}</strong> adalah lembaga yayasan sendiri. Foto asli ikut diambil, dan Google diarahkan ke berita aslinya (canonical) agar tidak dianggap duplikat.
                    @if($aiEnabled)
                        Judul dan kalimatnya diolah ringan oleh AI (<code>{{ $aiModel }}</code>) agar tidak sama persis, tanpa mengubah nama, tanggal, dan kutipan.
                    @else
                        AI belum aktif, jadi isinya disalin apa adanya.
                    @endif
                </div>
            @else
                <div class="alert {{ $aiEnabled ? 'alert-info' : 'alert-warning' }}">
                    @if($aiEnabled)
                        <i class="bi bi-stars"></i>
                        Berita dari situs pemerintah ditulis ulang oleh AI (<code>{{ $aiModel }}</code>) dengan pola 5W1H. Foto aslinya ikut diambil dengan keterangan sumber (tanpa foto: sampul otomatis).
                        Biayanya sekitar Rp20 per berita.
                    @else
                        <i class="bi bi-exclamation-triangle"></i>
                        AI belum aktif (<code>SUMOPOD_API_KEY</code> di <code>.env</code> masih kosong). Berita masuk berisi ringkasan saja,
                        jadi isinya perlu Anda tulis sendiri sebelum terbit.
                    @endif
                    <div class="small mt-2">
                        Sebelum menerbitkan, cocokkan nama, angka, dan tanggal dengan teks asli di halaman edit.
                        Berita ini disembunyikan dari Google sampai Anda mencabut centangnya.
                    </div>
                </div>
            @endif

            @if($error)
                <div class="alert alert-danger">{{ $error }} Coba lagi beberapa saat lagi.</div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            <form action="{{ route('admin.news-import.store') }}" method="POST" id="newsImportForm">
                @csrf
                <input type="hidden" name="source" value="{{ $source['key'] }}">
                <div class="card">
                    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                        <h5 class="card-title mb-0">
                            Berita terbaru
                            <a href="{{ route('admin.news-import.index', ['sumber' => $source['key'], 'segarkan' => 1]) }}" class="btn btn-sm btn-link" title="Muat ulang daftar">
                                <i class="bi bi-arrow-clockwise"></i>
                            </a>
                        </h5>
                        <div class="d-flex gap-2 align-items-center">
                            <select name="category_id" class="form-select form-select-sm" required style="width:auto">
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}" @selected(old('category_id', $defaultCategoryId) == $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-primary btn-sm" id="newsImportButton" @disabled(empty($items) || $categories->isEmpty())>
                                <i class="bi bi-download"></i> Ambil yang dipilih
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        @if($categories->isEmpty())
                            <p class="text-danger mb-0">Buat dulu sebuah kategori (misal "Berita Pendidikan") di menu Kategori.</p>
                        @elseif(empty($items))
                            <p class="text-muted mb-0">Belum ada berita yang bisa ditampilkan.</p>
                        @else
                            <p class="text-muted small">Pilih paling banyak {{ $maxPerRun }} berita. Berita bertanda <span class="badge bg-success">Pendidikan</span> ditampilkan paling atas. Opini dan feature tidak bisa diambil karena merupakan karya pribadi penulisnya.</p>
                            <div class="list-group">
                                @foreach($items as $item)
                                    @php $postId = $imported[$item['url']] ?? null; $labels = $item['labels']; $blocked = $postId || $labels['opinion']; @endphp
                                    <label class="list-group-item d-flex gap-3 {{ $blocked ? 'bg-light' : '' }}">
                                        <input class="form-check-input flex-shrink-0 mt-1 news-pick" type="checkbox" name="urls[]" value="{{ $item['url'] }}"
                                               @checked(! $blocked && in_array($item['url'], old('urls', []))) @disabled($blocked)>
                                        <span class="flex-grow-1">
                                            <strong>{{ $item['title'] }}</strong>
                                            <span class="d-block small mt-1">
                                                @if($labels['education'])<span class="badge bg-success">Pendidikan</span>@endif
                                                @foreach($labels['levels'] as $level)<span class="badge bg-primary-subtle text-primary-emphasis border">{{ $level }}</span> @endforeach
                                                @if($labels['opinion'])<span class="badge bg-warning text-dark">Opini/Feature: tulisan pribadi, tidak bisa diambil. Baca di situs aslinya.</span>@endif
                                                <span class="text-muted">
                                                    @if($item['section']) {{ $item['section'] }} &middot; @endif
                                                    @if($item['published_at']) {{ $item['published_at']->timezone(config('app.timezone'))->translatedFormat('d M Y H:i') }} &middot; @endif
                                                    <a href="{{ $item['url'] }}" target="_blank" rel="noopener">lihat asli</a>
                                                </span>
                                            </span>
                                            @if($item['summary'])
                                                <span class="d-block small">{{ \Illuminate\Support\Str::limit($item['summary'], 180) }}</span>
                                            @endif
                                        </span>
                                        @if($postId)
                                            <a href="{{ route('admin.admin-posts.edit', $postId) }}" class="badge bg-secondary align-self-start text-decoration-none">Sudah diambil</a>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const max = {{ $maxPerRun }};
    const picks = document.querySelectorAll('.news-pick:not([disabled])');
    const sync = () => {
        const count = document.querySelectorAll('.news-pick:checked').length;
        picks.forEach(p => { if (!p.checked) p.disabled = count >= max; });
    };
    picks.forEach(p => p.addEventListener('change', sync));
    sync();

    document.getElementById('newsImportForm')?.addEventListener('submit', function (e) {
        if (!document.querySelector('.news-pick:checked')) {
            e.preventDefault();
            alert('Pilih minimal satu berita.');
            return;
        }
        const button = document.getElementById('newsImportButton');
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Memproses, mohon tunggu...';
    });
});
</script>
@endpush
