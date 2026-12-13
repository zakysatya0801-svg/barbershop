@extends('layouts.owner-adminlte')

@section('title', 'Jadwal Barber')
@section('page-heading', 'Jadwal Barber')
@section('breadcrumb', 'Jadwal Barber')

@section('content')

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h3 class="card-title fw-semibold">
                <i class="bi bi-calendar-week me-2"></i>
                Jadwal {{ $barber->barber_name }}
            </h3>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('owner.barber') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>
                Daftar Barber
            </a>
            <a
                href="{{ route('owner.barber.schedules.create', ['barber' => $barber->barber_id]) }}"
                class="btn btn-primary btn-sm"
            >
                <i class="bi bi-plus-circle me-1"></i>
                Tambah Jadwal
            </a>
        </div>
    </div>

    <div class="card-body table-responsive p-0">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Nama Barber</th>
                    <th>Hari</th>
                    <th>Jam Mulai</th>
                    <th>Jam Selesai</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($schedules as $schedule)
                    <tr>
                        <td class="fw-semibold">{{ $barber->barber_name }}</td>
                        <td>{{ $schedule->day }}</td>
                        <td>{{ substr($schedule->start_time, 0, 5) }}</td>
                        <td>{{ substr($schedule->end_time, 0, 5) }}</td>
                        <td>
                            @if ($schedule->status)
                                <span class="badge text-bg-success">Aktif</span>
                            @else
                                <span class="badge text-bg-secondary">Libur</span>
                            @endif
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <a
                                    href="{{ route('owner.barber.schedules.edit', ['barber' => $barber->barber_id, 'schedule' => $schedule->barber_schedule_id]) }}"
                                    class="btn btn-outline-primary btn-sm"
                                >
                                    <i class="bi bi-pencil me-1"></i>
                                    Edit
                                </a>
                                <form
                                    action="{{ route('owner.barber.schedules.destroy', ['barber' => $barber->barber_id, 'schedule' => $schedule->barber_schedule_id]) }}"
                                    method="POST"
                                    onsubmit="return confirm('Yakin ingin menghapus jadwal ini?')"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        <i class="bi bi-trash me-1"></i>
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-4">
                            <i class="bi bi-calendar-x fs-2 text-secondary"></i>
                            <p class="mb-0 mt-2">Belum ada jadwal untuk barber ini.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
