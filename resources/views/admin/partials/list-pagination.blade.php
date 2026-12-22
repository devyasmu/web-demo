{{-- Navigasi halaman daftar admin. Parameter: $items (paginator). --}}
@if($items->total() > 0)
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
        <div class="small text-muted">
            Menampilkan {{ $items->firstItem() }}–{{ $items->lastItem() }} dari {{ $items->total() }}
        </div>
        @if($items->hasPages())
            <nav aria-label="Navigasi halaman">
                {{ $items->onEachSide(1)->links('pagination::bootstrap-5') }}
            </nav>
        @endif
    </div>
@endif
