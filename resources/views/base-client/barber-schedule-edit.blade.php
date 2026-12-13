@extends('layouts.owner-adminlte')

@section('title', 'Edit Jadwal Barber')
@section('page-heading', 'Edit Jadwal Barber')
@section('breadcrumb', 'Edit Jadwal')

@section('content')

<div class="card">
    <div class="card-header">
        <h3 class="card-title fw-semibold">
            Edit jadwal {{ $barber->barber_name }}
        </h3>
    </div>

    <form
        action="{{ route('owner.barber.schedules.update', ['barber' => $barber->barber_id, 'schedule' => $schedule->barber_schedule_id]) }}"
        method="POST"
    >
        @csrf
        @method('PUT')
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="row">
                <div class="col-12 col-md-6 mb-3">
                    <label for="day" class="form-label">Hari</label>
                    <select
                        name="day"
                        id="day"
                        class="form-select @error('day') is-invalid @enderror"
                        required
                    >
                        @foreach ($days as $day)
                            <option
                                value="{{ $day }}"
                                @selected(old('day', $schedule->day) === $day)
                            >
                                {{ $day }}
                            </option>
                        @endforeach
                    </select>
                    @error('day')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6 mb-3">
                    <label for="status" class="form-label">Status</label>
                    <select
                        name="status"
                        id="status"
                        class="form-select @error('status') is-invalid @enderror"
                        required
                    >
                        <option
                            value="1"
                            @selected(old('status', $schedule->status ? '1' : '0') == '1')
                        >
                            Aktif
                        </option>
                        <option
                            value="0"
                            @selected(old('status', $schedule->status ? '1' : '0') == '0')
                        >
                            Libur / Tidak Aktif
                        </option>
                    </select>
                    @error('status')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6 mb-3">
                    <label for="start_time" class="form-label">Jam Mulai</label>
                    <input
                        type="time"
                        name="start_time"
                        id="start_time"
                        class="form-control @error('start_time') is-invalid @enderror"
                        value="{{ old('start_time', substr($schedule->start_time, 0, 5)) }}"
                        required
                    >
                    @error('start_time')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6 mb-3">
                    <label for="end_time" class="form-label">Jam Selesai</label>
                    <input
                        type="time"
                        name="end_time"
                        id="end_time"
                        class="form-control @error('end_time') is-invalid @enderror"
                        value="{{ old('end_time', substr($schedule->end_time, 0, 5)) }}"
                        required
                    >
                    @error('end_time')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <div class="card-footer d-flex flex-wrap gap-2">
            <a
                href="{{ route('owner.barber.schedules.index', ['barber' => $barber->barber_id]) }}"
                class="btn btn-secondary"
            >
                Kembali
            </a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-save me-1"></i>
                Simpan Perubahan
            </button>
        </div>
    </form>
</div>

@endsection
