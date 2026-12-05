@extends('layouts.admin')

@section('title', 'Pembaruan Website')
@section('page-title', 'Pembaruan Website')

@php
    $formatDate = fn ($date) => \Illuminate\Support\Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';
    $hasUpdate = $latest && $latest['sha'] !== $current;
@endphp

@section('content')
<div class="row">
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-body">
                @if($checkError)
                    <h5><i class="bi bi-wifi-off text-danger"></i> Pembaruan tidak bisa dicek</h5>
                    <p class="mb-3">{{ $checkError }}</p>
                @elseif($hasUpdate)
                    <h5><i class="bi bi-arrow-up-circle text-primary"></i> Versi baru tersedia</h5>
                    <p class="mb-3">Dirilis {{ $formatDate($latest['date']) }}.</p>
                @else
                    <h5><i class="bi bi-check-circle text-success"></i> Website sudah versi terbaru</h5>
                    <p class="mb-3">Tidak ada yang perlu dilakukan.</p>
                @endif

                <dl class="row mb-3">
                    <dt class="col-sm-4">Versi terpasang</dt>
                    <dd class="col-sm-8">
                        @if($current)<code>{{ substr($current, 0, 7) }}</code>@else Belum diketahui @endif
                    </dd>
                    @if($latest)
                        <dt class="col-sm-4">Versi terbaru</dt>
                        <dd class="col-sm-8"><code>{{ substr($latest['sha'], 0, 7) }}</code></dd>
                    @endif
                    @if($lastUpdatedAt)
                        <dt class="col-sm-4">Terakhir diperbarui dari sini</dt>
                        <dd class="col-sm-8">{{ $formatDate($lastUpdatedAt) }}</dd>
                    @endif
                </dl>

                @unless($enabled)
                    <div class="alert alert-warning">
                        Pembaruan dari panel admin dinonaktifkan di situs ini (<code>APP_ENV=local</code> atau <code>UPDATE_ENABLED=false</code> di file <code>.env</code>).
                    </div>
                @endunless

                <div class="d-flex flex-wrap gap-2">
                    @if($enabled && $hasUpdate)
                        <form action="{{ route('admin.update.store') }}" method="POST" id="updateForm">
                            @csrf
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-cloud-download"></i> Perbarui Sekarang
                            </button>
                        </form>
                    @endif
                    <form action="{{ route('admin.update.check') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-clockwise"></i> Cek Ulang
                        </button>
                    </form>
                </div>
                <p id="updateProgress" class="text-muted mt-3 mb-0 d-none" role="status">
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    Sedang memperbarui, biasanya kurang dari 1 menit. Jangan tutup halaman ini.
                </p>
            </div>
        </div>

        @if($hasUpdate)
            <div class="card mb-4">
                <div class="card-body">
                    <h5>Yang berubah</h5>
                    <ul class="list-unstyled mb-0">
                        @foreach($newCommits as $commit)
                            <li class="py-2 border-bottom">
                                {{ $commit['title'] }}
                                <small class="text-muted d-block">{{ $formatDate($commit['date']) }}</small>
                            </li>
                        @endforeach
                    </ul>
                    @unless($currentIsListed)
                        <small class="text-muted d-block mt-2">Hanya {{ count($newCommits) }} perubahan terakhir yang ditampilkan.</small>
                    @endunless
                </div>
            </div>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-body">
                <h5>Sebelum memperbarui</h5>
                <ul class="mb-0 ps-3">
                    <li>Artikel, foto, pengaturan, dan akun admin <strong>tidak berubah</strong>.</li>
                    <li>Jika kode website pernah diubah khusus untuk sekolah Anda, perubahan itu <strong>akan tertimpa</strong>. Tanyakan dulu ke pengelola teknis.</li>
                    <li>Database tidak dicadangkan otomatis. Buat cadangan lewat panel hosting bila memungkinkan.</li>
                    <li>Jika pemasangan gagal, file versi sebelumnya dikembalikan otomatis.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('updateForm')?.addEventListener('submit', function (e) {
    if (!confirm('Perbarui website ke versi terbaru sekarang?')) {
        e.preventDefault();
        return;
    }
    this.querySelector('button').disabled = true;
    document.getElementById('updateProgress').classList.remove('d-none');
});
</script>
@endpush
