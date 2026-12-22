{{-- Tampil bila filter aktif tetapi tidak ada yang cocok. Parameter: $route. --}}
<div class="text-center py-5">
    <i class="bi bi-search fs-1 text-muted d-block mb-3"></i>
    <h5 class="text-muted">Tidak ada yang cocok dengan pencarian/filter ini</h5>
    <a href="{{ route($route) }}" class="btn btn-outline-secondary mt-2">Tampilkan semua</a>
</div>
