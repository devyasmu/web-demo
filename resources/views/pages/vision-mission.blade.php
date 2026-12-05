@extends('layouts.public')

@section('title', 'Visi dan Misi - ' . ($siteSettings->site_name ?? config('app.name')))
@section('description', 'Visi dan Misi ' . ($siteSettings->site_name ?? config('app.name')))

@section('content')
<div class="container py-5">
    <div class="row">
        <div class="col-lg-10 mx-auto">
            <div class="text-center mb-5">
                <h1 class="display-4 fw-bold text-primary">Visi dan Misi</h1>
                <p class="lead text-muted">{{ $siteSettings->site_name ?? config('app.name') }}</p>
            </div>

            <div class="row">
                <!-- Visi -->
                <div class="col-lg-6 mb-5">
                    <div class="card h-100 shadow-lg border-0">
                        <div class="card-body p-5 text-center">
                            <div class="mb-4">
                                <i class="bi bi-eye display-1 text-primary"></i>
                            </div>
                            <h2 class="h3 mb-4 text-primary">Visi</h2>
                            <p class="lead fw-bold">
                                {{ \App\Helpers\SiteText::get($siteSettings ?? null, 'vision') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Misi -->
                <div class="col-lg-6 mb-5">
                    <div class="card h-100 shadow-lg border-0">
                        <div class="card-body p-5">
                            <div class="mb-4 text-center">
                                <i class="bi bi-bullseye display-1 text-success"></i>
                            </div>
                            <h2 class="h3 mb-4 text-center text-success">Misi</h2>
                            <ul class="list-unstyled">
                                @foreach(\App\Helpers\SiteText::items($siteSettings ?? null, 'mission') as $mission)
                                <li class="mb-3">
                                    <i class="bi bi-check-circle-fill text-success me-2"></i>
                                    <strong>{{ $mission['title'] }}</strong>
                                    @if($mission['detail'] !== '')<br><small class="text-muted">{{ $mission['detail'] }}</small>@endif
                                </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Nilai-nilai -->
            <div class="row mt-5">
                <div class="col-12">
                    <div class="card shadow-lg border-0">
                        <div class="card-body p-5">
                            <h2 class="h3 text-center mb-5 text-primary">Nilai-nilai Kami</h2>
                            <div class="row justify-content-center">
                                @foreach(\App\Helpers\SiteText::items($siteSettings ?? null, 'values') as $value)
                                <div class="col-md-3 text-center mb-4">
                                    <div class="p-4">
                                        <i class="bi {{ ['bi-heart-fill text-danger', 'bi-shield-check text-success', 'bi-people-fill text-info', 'bi-star-fill text-warning'][$loop->index % 4] }} display-4 mb-3"></i>
                                        <h4 class="h5">{{ $value['title'] }}</h4>
                                        <p class="small text-muted">{{ $value['detail'] }}</p>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Komitmen -->
            <div class="row mt-5">
                <div class="col-12">
                    {{-- !important: warna kartu dari tema menimpa .bg-primary sehingga teks putih tidak terbaca --}}
                    <div class="card shadow-lg border-0 text-white" style="background: var(--primary-color) !important;">
                        <div class="card-body p-5 text-center">
                            <h2 class="h3 mb-4">Komitmen Kami</h2>
                            <p class="lead mb-4">
                                {{ \App\Helpers\SiteText::get($siteSettings ?? null, 'commitment') }}
                            </p>
                            <a href="{{ route('contacts.index') }}" class="btn btn-light btn-lg">
                                <i class="bi bi-telephone me-2"></i>Hubungi Kami
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
