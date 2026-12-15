@extends('layouts.owner-adminlte')

@section('title', 'Langganan')
@section('page-heading', 'Langganan GoBarber')
@section('breadcrumb', 'Langganan')

@section('content')
<!-- menampilkan status langganan, tanggal berakhir, dan pemberitahuan jika bukti pembayaran sedang menunggu admin -->
    @if ($activeSubscription)
        @php
            $isExpiringSoon = $activeSubscription->ends_at->lessThanOrEqualTo(now()->addDays(7));
        @endphp

        <div class="alert {{ $isExpiringSoon ? 'alert-warning' : 'alert-success' }}" role="status">
            @if ($activeSubscription->is_trial)
                Uji coba gratis 30 hari aktif
            @elseif ($activeSubscription->is_transition)
                Masa transisi gratis untuk owner lama aktif
            @else
                Langganan Anda aktif
            @endif
            sampai <strong>{{ $activeSubscription->ends_at->format('d-m-Y') }}</strong>.

            @if ($isExpiringSoon)
                Pilih perpanjangan sekarang agar akses owner dan booking tidak terhenti.
            @endif
        </div>
    @else
        <div class="alert alert-danger" role="alert">
            Langganan tidak aktif. Akses fitur owner dan booking akan aktif kembali setelah pembayaran dikonfirmasi admin.
        </div>
    @endif

    @if ($pendingSubscription)
        <div class="alert alert-info" role="status">
            Bukti pembayaran tanggal
            {{ $pendingSubscription->created_at->copy()->setTimezone('Asia/Jakarta')->format('d-m-Y H:i') }}
            sedang menunggu konfirmasi admin.
        </div>
    @endif
<!-- menampilkan paket bulanan, harga, QRIS, serta instruksi pembayaran -->
    <div class="card mb-4">
        <div class="card-header">
            <h2 class="h5 mb-0">Paket Bulanan</h2>
        </div>
        <div class="card-body">
            <p class="display-6 fw-semibold mb-1">
                Rp{{ number_format($monthlyPrice, 0, ',', '.') }}<small class="fs-6 fw-normal"> / bulan</small>
            </p>
            <p>
                Booking pelanggan tidak dikenai potongan GoBarber; seluruh pendapatan booking menjadi hak owner.
            </p>

            @if ($qrisImageUrl)
                <div class="mb-3">
                    <p class="fw-semibold mb-2">Bayar melalui QRIS GoBarber:</p>
                    <img
                        src="{{ $qrisImageUrl }}"
                        alt="QRIS pembayaran langganan GoBarber"
                        class="img-fluid border rounded p-2"
                        style="max-width: 280px"
                    >
                    <p class="small text-body-secondary mt-2 mb-0">
                        Transfer tepat Rp{{ number_format($monthlyPrice, 0, ',', '.') }}, lalu unggah bukti pembayaran.
                    </p>
                </div>
            @else
                <div class="alert alert-warning" role="alert">
                    QRIS GoBarber belum tersedia. Silakan hubungi admin sebelum melakukan pembayaran.
                </div>
            @endif
<!-- menampilkan formulir unggah bukti; formulir disembunyikan saat pengajuan lain masih menunggu konfirmasi -->
            @if (! $pendingSubscription && $qrisImageUrl)
                <form action="{{ route('owner.subscription.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf

                    <div class="mb-3">
                        <label for="payment-proof" class="form-label">Bukti pembayaran</label>
                        <input
                            id="payment-proof"
                            type="file"
                            name="payment_proof"
                            accept=".jpg,.jpeg,.png,.webp"
                            class="form-control @error('payment_proof') is-invalid @enderror"
                            required
                        >
                        @error('payment_proof')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">JPG, PNG, atau WEBP, maksimal 5 MB.</div>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        Kirim bukti pembayaran untuk berlangganan
                    </button>
                </form>
            @endif
        </div>
    </div>
<!-- menampilkan riwayat, status, masa aktif, dan catatan penolakan -->
    <div class="card">
        <div class="card-header">
            <h2 class="h5 mb-0">Riwayat Langganan</h2>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-striped align-middle mb-0">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Paket</th>
                        <th>Biaya</th>
                        <th>Status</th>
                        <th>Masa aktif</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($subscriptions as $subscription)
                        <tr>
                            <td>{{ $subscription->created_at->format('d-m-Y') }}</td>
                            <td>{{ $subscription->is_trial ? 'Uji coba gratis' : ($subscription->is_transition ? 'Masa transisi' : 'Bulanan') }}</td>
                            <td>Rp{{ number_format((float) $subscription->amount, 0, ',', '.') }}</td>
                            <td>
                                @if ($subscription->status === 'active' && $subscription->ends_at?->isPast())
                                    Kedaluwarsa
                                @else
                                    {{ match ($subscription->status) {
                                        'active' => 'Aktif',
                                        'pending' => 'Menunggu konfirmasi',
                                        'rejected' => 'Ditolak',
                                        default => ucfirst($subscription->status),
                                    } }}
                                @endif
                            </td>
                            <td>
                                @if ($subscription->starts_at && $subscription->ends_at)
                                    {{ $subscription->starts_at->format('d-m-Y') }}
                                    - {{ $subscription->ends_at->format('d-m-Y') }}
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $subscription->rejection_reason ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-body-secondary">
                                Belum ada riwayat langganan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
