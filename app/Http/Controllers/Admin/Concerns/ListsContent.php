<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\Category;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Daftar konten admin: cari judul, filter status/kategori, dan pagination.
 * Filter ikut saat pindah halaman, dan setelah menghapus admin kembali ke halaman yang sama.
 */
trait ListsContent
{
    protected int $perPage = 20;

    /**
     * Filter dari query string. Nilai di luar pilihan diabaikan.
     *
     * @param  array<string, string>  $statuses  pilihan status yang sah (nilai => label)
     * @return array{q:string, status:string, kategori:?int, active:bool}
     */
    protected function listFilters(Request $request, array $statuses = []): array
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $status = (string) $request->query('status', '');
        $status = array_key_exists($status, $statuses) ? $status : '';
        $kategori = filter_var($request->query('kategori'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

        return [
            'q' => $q,
            'status' => $status,
            'kategori' => $kategori,
            'active' => $q !== '' || $status !== '' || $kategori !== null,
        ];
    }

    /**
     * Cari kata di kolom-kolom tertentu (tanda % dan _ dari admin diperlakukan sebagai huruf biasa).
     */
    protected function applySearch(Builder $query, string $q, array $columns): Builder
    {
        if ($q === '') {
            return $query;
        }

        // ESCAPE eksplisit agar sama di MySQL dan SQLite. Nama kolom berasal dari kode, bukan dari admin.
        $like = '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        return $query->where(function (Builder $inner) use ($columns, $like) {
            foreach ($columns as $column) {
                $inner->orWhereRaw($inner->getQuery()->getGrammar()->wrap($column)." LIKE ? ESCAPE '!'", [$like]);
            }
        });
    }

    protected function paginateList(Builder $query): LengthAwarePaginator
    {
        return $query->paginate($this->perPage)->withQueryString();
    }

    /**
     * Halaman di luar jangkauan (misal setelah menghapus isi halaman terakhir) diarahkan ke halaman terakhir.
     */
    protected function outOfRange(LengthAwarePaginator $items): ?RedirectResponse
    {
        if ($items->isEmpty() && $items->currentPage() > 1 && $items->total() > 0) {
            return redirect()->to($items->url($items->lastPage()));
        }

        return null;
    }

    /**
     * Kategori yang benar-benar dipakai konten ini, untuk pilihan filter.
     */
    protected function usedCategories(string $model)
    {
        return Category::whereIn('id', $model::query()->whereNotNull('category_id')->distinct()->pluck('category_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Kembali ke daftar dengan halaman dan filter terakhir, bila admin datang dari daftar itu.
     */
    protected function backToList(string $indexRoute): RedirectResponse
    {
        $index = route($indexRoute);
        $previous = url()->previous();

        if ($previous === $index || str_starts_with($previous, $index.'?')) {
            return redirect()->to($previous);
        }

        return redirect()->route($indexRoute);
    }
}
