@extends('layouts.admin')

@section('title', 'Teks Website')
@section('page-title', 'Teks Website')

@section('content')
<p class="text-muted">
    Ubah judul dan kalimat di halaman publik agar sesuai dengan lembaga Anda. Kosongkan sebuah kolom untuk kembali ke teks bawaan.
</p>

<form action="{{ route('admin.site-texts.update') }}" method="POST">
    @csrf
    @method('PUT')

    @foreach(\App\Helpers\SiteText::GROUPS as $group => $fields)
        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0">{{ $group }}</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach($fields as $key => [$label, $default, $max, $type])
                        @php $value = old("texts.$key", \App\Helpers\SiteText::get($siteSetting, $key)); @endphp
                        <div class="{{ $type === 'line' ? 'col-md-6' : 'col-12' }}">
                            <label for="text_{{ $key }}" class="form-label">{{ $label }}</label>
                            @if($type === 'line')
                                <input type="text" class="form-control @error("texts.$key") is-invalid @enderror" id="text_{{ $key }}"
                                       name="texts[{{ $key }}]" value="{{ $value }}" maxlength="{{ $max }}" placeholder="{{ $default }}">
                            @else
                                <textarea class="form-control @error("texts.$key") is-invalid @enderror" id="text_{{ $key }}"
                                          name="texts[{{ $key }}]" rows="{{ $type === 'list' ? 5 : 3 }}" maxlength="{{ $max }}" placeholder="{{ $default }}">{{ $value }}</textarea>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach

    <button type="submit" class="btn btn-primary mb-4">
        <i class="bi bi-check-circle"></i> Simpan Semua
    </button>
</form>
@endsection
