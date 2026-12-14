@extends('layouts.adminlte')

@section('title', 'Dashboard Admin')
@section('page-heading', 'Dashboard Admin')

@section('content')
    <style>
        .dashboard-filter,
        .dashboard-card,
        .chart-card,
        .data-card {
            border: 0;
            border-radius: 14px;
            box-shadow: 0 2px 12px rgba(16, 24, 40, .06);
        }

        .dashboard-filter .form-label {
            font-size: .82rem;
            font-weight: 600;
        }

        .dashboard-card {
            min-height: 132px;
        }

        .dashboard-card .metric-icon {
            width: 42px;
            height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-size: 1.2rem;
        }

        .dashboard-card .metric-label {
            color: #667085;
            font-size: .82rem;
        }

        .dashboard-card .metric-value {
            color: #101828;
            font-size: 1.55rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .chart-card .card-body {
            min-height: 310px;
        }

        .chart-wrap {
            height: 245px;
            position: relative;
        }

        @media (max-width: 575.98px) {
            .chart-card .card-body {
                min-height: 285px;
            }

            .chart-wrap {
                height: 220px;
            }
        }
    </style>

    @if (session('status'))
        <div class="alert alert-success" role="status">
            {{ session('status') }}
        </div>
    @endif

    <div class="card dashboard-filter mb-4" id="dashboard-store-filter">
        <div class="card-body">
            <form action="{{ route('admin.dashboard') }}" method="GET"
                  class="row g-3 align-items-end">
                <div class="col-12 col-md-6">
                    <label for="barbershop_id" class="form-label">Toko</label>
                    <select id="barbershop_id" name="barbershop_id" class="form-select"
                            @disabled($barbershops->isEmpty())>
                        @foreach ($barbershops as $barbershop)
                            <option
                                value="{{ $barbershop->go_barbershop_id }}"
                                @selected($selectedBarbershop?->go_barbershop_id === $barbershop->go_barbershop_id)
                            >
                                {{ $barbershop->barbershop_name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label for="period" class="form-label">Periode grafik</label>
                    <select id="period" name="period" class="form-select">
                        <option value="daily" @selected($period === 'daily')>Harian · 7 hari</option>
                        <option value="weekly" @selected($period === 'weekly')>Mingguan · 8 minggu</option>
                        <option value="monthly" @selected($period === 'monthly')>Bulanan · 12 bulan</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-funnel me-1" aria-hidden="true"></i>
                        Terapkan
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if ($selectedBarbershop === null)
        <div class="alert alert-info" role="status">
            Belum ada toko yang terdaftar untuk ditampilkan.
        </div>
    @else
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <h4 class="mb-1">{{ $selectedBarbershop->barbershop_name }}</h4>
                <p class="text-body-secondary mb-0">Ringkasan data toko yang dipilih.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.barbershops.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-shop me-1" aria-hidden="true"></i>
                    Data Barbershop
                </a>
                <a href="{{ route('admin.barbers.index', ['barbershop_id' => $selectedBarbershop->go_barbershop_id]) }}"
                   class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-person-badge me-1" aria-hidden="true"></i>
                    Data Barber
                </a>
                <a href="{{ route('admin.services.index', ['barbershop_id' => $selectedBarbershop->go_barbershop_id]) }}"
                   class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-scissors me-1" aria-hidden="true"></i>
                    Data Layanan
                </a>
                <a href="{{ route('admin.bookings.index', ['barbershop_id' => $selectedBarbershop->go_barbershop_id]) }}"
                   class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>
                    Data Booking
                </a>
                <a href="{{ route('admin.subscriptions.index') }}" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-credit-card me-1" aria-hidden="true"></i>
                    Kelola Langganan QRIS
                </a>
            </div>
        </div>

        <div class="row g-3 mb-4">
            @foreach ([
                ['key' => 'bookings', 'label' => 'Total booking', 'value' => $stats['bookings'], 'icon' => 'bi-calendar2-check', 'color' => 'primary'],
                ['key' => 'today', 'label' => 'Booking hari ini', 'value' => $stats['today'], 'icon' => 'bi-calendar-day', 'color' => 'info'],
                ['key' => 'services', 'label' => 'Layanan tersedia', 'value' => $stats['services'], 'icon' => 'bi-scissors', 'color' => 'warning'],
                ['key' => 'barbers', 'label' => 'Total barber', 'value' => $stats['barbers'], 'icon' => 'bi-person-badge', 'color' => 'success'],
                ['key' => 'revenue', 'label' => 'Pendapatan periode', 'value' => 'Rp'.number_format($stats['revenue'], 0, ',', '.'), 'icon' => 'bi-cash-stack', 'color' => 'success'],
            ] as $metric)
                <div class="col-12 col-sm-6 col-xl">
                    <div class="card dashboard-card h-100">
                        <div class="card-body d-flex align-items-center gap-3">
                            <span class="metric-icon bg-{{ $metric['color'] }}-subtle text-{{ $metric['color'] }}">
                                <i class="bi {{ $metric['icon'] }}" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="metric-label">{{ $metric['label'] }}</div>
                                <div class="metric-value" data-stat="{{ $metric['key'] }}">{{ $metric['value'] }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="row g-3 mb-4">
            @foreach ([
                ['key' => 'pending', 'label' => 'Menunggu konfirmasi', 'value' => $stats['pending'], 'icon' => 'bi-hourglass-split', 'color' => 'warning'],
                ['key' => 'confirmed', 'label' => 'Dikonfirmasi', 'value' => $stats['confirmed'], 'icon' => 'bi-check-circle', 'color' => 'primary'],
                ['key' => 'completed', 'label' => 'Selesai', 'value' => $stats['completed'], 'icon' => 'bi-check2-all', 'color' => 'success'],
                ['key' => 'cancelled', 'label' => 'Dibatalkan', 'value' => $stats['cancelled'], 'icon' => 'bi-x-circle', 'color' => 'danger'],
            ] as $metric)
                <div class="col-6 col-xl-3">
                    <div class="card dashboard-card h-100">
                        <div class="card-body d-flex align-items-center gap-3">
                            <span class="metric-icon bg-{{ $metric['color'] }}-subtle text-{{ $metric['color'] }}">
                                <i class="bi {{ $metric['icon'] }}" aria-hidden="true"></i>
                            </span>
                            <div>
                                <div class="metric-label">{{ $metric['label'] }}</div>
                                <div class="metric-value" data-stat="{{ $metric['key'] }}">{{ $metric['value'] }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-6" data-chart-period="{{ $period }}"
                 data-chart-points="{{ count($charts['labels']) }}">
                <section class="card chart-card h-100">
                    <div class="card-header bg-white border-0 pt-3">
                        <h5 class="card-title mb-1">Tren booking</h5>
                        <p class="text-body-secondary small mb-0">Jumlah booking berdasarkan tanggal.</p>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap"><canvas id="booking-chart"
                            aria-label="Grafik jumlah booking berdasarkan tanggal"
                            role="img"></canvas></div>
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-6" data-chart-period="{{ $period }}"
                 data-chart-points="{{ count($charts['labels']) }}">
                <section class="card chart-card h-100">
                    <div class="card-header bg-white border-0 pt-3">
                        <h5 class="card-title mb-1">Tren pendapatan</h5>
                        <p class="text-body-secondary small mb-0">
                            Hanya pembayaran berstatus paid yang dihitung.
                        </p>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap"><canvas id="revenue-chart"
                            aria-label="Grafik pendapatan berdasarkan tanggal transaksi"
                            role="img"></canvas></div>
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-6">
                <section class="card chart-card h-100">
                    <div class="card-header bg-white border-0 pt-3">
                        <h5 class="card-title mb-1">Popularitas layanan</h5>
                        <p class="text-body-secondary small mb-0">Berdasarkan jumlah booking aktual.</p>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap"><canvas id="service-chart"
                            aria-label="Grafik popularitas layanan"
                            role="img"></canvas></div>
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-6">
                <section class="card chart-card h-100">
                    <div class="card-header bg-white border-0 pt-3">
                        <h5 class="card-title mb-1">Performa barber</h5>
                        <p class="text-body-secondary small mb-0">Jumlah booking per barber di toko ini.</p>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap"><canvas id="barber-chart"
                            aria-label="Grafik performa barber"
                            role="img"></canvas></div>
                    </div>
                </section>
            </div>
        </div>

        <p class="text-body-secondary small">
            Pendapatan dihitung dari transaksi bertanggal pada periode yang dipilih dan berstatus paid.
            Status booking mengikuti nilai: pending, confirmed, completed, dan cancelled.
        </p>
    @endif

    @if ($selectedBarbershop !== null)
        <div
            id="dashboard-chart-data"
            data-chart-data="{{ json_encode(
                $charts,
                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            ) }}"
            hidden
        ></div>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>
        <script>
            (() => {
                if (typeof Chart === 'undefined') {
                    document.querySelectorAll('.chart-wrap').forEach((container) => {
                        container.textContent = 'Grafik tidak dapat dimuat. Periksa koneksi lalu muat ulang halaman.';
                        container.classList.add('text-body-secondary', 'small');
                    });
                    return;
                }

                const chartDataElement = document.getElementById('dashboard-chart-data');
                if (!chartDataElement) {
                    return;
                }

                const chartData = JSON.parse(chartDataElement.dataset.chartData ?? '{}');
                const labels = chartData.labels ?? [];
                const bookingValues = chartData.bookings ?? [];
                const revenueValues = chartData.revenue ?? [];
                const serviceLabels = chartData.serviceLabels ?? [];
                const serviceValues = chartData.serviceBookings ?? [];
                const barberLabels = chartData.barberLabels ?? [];
                const barberValues = chartData.barberBookings ?? [];
                const axisOptions = {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { intersect: false, mode: 'index' },
                    plugins: {
                        legend: { display: true, position: 'bottom' },
                        tooltip: { enabled: true }
                    }
                };
                const formatRupiah = (value) => new Intl.NumberFormat('id-ID', {
                    style: 'currency',
                    currency: 'IDR',
                    maximumFractionDigits: 0
                }).format(value);

                new Chart(document.getElementById('booking-chart'), {
                    type: 'bar',
                    data: {
                        labels,
                        datasets: [{
                            label: 'Booking',
                            data: bookingValues,
                            backgroundColor: '#f5a623',
                            borderRadius: 6
                        }]
                    },
                    options: {
                        ...axisOptions,
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });

                new Chart(document.getElementById('revenue-chart'), {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [{
                            label: 'Pendapatan',
                            data: revenueValues,
                            borderColor: '#16845b',
                            backgroundColor: 'rgba(22, 132, 91, .12)',
                            fill: true,
                            tension: .3
                        }]
                    },
                    options: {
                        ...axisOptions,
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { callback: (value) => formatRupiah(value) }
                            }
                        },
                        plugins: {
                            ...axisOptions.plugins,
                            tooltip: {
                                callbacks: {
                                    label: (context) => `${context.dataset.label}: ${formatRupiah(context.parsed.y)}`
                                }
                            }
                        }
                    }
                });

                new Chart(document.getElementById('service-chart'), {
                    type: 'doughnut',
                    data: {
                        labels: serviceLabels,
                        datasets: [{
                            label: 'Booking',
                            data: serviceValues,
                            backgroundColor: ['#f5a623', '#3b82f6', '#16a36a', '#8b5cf6', '#ef4444',
                                '#06b6d4', '#f97316', '#84cc16', '#ec4899', '#64748b']
                        }]
                    },
                    options: {
                        ...axisOptions,
                        plugins: {
                            ...axisOptions.plugins,
                            tooltip: {
                                callbacks: {
                                    label: (context) => `${context.label}: ${context.parsed} booking`
                                }
                            }
                        }
                    }
                });

                new Chart(document.getElementById('barber-chart'), {
                    type: 'bar',
                    data: {
                        labels: barberLabels,
                        datasets: [{
                            label: 'Booking',
                            data: barberValues,
                            backgroundColor: '#3b82f6',
                            borderRadius: 6
                        }]
                    },
                    options: {
                        ...axisOptions,
                        indexAxis: 'y',
                        scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
                    }
                });
            })();
        </script>
    @endif
@endsection
