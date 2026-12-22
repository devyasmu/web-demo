@extends('layouts.admin')

@section('title', 'Sumber Berita')
@section('page-title', 'Sumber Berita')

@section('content')
<div class="row g-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="bi bi-plus-circle"></i> Tambah sumber dari URL</h5>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">
                    Masukkan alamat halaman daftar berita (misal <code>https://contoh.sch.id/berita</code>) atau alamat RSS-nya.
                    Sistem mengenali sendiri cara membacanya, lalu menampilkan pratinjau sebelum disimpan.
                </p>
                @if($errors->has('url'))
                    <div class="alert alert-danger py-2">{{ $errors->first('url') }}</div>
                @endif
                <form action="{{ route('admin.news-sources.check') }}" method="POST" class="d-flex flex-wrap gap-2" id="detectForm">
                    @csrf
                    <input type="url" name="url" class="form-control" style="max-width:520px" required maxlength="500"
                           placeholder="https://..." value="{{ old('url') }}">
                    <button type="submit" class="btn btn-primary" id="detectButton">
                        <i class="bi bi-search"></i> Periksa
                    </button>
                </form>
                <div class="small text-muted mt-3">
                    Situs yang menolak program (robots.txt atau HTTP 403), situs yang isinya dimuat dengan JavaScript, dan alamat jaringan internal tidak bisa ditambahkan.
                    Jangan menambahkan media komersial (koran/portal berita swasta) tanpa izin tertulis.
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="bi bi-rss"></i> Daftar sumber</h5>
            </div>
            <div class="card-body">
                @if($envList !== '')
                    <div class="alert alert-secondary small py-2">
                        <code>NEWS_SOURCES</code> di <code>.env</code> membatasi situs ini ke: <code>{{ $envList }}</code>. Sumber lain tidak tampil di Ambil Berita meski aktif di sini.
                    </div>
                @endif
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Sumber</th>
                                <th>Perlakuan</th>
                                <th>Cara baca</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($catalog as $key => $source)
                                <tr class="{{ $source['active'] && ! $source['env_blocked'] ? '' : 'text-muted' }}">
                                    <td>
                                        <strong>{{ $source['name'] }}</strong>
                                        <span class="badge {{ $source['builtin'] ? 'bg-secondary' : 'bg-info text-dark' }}">{{ $source['builtin'] ? 'Bawaan' : 'Tambahan' }}</span>
                                        <div class="small text-muted">{{ $source['scope'] }} &middot; <a href="{{ $source['list']['url'] }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit($source['list']['url'], 60) }}</a></div>
                                    </td>
                                    <td class="small">
                                        @if($source['mode'] === 'copy')
                                            Lembaga yayasan: parafrase ringan, foto asli, canonical
                                        @else
                                            Ditulis ulang 5W1H, foto asli + keterangan sumber, noindex
                                        @endif
                                    </td>
                                    <td class="small">{{ $source['list']['type'] === 'rss' ? 'RSS' : 'Halaman berita' }}</td>
                                    <td>
                                        @if($source['env_blocked'])
                                            <span class="badge bg-light text-dark border">Dibatasi .env</span>
                                        @elseif($source['active'])
                                            <span class="badge bg-success">Aktif</span>
                                        @else
                                            <span class="badge bg-light text-dark border">Nonaktif</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <form action="{{ route('admin.news-sources.toggle', $key) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn btn-sm {{ $source['active'] ? 'btn-outline-secondary' : 'btn-outline-success' }}">
                                                    {{ $source['active'] ? 'Matikan' : 'Aktifkan' }}
                                                </button>
                                            </form>
                                            @unless($source['builtin'])
                                                <form action="{{ route('admin.news-sources.destroy', $source['id']) }}" method="POST"
                                                      onsubmit="return confirm('Hapus sumber ini? Berita yang sudah diambil tidak ikut terhapus.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                                </form>
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('detectForm')?.addEventListener('submit', function () {
    const button = document.getElementById('detectButton');
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Memeriksa...';
});
</script>
@endpush
