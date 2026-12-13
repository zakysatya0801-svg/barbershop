<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarberSchedule extends Model
{
    protected $table = 'barber_schedules';

    protected $primaryKey = 'barber_schedule_id';

    protected $fillable = [
        'barber_id',
        'day',
        'start_time',
        'end_time',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
        ];
    }

    /**
     * Relasi jadwal dengan barber.
     */
    public function barber(): BelongsTo
    {
        return $this->belongsTo(
            Barber::class,
            'barber_id',
            'barber_id'
        );
    }
}
