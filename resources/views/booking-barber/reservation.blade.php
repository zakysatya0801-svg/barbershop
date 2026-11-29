@extends('layouts.customer')

@section('title', 'Cek Reservasi - GoBarber')

@section('content')
<style>
    .reservation-page { max-width:760px; margin:auto; padding:45px 20px; }
    .reservation-card { background:#fff; border:1px solid #e8eaee; border-radius:18px; padding:28px; margin-bottom:18px; }
    .reservation-card h1,.reservation-card h2 { margin:0 0 10px; }
    .reservation-card p { color:#687080; line-height:1.7; }
    .reservation-form { display:grid; gap:14px; margin-top:20px; }
    .reservation-form label { display:block; font-size:13px; font-weight:700; margin-bottom:6px; }
    .reservation-form input,.reservation-form textarea { width:100%; padding:12px; border:1px solid #d0d5dd; border-radius:9px; font:inherit; }
    .reservation-form textarea { min-height:90px; resize:vertical; }
    .reservation-detail { display:grid; gap:10px; margin-top:18px; }
    .reservation-row { display:flex; justify-content:space-between; gap:16px; padding:10px 0; border-bottom:1px solid #edf0f2; font-size:13px; }
    .reservation-row span { color:#78808e; }
    .reservation-alert { padding:13px 15px; border-radius:10px; margin-bottom:15px; font-size:13px; }
    .reservation-alert.success { background:#e9f8ef; color:#18794e; }
    .reservation-alert.error { background:#fff0f0; color:#b42318; }
    .reservation-button { border:0; border-radius:9px; padding:13px 18px; background:#101828; color:white; font:inherit; font-weight:700; cursor:pointer; }
    .reservation-button.cancel { background:#b42318; }
</style>

<main class="reservation-page">
    <section class="reservation-card">
        <h1>Cek Reservasi</h1>
        <p>Masukkan kode booking dari QR reservasi.</p>

        @if (session('success'))
            <div class="reservation-alert success">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="reservation-alert error">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form action="{{ route('booking.reservation.lookup') }}" method="POST" class="reservation-form">
            @csrf
            <div>
                <label for="booking_code">Kode booking</label>
                <input
                    type="text"
                    id="booking_code"
                    name="booking_code"
                    value="{{ old('booking_code', $bookingCode) }}"
                    placeholder="Contoh: GB-A1B2C3D4"
                    maxlength="35"
                    required
                >
            </div>
            <button type="submit" class="reservation-button">Cari Reservasi</button>
        </form>
    </section>

    @if ($notFound)
        <div class="reservation-alert error">
            Reservasi tidak ditemukan. Periksa kembali kode booking.
        </div>
    @endif

    @if ($reservations->isNotEmpty())
        @php
            $reservation = $reservations->first();
            $statusLabel = match ($reservation->status) {
                'pending' => 'Menunggu verifikasi',
                'confirmed' => 'Dikonfirmasi',
                'cancelled' => 'Dibatalkan',
                'completed' => 'Selesai',
                default => ucfirst($reservation->status),
            };
        @endphp

        <section class="reservation-card">
            <h2>Detail Reservasi</h2>
            <div class="reservation-detail">
                <div class="reservation-row">
                    <span>Kode booking</span>
                    <strong>{{ $reservation->booking_code }}</strong>
                </div>
                <div class="reservation-row">
                    <span>Barbershop</span>
                    <strong>{{ $reservation->goBarberShop->barbershop_name }}</strong>
                </div>
                <div class="reservation-row">
                    <span>Barber</span>
                    <strong>{{ $reservation->barber->barber_name }}</strong>
                </div>
                <div class="reservation-row">
                    <span>Jadwal</span>
                    <strong>{{ $reservation->booking_date->format('d-m-Y') }} · {{ $reservation->time_slot }}</strong>
                </div>
                <div class="reservation-row">
                    <span>Status</span>
                    <strong>{{ $statusLabel }}</strong>
                </div>
                @foreach ($reservations as $item)
                    <div class="reservation-row">
                        <span>Layanan</span>
                        <strong>{{ $item->service->service_name }}</strong>
                    </div>
                @endforeach
                @if ($reservation->cancellation_reason)
                    <div class="reservation-row">
                        <span>Alasan pembatalan</span>
                        <strong>{{ $reservation->cancellation_reason }}</strong>
                    </div>
                @endif
            </div>

            @if ($canCancel)
                <form action="{{ route('booking.reservation.cancel') }}" method="POST" class="reservation-form">
                    @csrf
                    <input type="hidden" name="booking_code" value="{{ $reservation->booking_code }}">
                    <div>
                        <label for="cancellation_reason">Alasan pembatalan</label>
                        <textarea
                            id="cancellation_reason"
                            name="cancellation_reason"
                            maxlength="500"
                            required
                        >{{ old('cancellation_reason') }}</textarea>
                    </div>
                    <button type="submit" class="reservation-button cancel">
                        Batalkan Booking
                    </button>
                </form>
            @endif
        </section>
    @endif
</main>
@endsection
