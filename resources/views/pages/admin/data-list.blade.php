@extends('layouts.adminlte')

@section('title', $title)
@section('page-heading', $title)

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h4 class="mb-1">{{ $title }}</h4>
            <p class="text-body-secondary mb-0">{{ $description }}</p>
        </div>
        <a
            href="{{ route('admin.dashboard', $selectedBarbershop
                ? ['barbershop_id' => $selectedBarbershop->go_barbershop_id]
                : []) }}"
            class="btn btn-outline-secondary"
        >
            <i class="bi bi-speedometer2 me-1" aria-hidden="true"></i>
            Kembali ke Dashboard
        </a>
    </div>

    @if ($filterRoute)
        @if ($barbershops->isEmpty())
            <div class="alert alert-info" role="status">
                Belum ada toko yang terdaftar untuk ditampilkan.
            </div>
        @else
            <form action="{{ route($filterRoute) }}" method="GET" class="card border-0 shadow-sm mb-4">
                <div class="card-body row g-3 align-items-end">
                    <div class="col-12 col-md-8">
                        <label for="barbershop_id" class="form-label">Toko</label>
                        <select id="barbershop_id" name="barbershop_id" class="form-select">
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
                    <div class="col-12 col-md-4 d-grid">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-funnel me-1" aria-hidden="true"></i>
                            Tampilkan Data
                        </button>
                    </div>
                </div>
            </form>
        @endif
    @endif

    @if ($requiresStore && $selectedBarbershop === null)
        @if ($barbershops->isNotEmpty())
            <div class="alert alert-info" role="status">
                Pilih toko untuk melihat data.
            </div>
        @endif
    @else
        @if ($selectedBarbershop)
            <p class="text-body-secondary small mb-3">
                Data toko: <strong>{{ $selectedBarbershop->barbershop_name }}</strong>
            </p>
        @endif

        <section class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            @foreach ($columns as $column)
                                <th scope="col" class="text-nowrap">{{ $column }}</th>
                            @endforeach
                            @if ($showDashboardLink)
                                <th scope="col" class="text-end">Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                @foreach ($row['cells'] as $cell)
                                    <td>{{ $cell }}</td>
                                @endforeach
                                @if ($showDashboardLink)
                                    <td class="text-end">
                                        <a
                                            href="{{ route('admin.dashboard', [
                                                'barbershop_id' => $row['dashboardShopId'],
                                            ]) }}"
                                            class="btn btn-sm btn-outline-primary"
                                        >
                                            Lihat Dashboard
                                        </a>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td
                                    colspan="{{ count($columns) + ($showDashboardLink ? 1 : 0) }}"
                                    class="text-center text-body-secondary py-4"
                                >
                                    {{ $emptyMessage }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($pagination)
                <div class="card-footer bg-white">
                    {{ $pagination->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </section>
    @endif
@endsection
