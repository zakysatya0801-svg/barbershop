
<section class="services-section">
    <h2>Layanan Barbershop</h2>
    <p>Pilih layanan yang ingin kamu nikmati.</p>

    <div class="services-list">
        @forelse ($barbershop->services->where('is_available', true) as $service)
            <div class="service-item">
                <h3>{{ $service->service_name }}</h3>

                <p>
                    {{ $service->description ?? 'Layanan barbershop profesional.' }}
                </p>

                <strong>
                    Rp{{ number_format($service->price, 0, ',', '.') }}
                </strong>

                <span>{{ $service->duration }} menit</span>
            </div>
        @empty
            <p>Belum ada layanan yang tersedia di barbershop ini.</p>
        @endforelse
    </div>
</section>

<section class="barbers-section">
    <h2>Barber Barbershop</h2>
    <p>Kenali barber yang siap melayani kamu.</p>

    <div class="barbers-list">
        @forelse ($barbershop->barbers as $barber)
            <div class="barber-item">
                @if ($barber->photo)
                    <img
                        src="{{ asset('storage/' . $barber->photo) }}"
                        alt="Foto {{ $barber->barber_name }}"
                        width="64"
                        height="64"
                        loading="lazy"
                    >
                @endif

                <h3>{{ $barber->barber_name }}</h3>
                <p>{{ $barber->specialty }}</p>
            </div>
        @empty
            <p>Belum ada barber yang terdaftar di barbershop ini.</p>
        @endforelse
    </div>
</section>
