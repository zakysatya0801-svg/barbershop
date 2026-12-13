@extends('layouts.adminlte')

@section('title', 'Langganan Owner')
@section('page-heading', 'Langganan Owner')

@section('content')
    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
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

    <div class="card mb-4">
        <div class="card-header">
            <h2 class="h5 mb-0">QRIS Pembayaran Langganan</h2>
        </div>
        <div class="card-body">
            @if ($qrisImageUrl)
                <img
                    src="{{ $qrisImageUrl }}"
                    alt="QRIS GoBarber"
                    class="img-fluid border rounded p-2 mb-3"
                    style="max-width: 280px"
                >
            @else
                <p class="text-body-secondary">
                    QRIS belum diatur. Owner belum dapat mengirim pembayaran sampai gambar QRIS diunggah.
                </p>
            @endif

            <form
                action="{{ route('admin.subscriptions.qris.update') }}"
                method="POST"
                enctype="multipart/form-data"
            >
                @csrf
                <div class="mb-3">
                    <label for="qris-image" class="form-label">Gambar QRIS (PNG atau JPEG, maksimal 5 MB)</label>
                    <input
                        id="qris-image"
                        type="file"
                        name="qris_image"
                        accept=".png,.jpg,.jpeg"
                        class="form-control"
                        required
                    >
                </div>
                <button type="submit" class="btn btn-primary">
                    {{ $qrisImageUrl ? 'Perbarui QRIS' : 'Unggah QRIS' }}
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="h5 mb-0">Pembayaran Menunggu Konfirmasi</h2>
        </div>
        <div class="card-body">
            @forelse ($pendingSubscriptions as $subscription)
                @php
                    $proofUrl = route('admin.subscriptions.proof', [
                        'ownerSubscription' => $subscription,
                        'v' => $subscription->updated_at->timestamp,
                    ]);
                @endphp

                <section class="border rounded p-3 mb-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                        <div>
                            <h3 class="h6 mb-1">{{ $subscription->owner->nama_owners }}</h3>
                            <div class="text-body-secondary">{{ $subscription->owner->email }}</div>
                        </div>
                        <div class="text-end">
                            <strong>Rp{{ number_format($monthlyPrice, 0, ',', '.') }}</strong>
                            <div class="small text-body-secondary">
                                {{ $subscription->created_at->copy()->setTimezone('Asia/Jakarta')->format('d-m-Y H:i') }}
                            </div>
                        </div>
                    </div>

                    <a
                        href="{{ $proofUrl }}"
                        target="_blank"
                        rel="noopener"
                        class="d-inline-flex flex-column align-items-start text-decoration-none mb-3"
                    >
                        <img
                            src="{{ $proofUrl }}"
                            alt="Pratinjau bukti pembayaran {{ $subscription->owner->nama_owners }}"
                            class="img-thumbnail mb-2"
                            style="max-width: 320px; max-height: 320px; object-fit: contain"
                        >
                        <span class="btn btn-outline-secondary btn-sm">
                            Lihat bukti pembayaran ukuran penuh
                        </span>
                    </a>

                    <div class="d-flex flex-wrap align-items-end gap-2">
                        <form
                            action="{{ route('admin.subscriptions.approve', $subscription) }}"
                            method="POST"
                        >
                            @csrf
                            <button type="submit" class="btn btn-success">
                                Konfirmasi pembayaran
                            </button>
                        </form>

                        <form
                            action="{{ route('admin.subscriptions.reject', $subscription) }}"
                            method="POST"
                            class="d-flex flex-wrap gap-2"
                        >
                            @csrf
                            <input
                                type="text"
                                name="rejection_reason"
                                class="form-control"
                                placeholder="Alasan penolakan"
                                aria-label="Alasan penolakan"
                                maxlength="500"
                                required
                            >
                            <button type="submit" class="btn btn-outline-danger">
                                Tolak
                            </button>
                        </form>
                    </div>
                </section>
            @empty
                <p class="text-body-secondary mb-0">
                    Tidak ada pembayaran yang menunggu konfirmasi.
                </p>
            @endforelse
        </div>
    </div>
@endsection
