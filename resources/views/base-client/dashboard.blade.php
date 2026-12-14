
@extends('layouts.owner-adminlte')

@section('title', 'Dashboard Owner')
@section('page-heading', 'Dashboard Owner')
@section('breadcrumb', 'Dashboard')

@section('content')

@if ($activeSubscription && $activeSubscription->ends_at->lessThanOrEqualTo(now()->addDays(7)))
    <div class="alert alert-warning" role="alert">
        Langganan Anda akan berakhir pada
        <strong>{{ $activeSubscription->ends_at->format('d-m-Y') }}</strong>.
        Ingin melanjutkan? <a href="{{ route('owner.subscription') }}">Perpanjang sekarang</a>
        agar akses owner dan booking tetap aktif.
    </div>
@endif

@if (session('status'))
    <div class="alert alert-success" role="status">
        {{ session('status') }}
    </div>
@endif

{{-- ================= KARTU RINGKASAN ================= --}}
<div class="row">

    {{-- Total Barbershop --}}
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-primary">

            <div class="inner">
                <h3>{{ $totalBarbershops }}</h3>
                <p>Total Barbershop</p>
            </div>

            <div class="small-box-icon">
                <i class="bi bi-shop"></i>
            </div>

        </div>
    </div>


    {{-- Nama Owner --}}
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-success">

            <div class="inner">
                <h3 class="fs-4">
                    {{ $owner->nama_owners }}
                </h3>

                <p>Nama Owner</p>
            </div>

            <div class="small-box-icon">
                <i class="bi bi-person-badge"></i>
            </div>

        </div>
    </div>


    {{-- Status Pengelolaan --}}
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-warning">

            <div class="inner">
                <h3 class="fs-4">
                    Dashboard Owner
                </h3>

                <p>Status Pengelolaan</p>
            </div>

            <div class="small-box-icon">
                <i class="bi bi-speedometer2"></i>
            </div>

        </div>
    </div>

</div>


{{-- ================= DAFTAR BARBERSHOP ================= --}}
<div class="card">

    {{-- Header Card --}}
    <div class="card-header">

        <h3 class="card-title fw-semibold">
            <i class="bi bi-shop me-2"></i>
            Daftar Barbershop Saya
        </h3>

        <div class="card-tools">
            <span class="badge text-bg-primary">
                {{ $totalBarbershops }} Barbershop
            </span>
        </div>

    </div>


    {{-- Body Card --}}
    <div class="card-body table-responsive p-0">

        <table class="table table-hover align-middle mb-0">

            {{-- Header Tabel --}}
            <thead class="table-light">

                <tr>
                    <th style="width: 60px;">No.</th>
                    <th>Nama Barbershop</th>
                    <th>Deskripsi</th>
                    <th>Jam Buka</th>
                    <th>Jam Tutup</th>
                    <th>QR Code Toko</th>
                </tr>

            </thead>


            {{-- Isi Tabel --}}
            <tbody>

                @forelse ($barbershops as $barbershop)

                    <tr>

                        <td>
                            {{ $loop->iteration }}
                        </td>

                        <td class="fw-semibold">
                            {{ $barbershop->barbershop_name }}
                        </td>

                        <td style="min-width: 200px;">
                            {{ $barbershop->description ?? '-' }}
                        </td>

                        <td>
                            {{ $barbershop->open_time ?? '-' }}
                        </td>

                        <td>
                            {{ $barbershop->close_time ?? '-' }}
                        </td>

                        <td class="text-center" style="min-width: 190px;">
                            @if ($barbershop->qr_image_url)
                                <a
                                    href="{{ $barbershop->qr_image_url }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <img
                                        src="{{ $barbershop->qr_image_url }}"
                                        alt="QR Code {{ $barbershop->barbershop_name }}"
                                        width="140"
                                        height="140"
                                        class="img-thumbnail"
                                        loading="lazy"
                                    >
                                </a>
                                <p class="small text-secondary mt-2 mb-1">
                                    Pindai untuk membuka halaman toko.
                                </p>
                            @else
                                <span class="text-secondary">QR belum tersedia.</span>
                            @endif

                            <form
                                action="{{ route('owner.barbershop.qr-code.store', $barbershop) }}"
                                method="POST"
                                class="mt-2"
                            >
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-primary">
                                    {{ $barbershop->activeToken ? 'Perbarui QR' : 'Buat QR' }}
                                </button>
                            </form>

                            @if ($barbershop->activeToken)
                                <small class="d-block text-secondary mt-1">
                                    QR lama dinonaktifkan saat diperbarui.
                                </small>
                            @endif
                        </td>

                    </tr>

                @empty

                    <tr>

                        <td colspan="6" class="text-center py-4">

                            <i class="bi bi-shop fs-2 text-secondary"></i>

                            <p class="mb-0 mt-2">
                                Belum ada data barbershop.
                            </p>

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>


    {{-- Footer Card --}}
    <div class="card-footer text-secondary">
        <small>
            <i class="bi bi-info-circle me-1"></i>
            QR Code hanya menampilkan halaman barbershop milik akun Owner yang sedang login.
        </small>
    </div>

</div>

@endsection
