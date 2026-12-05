@extends('layouts.public')

@section('title', 'Tentang Kami - ' . ($siteSettings->site_name ?? config('app.name')))
@section('description', 'Tentang ' . ($siteSettings->site_name ?? config('app.name')))

@section('content')
<div class="container py-5">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <div class="text-center mb-5">
                <h1 class="display-4 fw-bold text-primary">Tentang Kami</h1>
                <p class="lead text-muted">{{ $siteSettings->site_name ?? config('app.name') }}</p>
            </div>

            <div class="card shadow-lg border-0">
                <div class="card-body p-5">
                    <div class="row">
                        <div class="col-md-4 text-center mb-4">
                            @if(isset($siteSettings) && $siteSettings->logo)
                                <img src="{{ asset('storage/' . $siteSettings->logo) }}" alt="Logo {{ $siteSettings->site_name }}" class="img-fluid" style="max-height: 200px;">
                            @endif
                        </div>
                        <div class="col-md-8">
                            <h2 class="h3 mb-3">{{ $siteSettings->site_name ?? 'Web Demo Pendidikan' }}</h2>
                            <p class="lead">{{ $siteSettings->site_tagline ?? '' }}</p>
                        </div>
                    </div>

                    <div class="mt-4">
                        <h3 class="h4 mb-3">Sejarah Singkat</h3>
                        <p class="text-justify">
                            {{ $siteSettings->site_description ?? 'Web Demo Pendidikan adalah data contoh untuk menampilkan profil lembaga, program, berita, galeri, download, dan kontak dalam satu website.' }}
                        </p>
                    </div>

                    <div class="row mt-5">
                        <div class="col-md-6">
                            <h3 class="h4 mb-3">Visi</h3>
                            <p class="text-justify">
                                {{ \App\Helpers\SiteText::get($siteSettings ?? null, 'vision') }}
                            </p>
                        </div>
                        <div class="col-md-6">
                            <h3 class="h4 mb-3">Misi</h3>
                            <ul class="list-unstyled">
                                @foreach(\App\Helpers\SiteText::items($siteSettings ?? null, 'mission') as $mission)
                                <li><i class="bi bi-check-circle text-primary me-2"></i>{{ $mission['title'] }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>

                    <div class="mt-5">
                        <h3 class="h4 mb-3">Kontak Kami</h3>
                        <div class="row">
                            <div class="col-md-6">
                                @if($siteSettings->address ?? null)
                                <p><i class="bi bi-geo-alt text-primary me-2"></i> {{ $siteSettings->address }}</p>
                                @endif
                                @if($siteSettings->phone ?? null)
                                <p><i class="bi bi-telephone text-primary me-2"></i> {{ $siteSettings->phone }}</p>
                                @endif
                            </div>
                            <div class="col-md-6">
                                @if($siteSettings->email ?? null)
                                <p><i class="bi bi-envelope text-primary me-2"></i> {{ $siteSettings->email }}</p>
                                @endif
                                <p><i class="bi bi-globe text-primary me-2"></i> {{ $siteSettings->site_name ?? config('app.name') }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
