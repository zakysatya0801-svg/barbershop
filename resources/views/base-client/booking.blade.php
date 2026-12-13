
@extends('layouts.owner-adminlte')

@section('title', 'Data Booking')
@section('page-heading', 'Data Booking')

@section('content')
<div class="container-fluid">

    {{-- Notifikasi jika ada pesan dari controller. --}}
    @if (session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daftar Booking Customer</h3>
        </div>

        <div class="card-body">

            {{-- Tampilkan pesan jika belum ada booking. --}}
            @if ($bookings->isEmpty())
                <div class="alert alert-info mb-0">
                    Belum ada booking untuk barbershop Anda.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Customer</th>
                                <th>No. HP</th>
                                <th>Kode Booking</th>
                                <th>Barbershop</th>
                                <th>Service</th>
                                <th>Barber</th>
                                <th>Tanggal</th>
                                <th>Jam</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @php
                                $handledBookingKeys = [];
                            @endphp
                            @foreach ($bookings as $booking)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>

                                    {{-- Nama customer dari relasi customer. --}}
                                    <td>
                                        {{ $booking->customer->name ?? '-' }}
                                    </td>

                                    <td>
                                        {{ $booking->customer->phone ?? '-' }}
                                    </td>

                                    <td>{{ $booking->booking_code ?? '-' }}</td>

                                    {{-- Nama barbershop dari relasi goBarberShop. --}}
                                    <td>
                                        {{ $booking->goBarberShop->barbershop_name ?? '-' }}
                                    </td>

                                    {{-- Nama layanan dari relasi service. --}}
                                    <td>
                                        {{ $booking->service->service_name ?? '-' }}
                                    </td>

                                    {{-- Nama barber dari relasi barber. --}}
                                    <td>
                                        {{ $booking->barber->barber_name ?? '-' }}
                                    </td>

                                    {{-- Format tanggal booking. --}}
                                    <td>
                                        {{ $booking->booking_date?->format('d-m-Y') ?? '-' }}
                                    </td>

                                    {{-- Jam booking sesuai time_slot. --}}
                                    <td>{{ $booking->time_slot }}</td>

                                    {{-- Status booking. --}}
                                    <td>
                                        @php
                                            $statusClass = match ($booking->status) {
                                                'pending' => 'warning',
                                                'confirmed' => 'success',
                                                'completed' => 'primary',
                                                'cancelled' => 'danger',
                                                default => 'secondary',
                                            };
                                            $statusLabel = match ($booking->status) {
                                                'pending' => 'Menunggu',
                                                'confirmed' => 'Dikonfirmasi',
                                                'completed' => 'Selesai',
                                                'cancelled' => 'Dibatalkan',
                                                default => ucfirst($booking->status),
                                            };
                                        @endphp

                                        <span class="badge bg-{{ $statusClass }}">
                                            {{ $statusLabel }}
                                        </span>

                                        @if ($booking->status === 'cancelled' && $booking->cancellation_reason)
                                            <div class="small mt-1">Alasan: {{ $booking->cancellation_reason }}</div>
                                        @endif

                                        @if ($showCompletionAction)
                                            <form
                                                action="{{ route('owner.booking.complete', $booking->booking_id) }}"
                                                method="POST"
                                                class="mt-2"
                                            >
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-primary">
                                                    Tandai Selesai
                                                </button>
                                            </form>
                                        @endif
                                    </td>

                                    <td class="text-nowrap">
                                        @forelse ($booking->availableStatusTransitions() as $nextStatus)
                                            @php
                                                $actionLabel = match ($nextStatus) {
                                                    'confirmed' => 'Konfirmasi',
                                                    'completed' => 'Selesaikan',
                                                    'cancelled' => 'Batalkan',
                                                };
                                                $actionClass = match ($nextStatus) {
                                                    'confirmed' => 'btn-success',
                                                    'completed' => 'btn-primary',
                                                    'cancelled' => 'btn-danger',
                                                };
                                            @endphp

                                            <form
                                                action="{{ route('owner.booking.status.update', $booking->booking_id) }}"
                                                method="POST"
                                                class="d-inline-block me-1"
                                                @if ($nextStatus === 'cancelled')
                                                    onsubmit="return confirm('Yakin ingin membatalkan reservasi ini?')"
                                                @endif
                                            >
                                                @csrf
                                                @method('PATCH')
                                                <input
                                                    type="hidden"
                                                    name="status"
                                                    value="{{ $nextStatus }}"
                                                >
                                                <button
                                                    type="submit"
                                                    class="btn btn-sm {{ $actionClass }}"
                                                    aria-label="Ubah status booking {{ $booking->booking_id }} menjadi {{ $nextStatus }}"
                                                >
                                                    {{ $actionLabel }}
                                                </button>
                                            </form>
                                        @empty
                                            <span class="text-muted">Tidak ada aksi</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

        </div>
    </div>
</div>
@endsection
