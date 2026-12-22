@extends('layouts.admin')

@section('title', 'Manajemen Post')
@section('page-title', 'Manajemen Post')

@section('content')
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">Daftar Post</h5>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.news-import.index') }}" class="btn btn-outline-primary">
                        <i class="bi bi-cloud-download"></i> Ambil Berita
                    </a>
                    <a href="{{ route('admin.admin-posts.create') }}" class="btn btn-primary">
                        <i class="bi bi-plus"></i> Tambah Post
                    </a>
                </div>
            </div>
            <div class="card-body">
                @include('admin.partials.list-toolbar', ['route' => 'admin.admin-posts.index', 'items' => $posts, 'placeholder' => 'Cari judul artikel...', 'categories' => $categories])
                @if($posts->isNotEmpty())
                    {{-- Form terpisah: kotak centang di tabel terhubung lewat atribut form="bulkDeleteForm". --}}
                    <form id="bulkDeleteForm" action="{{ route('admin.admin-posts.bulk-destroy') }}" method="POST"
                          class="d-flex flex-wrap gap-2 align-items-center mb-3"
                          onsubmit="return confirm('Hapus ' + document.querySelectorAll('.bulk-pick:checked').length + ' post terpilih? Tindakan ini tidak bisa dibatalkan.')">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-danger" id="bulkDeleteButton" disabled>
                            <i class="bi bi-trash"></i> Hapus terpilih (<span id="bulkCount">0</span>)
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="pickImportedDrafts">
                            Pilih draf impor di halaman ini
                        </button>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th style="width:1%"><input type="checkbox" class="form-check-input" id="bulkAll" title="Pilih semua"></th>
                                    <th>Gambar</th>
                                    <th>Judul</th>
                                    <th>Kategori</th>
                                    <th>Penulis</th>
                                    <th>Status</th>
                                    <th>Tanggal</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($posts as $post)
                                <tr>
                                    <td>
                                        <input type="checkbox" class="form-check-input bulk-pick" name="ids[]" value="{{ $post->id }}" form="bulkDeleteForm"
                                               data-imported-draft="{{ $post->isImported() && ! $post->is_published ? 1 : 0 }}" aria-label="Pilih {{ $post->title }}">
                                    </td>
                                    <td>
                                        @if($post->featured_image)
                                            <img src="{{ asset('storage/' . $post->featured_image) }}" alt="{{ $post->title }}" 
                                                 class="img-thumbnail" style="width: 80px; height: 60px; object-fit: cover;">
                                        @else
                                            <div class="bg-light d-flex align-items-center justify-content-center" 
                                                 style="width: 80px; height: 60px;">
                                                <i class="bi bi-image text-muted"></i>
                                            </div>
                                        @endif
                                    </td>
                                    <td>{{ $post->title }}</td>
                                    <td>
                                        <span class="badge" style="background-color: {{ $post->category->color }}">
                                            {{ $post->category->name }}
                                        </span>
                                    </td>
                                    <td>{{ $post->user->name }}</td>
                                    <td>
                                        @if($post->is_published)
                                            <span class="badge bg-success">Terbit</span>
                                        @else
                                            <span class="badge bg-warning">Draft</span>
                                        @endif
                                        @if($post->is_featured)
                                            <span class="badge bg-primary">Featured</span>
                                        @endif
                                        @if($post->isImported())
                                            <span class="badge bg-info text-dark" title="{{ $post->source_name }}">Impor</span>
                                        @endif
                                        @if($post->is_noindex)
                                            <span class="badge bg-secondary" title="Tidak didaftarkan ke Google">Noindex</span>
                                        @endif
                                    </td>
                                    <td>{{ $post->created_at->format('d/m/Y') }}</td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="{{ route('admin.admin-posts.edit', $post) }}" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form action="{{ route('admin.admin-posts.destroy', $post) }}" method="POST" 
                                                  onsubmit="return confirm('Apakah Anda yakin ingin menghapus post ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @include('admin.partials.list-pagination', ['items' => $posts])
                @elseif($filters['active'])
                    @include('admin.partials.list-no-results', ['route' => 'admin.admin-posts.index'])
                @else
                    <div class="text-center py-5">
                        <i class="bi bi-newspaper fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">Belum ada post</h5>
                        <p class="text-muted">Mulai dengan menambahkan post pertama Anda.</p>
                        <a href="{{ route('admin.admin-posts.create') }}" class="btn btn-primary">
                            <i class="bi bi-plus"></i> Tambah Post
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const picks = Array.from(document.querySelectorAll('.bulk-pick'));
    const all = document.getElementById('bulkAll');
    const button = document.getElementById('bulkDeleteButton');
    const count = document.getElementById('bulkCount');
    if (!button) return;

    const sync = () => {
        const n = picks.filter(p => p.checked).length;
        count.textContent = n;
        button.disabled = n === 0;
        all.checked = n > 0 && n === picks.length;
        all.indeterminate = n > 0 && n < picks.length;
    };

    picks.forEach(p => p.addEventListener('change', sync));
    all.addEventListener('change', () => { picks.forEach(p => p.checked = all.checked); sync(); });
    document.getElementById('pickImportedDrafts').addEventListener('click', () => {
        picks.forEach(p => p.checked = p.dataset.importedDraft === '1');
        sync();
    });
});
</script>
@endpush
