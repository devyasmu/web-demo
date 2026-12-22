{{--
    Kotak cari + filter untuk daftar konten admin (GET, jadi bisa disimpan/dibagikan sebagai link).
    Parameter: $route, $filters (dari ListsContent::listFilters), $statuses (nilai => label),
    $categories (opsional), $placeholder (opsional), $items (paginator).
--}}
<form method="GET" action="{{ route($route) }}" class="row g-2 align-items-center mb-3" role="search">
    <div class="col-12 col-md">
        <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="search" name="q" class="form-control" maxlength="100"
                   value="{{ $filters['q'] }}" placeholder="{{ $placeholder ?? 'Cari judul...' }}" aria-label="Cari">
        </div>
    </div>
    @if(! empty($statuses))
        <div class="col-6 col-md-auto">
            <select name="status" class="form-select" aria-label="Status" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endif
    @if(isset($categories) && $categories->isNotEmpty())
        <div class="col-6 col-md-auto">
            <select name="kategori" class="form-select" aria-label="Kategori" onchange="this.form.submit()">
                <option value="">Semua kategori</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected($filters['kategori'] === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="col-auto">
        <button type="submit" class="btn btn-outline-primary">Cari</button>
        @if($filters['active'])
            <a href="{{ route($route) }}" class="btn btn-link">Reset</a>
        @endif
    </div>
    @if($filters['active'])
        <div class="col-12 small text-muted">{{ $items->total() }} hasil ditemukan.</div>
    @endif
</form>
