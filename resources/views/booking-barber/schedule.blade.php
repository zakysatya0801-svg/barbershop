
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pilih Barber & Jadwal - GoBarber</title>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: #f3f5f7;
            color: #101828;
        }

        .navbar {
            height: 62px;
            background: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 5.2%;
        }

        .logo {
            font-size: 21px;
            font-weight: 800;
            color: #090d19;
            text-decoration: none;
        }

        .navbar a:last-child {
            font-size: 13px;
            color: #101828;
            text-decoration: none;
        }

        .page-heading {
            background: #eef0f3;
            padding: 35px 5.2%;
        }

        .step-label {
            color: #c47b00;
            font-size: 11px;
            font-weight: 800;
            margin-bottom: 10px;
        }

        .page-heading h1 {
            font-size: 27px;
            margin-bottom: 8px;
        }

        .page-heading p {
            color: #7b8492;
            font-size: 13px;
        }

        .steps {
            display: flex;
            justify-content: center;
            align-items: center;
            max-width: 850px;
            margin: 32px auto 0;
        }

        .step {
            flex: 1;
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .step-circle {
            width: 36px;
            height: 36px;
            background: #090d19;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 9px;
            font-size: 13px;
            font-weight: 700;
        }

        .step.done .step-circle,
        .step.active .step-circle {
            background: #ffa500;
            color: #090d19;
        }

        .step-name {
            font-size: 12px;
            font-weight: 700;
        }

        .content {
            max-width: 1140px;
            margin: 30px auto;
            padding: 0 20px;
            display: grid;
            grid-template-columns: 1.7fr .9fr;
            gap: 25px;
            align-items: start;
        }

        .card {
            background: white;
            border-radius: 18px;
            padding: 25px;
        }

        .section-label {
            color: #c47b00;
            font-size: 11px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .card h2 {
            font-size: 18px;
            margin-bottom: 8px;
        }

        .section-description {
            color: #89919e;
            font-size: 12px;
            margin-bottom: 23px;
        }

        .barber-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .barber-option {
            display: block;
            cursor: pointer;
        }

        .barber-option input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .barber-box {
            display: flex;
            align-items: center;
            gap: 13px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 13px;
            transition: .2s;
            min-height: 91px;
        }

        .barber-option input:checked + .barber-box {
            border: 2px solid #ffa500;
            background: #fffaf0;
        }

        .barber-option input:focus-visible + .barber-box {
            outline: 3px solid rgba(255,165,0,.3);
        }

        .barber-photo {
            width: 58px;
            height: 58px;
            border-radius: 50%;
            object-fit: cover;
            background: #eef0f3;
            flex-shrink: 0;
        }

        .barber-initial {
            width: 58px;
            height: 58px;
            border-radius: 50%;
            background: #eef0f3;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 19px;
            color: #475467;
            flex-shrink: 0;
        }

        .barber-name {
            font-size: 13px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .barber-specialty {
            color: #89919e;
            font-size: 11px;
        }

        .selected-check {
            margin-left: auto;
            color: #d97706;
            font-size: 18px;
            font-weight: 800;
        }

        .schedule-section {
            margin-top: 30px;
            border-top: 1px solid #edf0f2;
            padding-top: 25px;
        }

        .form-group {
            margin-bottom: 19px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 9px;
        }

        .form-control {
            width: 100%;
            padding: 13px;
            border: 1px solid #dfe3e8;
            border-radius: 9px;
            font-family: inherit;
            font-size: 13px;
            background: white;
            color: #101828;
        }

        .form-control:focus {
            outline: none;
            border-color: #ffa500;
            box-shadow: 0 0 0 3px rgba(255,165,0,.12);
        }

        .error-message {
            color: #dc2626;
            font-size: 12px;
            margin-top: 7px;
        }

        .slot-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .slot-button {
            padding: 10px 13px;
            border: 1px solid #dfe3e8;
            border-radius: 9px;
            background: white;
            color: #101828;
            font: inherit;
            cursor: pointer;
        }

        .slot-button[aria-pressed="true"] {
            border-color: #ffa500;
            background: #fffaf0;
            font-weight: 700;
        }

        .btn-next:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        .summary-card {
            position: sticky;
            top: 20px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 14px 0;
            border-bottom: 1px solid #edf0f2;
            font-size: 12px;
        }

        .summary-row span:first-child {
            color: #89919e;
        }

        .summary-row strong {
            text-align: right;
            font-size: 12px;
        }

        .service-summary {
            padding: 12px 0;
            border-bottom: 1px solid #edf0f2;
        }

        .service-summary-name {
            font-size: 12px;
            font-weight: 700;
        }

        .service-summary-detail {
            display: flex;
            justify-content: space-between;
            color: #89919e;
            font-size: 11px;
            margin-top: 5px;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 23px 0;
        }

        .total-row span {
            font-size: 13px;
        }

        .total-row strong {
            font-size: 21px;
        }

        .btn-next {
            display: block;
            width: 100%;
            border: none;
            border-radius: 30px;
            background: #090d19;
            color: white;
            padding: 16px;
            font-family: inherit;
            font-weight: 800;
            font-size: 13px;
            cursor: pointer;
        }

        .btn-next:hover {
            background: #252b3b;
        }

        .btn-back {
            display: block;
            text-align: center;
            color: #667085;
            text-decoration: none;
            font-size: 12px;
            margin-top: 15px;
        }

        .empty-state {
            color: #89919e;
            padding: 20px 0;
            font-size: 13px;
        }

        @media (max-width: 800px) {
            .content {
                grid-template-columns: 1fr;
            }

            .summary-card {
                position: static;
            }
        }

        @media (max-width: 550px) {
            .barber-list {
                grid-template-columns: 1fr;
            }

            .page-heading h1 {
                font-size: 22px;
            }

            .page-heading {
                padding: 28px 20px;
            }

            .step-name {
                font-size: 10px;
            }

            .card {
                padding: 19px;
            }
        }
    </style>
</head>

<body>

    <!-- NAVBAR -->
    <nav class="navbar">
        <a href="{{ route('home') }}" class="logo">✂ GoBarber</a>
        <a href="{{ route('shops.explore') }}">Jelajah Barbershop</a>
    </nav>

    <!-- HEADER DAN STEPPER -->
    <section class="page-heading">
        <div class="step-label">LANGKAH 2 DARI 3</div>

        <h1>Pilih Barber & Jadwal</h1>

        <p>
            Pilih barber favorit dan tentukan waktu kunjunganmu di
            {{ $barbershop->barbershop_name }}.
        </p>

        <div class="steps">
            <div class="step done">
                <div class="step-circle">✓</div>
                <div class="step-name">Pilih Layanan</div>
            </div>

            <div class="step active">
                <div class="step-circle">2</div>
                <div class="step-name">Barber & Jadwal</div>
            </div>

            <div class="step">
                <div class="step-circle">3</div>
                <div class="step-name">Pembayaran</div>
            </div>
        </div>
    </section>

    <!-- KONTEN -->
    <main class="content">

        <section class="card">

            <div class="section-label">PILIH BARBER</div>
            <h2>Siapa yang akan melayani kamu?</h2>
            <p class="section-description">
                Pilih salah satu barber yang tersedia di barbershop ini.
            </p>

            @if ($errors->any())
                <div style="background:#fee2e2;color:#991b1b;padding:13px;border-radius:9px;margin-bottom:18px;font-size:12px;">
                    <strong>Periksa kembali pilihanmu:</strong>
                    <ul style="padding-left:20px;margin-top:6px;">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form id="booking-schedule-form"
                  action="{{ route('booking.schedule.store', $barbershop->go_barbershop_id) }}"
                  method="POST">
                @csrf

                <div class="barber-list">

                    @forelse ($barbers as $barber)
                        <label class="barber-option">
                            <input
                                type="radio"
                                name="barber_id"
                                value="{{ $barber->barber_id }}"
                                {{ (string) old('barber_id') === (string) $barber->barber_id ? 'checked' : '' }}
                                required
                            >

                            <div class="barber-box">

                                @if ($barber->photo)
                                    <img
                                        src="{{ $barber->photo }}"
                                        alt="{{ $barber->barber_name }}"
                                        class="barber-photo"
                                    >
                                @else
                                    <div class="barber-initial">
                                        {{ strtoupper(substr($barber->barber_name, 0, 1)) }}
                                    </div>
                                @endif

                                <div>
                                    <div class="barber-name">
                                        {{ $barber->barber_name }}
                                    </div>

                                    <div class="barber-specialty">
                                        {{ $barber->specialty ?: 'Barber profesional' }}
                                    </div>
                                </div>

                                <span class="selected-check">✓</span>
                            </div>
                        </label>
                    @empty
                        <div class="empty-state">
                            Belum ada barber terdaftar di barbershop ini.
                        </div>
                    @endforelse

                </div>

                <!-- PILIH TANGGAL DAN JAM -->
                <div class="schedule-section">

                    <div class="section-label">PILIH JADWAL</div>
                    <h2>Tentukan waktu kunjungan</h2>

                    <p class="section-description">
                        Pilih tanggal dan jam yang kamu inginkan.
                    </p>

                    <div class="form-group">
                        <label for="booking_date">Tanggal Booking</label>

                        <input
                            type="date"
                            id="booking_date"
                            name="booking_date"
                            class="form-control"
                            value="{{ old('booking_date') }}"
                            min="{{ now()->toDateString() }}"
                            required
                        >

                        @error('booking_date')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="form-group">
                        <label for="booking_time">Jam Booking</label>

                        <input
                            type="hidden"
                            id="booking_time"
                            name="booking_time"
                            value="{{ old('booking_time') }}"
                        >

                        <div id="availability-message" role="status" aria-live="polite">
                            Pilih barber dan tanggal untuk melihat slot yang tersedia.
                        </div>
                        <div id="availability-slots" class="slot-list"></div>

                        @error('booking_time')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>

                </div>

                <button id="booking-submit" type="submit" class="btn-next" disabled>
                    Lanjut ke Pembayaran →
                </button>

                <a href="{{ route('booking', $barbershop->go_barbershop_id) }}"
                   class="btn-back">
                    ← Kembali Pilih Layanan
                </a>

            </form>
        </section>

        <!-- RINGKASAN -->
        <aside class="card summary-card">

            <div class="section-label">RINGKASAN PESANAN</div>
            <h2>Rincian Reservasi</h2>

            <div class="summary-row">
                <span>Barbershop</span>
                <strong>{{ $barbershop->barbershop_name }}</strong>
            </div>

            <div style="padding-top:15px;">
                <div style="font-size:12px;font-weight:700;margin-bottom:5px;">
                    Layanan Dipilih
                </div>

                @foreach ($services as $service)
                    <div class="service-summary">
                        <div class="service-summary-name">
                            {{ $service->service_name }}
                        </div>

                        <div class="service-summary-detail">
                            <span>{{ $service->duration }} menit</span>
                            <strong>
                                Rp{{ number_format($service->price, 0, ',', '.') }}
                            </strong>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="summary-row">
                <span>Jumlah Layanan</span>
                <strong>{{ $services->count() }} layanan</strong>
            </div>

            <div class="summary-row">
                <span>Total Durasi</span>
                <strong>{{ $services->sum('duration') }} menit</strong>
            </div>

            <div class="total-row">
                <span>Total Pembayaran</span>
                <strong>
                    Rp{{ number_format($services->sum('price'), 0, ',', '.') }}
                </strong>
            </div>

            <p style="font-size:11px;color:#89919e;line-height:1.6;">
                Pastikan barber, tanggal, dan jam yang kamu pilih sudah benar.
            </p>

        </aside>

        <div
            id="booking-availability-config"
            data-availability-base-url="{{ url('/api/barbershops/'.$barbershop->go_barbershop_id.'/barbers') }}"
            data-barbershop-id="{{ (int) $barbershop->go_barbershop_id }}"
            data-service-id="{{ (int) $services->first()->service_id }}"
            data-old-start-time="{{ old('booking_time') }}"
            hidden
        ></div>

    </main>

    <script>
        (() => {
            const form = document.getElementById('booking-schedule-form');
            const availabilityConfig = document.getElementById('booking-availability-config');
            if (!form || !availabilityConfig) {
                return;
            }

            const dateInput = document.getElementById('booking_date');
            const timeInput = document.getElementById('booking_time');
            const slotsContainer = document.getElementById('availability-slots');
            const message = document.getElementById('availability-message');
            const submitButton = document.getElementById('booking-submit');
            const barberInputs = Array.from(
                form.querySelectorAll('input[name="barber_id"]')
            );
            const availabilityBaseUrl = availabilityConfig.dataset.availabilityBaseUrl;
            const barbershopId = Number(availabilityConfig.dataset.barbershopId);
            const serviceId = Number(availabilityConfig.dataset.serviceId);
            const oldStartTime = availabilityConfig.dataset.oldStartTime ?? '';
            let requestId = 0;

            function selectedBarberId() {
                return barberInputs.find((input) => input.checked)?.value ?? '';
            }

            function selectSlot(slot, button) {
                timeInput.value = slot.start_time;
                slotsContainer.querySelectorAll('.slot-button').forEach((item) => {
                    item.setAttribute('aria-pressed', String(item === button));
                });
                submitButton.disabled = false;
                message.textContent = `Slot dipilih: ${slot.start_time}–${slot.end_time}`;
            }

            async function loadAvailability() {
                const currentRequestId = ++requestId;
                const barberId = selectedBarberId();
                const date = dateInput.value;
                timeInput.value = '';
                slotsContainer.replaceChildren();
                submitButton.disabled = true;

                if (!barberId || !date) {
                    message.textContent = 'Pilih barber dan tanggal untuk melihat slot yang tersedia.';
                    return;
                }

                message.textContent = 'Memuat slot dari jadwal aktif barber...';
                const url = new URL(
                    `${availabilityBaseUrl}/${encodeURIComponent(barberId)}/availability`,
                    window.location.origin
                );
                url.searchParams.set('date', date);
                url.searchParams.set('service_id', String(serviceId));

                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' }
                    });
                    const payload = await response.json();
                    const data = payload?.data;

                    if (
                        !response.ok ||
                        payload?.success !== true ||
                        !Array.isArray(data?.slots) ||
                        Number(data.barbershop_id) !== barbershopId ||
                        Number(data.barber_id) !== Number(barberId) ||
                        Number(data.service_id) !== serviceId ||
                        data.date !== date
                    ) {
                        throw new Error('Respons availability tidak valid.');
                    }

                    if (currentRequestId !== requestId) {
                        return;
                    }

                    if (data.slots.length === 0) {
                        message.textContent =
                            'Tidak ada slot pada tanggal ini. Shift mungkin tidak aktif, sudah penuh, atau durasi layanan tidak muat.';
                        return;
                    }

                    message.textContent = 'Pilih salah satu slot yang tersedia.';
                    data.slots.forEach((slot) => {
                        if (
                            typeof slot?.start_time !== 'string' ||
                            typeof slot?.end_time !== 'string'
                        ) {
                            throw new Error('Format slot availability tidak valid.');
                        }

                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'slot-button';
                        button.textContent = `${slot.start_time}–${slot.end_time}`;
                        button.setAttribute('aria-pressed', 'false');
                        button.addEventListener('click', () => selectSlot(slot, button));
                        slotsContainer.append(button);

                        if (slot.start_time === oldStartTime) {
                            selectSlot(slot, button);
                        }
                    });
                } catch {
                    if (currentRequestId !== requestId) {
                        return;
                    }

                    timeInput.value = '';
                    slotsContainer.replaceChildren();
                    submitButton.disabled = true;
                    message.textContent =
                        'Slot gagal dimuat. Periksa koneksi lalu pilih ulang tanggal atau barber.';
                }
            }

            barberInputs.forEach((input) => {
                input.addEventListener('change', loadAvailability);
            });
            dateInput.addEventListener('change', loadAvailability);
            form.addEventListener('submit', (event) => {
                if (!timeInput.value) {
                    event.preventDefault();
                    message.textContent = 'Pilih slot dari daftar availability sebelum melanjutkan.';
                }
            });

            if (selectedBarberId() && dateInput.value) {
                loadAvailability();
            }
        })();
    </script>

</body>
</html>
