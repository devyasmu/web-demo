@extends('layouts.admin')

@section('title', 'Pratinjau Sumber Berita')
@section('page-title', 'Sumber Berita')

@section('content')
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="bi bi-check2-circle text-success"></i> Sumber dikenali</h5>
            </div>
            <div class="card-body">
                <dl class="row small mb-3">
                    <dt class="col-sm-3">Cara baca</dt>
                    <dd class="col-sm-9">{{ $detected['list']['type'] === 'rss' ? 'RSS' : 'Halaman berita (pola link otomatis)' }}</dd>
                    <dt class="col-sm-3">Alamat</dt>
                    <dd class="col-sm-9"><a href="{{ $detected['list']['url'] }}" target="_blank" rel="noopener noreferrer">{{ $detected['list']['url'] }}</a></dd>
                </dl>

                <h6>Berita yang terbaca ({{ count($detected['items']) }} teratas)</h6>
                <ul class="small">
                    @foreach($detected['items'] as $item)
                        <li>{{ $item['title'] }}</li>
                    @endforeach
                </ul>

                <h6 class="mt-3">Contoh isi berita</h6>
                <div class="border rounded p-3 small bg-light">
                    <strong>{{ $detected['sample']['title'] }}</strong>
                    <div class="text-muted mb-2">{{ number_format($detected['sample']['length']) }} karakter terbaca{{ $detected['sample']['image'] ? ', ada foto' : '' }}</div>
                    <div style="white-space:pre-line">{{ $detected['sample']['text'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0">Simpan sumber</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.news-sources.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    <div class="mb-3">
                        <label class="form-label" for="name">Nama sumber</label>
                        <input type="text" class="form-control" id="name" name="name" required maxlength="80" value="{{ $detected['name'] }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="scope">Keterangan singkat</label>
                        <input type="text" class="form-control" id="scope" name="scope" maxlength="60" placeholder="misal: Kab. Gresik · SMP">
                    </div>

                    <div class="mb-3">
                        <label class="form-label d-block">Jenis sumber</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="mode" id="modeRewrite" value="rewrite" checked>
                            <label class="form-check-label" for="modeRewrite">
                                <strong>Situs pemerintah/umum</strong>
                                <span class="d-block small text-muted">Ditulis ulang AI pola 5W1H, foto asli dengan keterangan sumber, disembunyikan dari Google.</span>
                            </label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="mode" id="modeCopy" value="copy">
                            <label class="form-check-label" for="modeCopy">
                                <strong>Lembaga milik yayasan</strong>
                                <span class="d-block small text-muted">Parafrase ringan, foto asli ikut diambil, Google diarahkan ke berita asli.</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="confirm" id="confirm" value="1" required>
                        <label class="form-check-label small" for="confirm">
                            Saya memastikan situs ini milik lembaga pemerintah/publik, milik yayasan sendiri, atau sudah memberi izin beritanya diambil. Bukan media komersial tanpa izin.
                        </label>
                    </div>

                    <div class="d-flex gap-2">
                        <a href="{{ route('admin.news-sources.index') }}" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan sumber</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
