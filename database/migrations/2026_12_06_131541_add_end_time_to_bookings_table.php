<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->time('end_time')->nullable()->after('time_slot');
            $table->index(
                ['barber_id', 'booking_date', 'status'],
                'bookings_barber_date_status_index'
            );
        });

        DB::table('bookings')
            ->join('services', 'services.service_id', '=', 'bookings.service_id')
            ->whereNull('bookings.end_time')
            ->select([
                'bookings.booking_id',
                'bookings.time_slot',
                'services.duration',
            ])
            ->orderBy('bookings.booking_id')
            ->chunkById(200, function (Collection $bookings): void {
                foreach ($bookings as $booking) {
                    $endTime = CarbonImmutable::parse($booking->time_slot)
                        ->addMinutes((int) $booking->duration)
                        ->format('H:i:s');

                    DB::table('bookings')
                        ->where('booking_id', $booking->booking_id)
                        ->update(['end_time' => $endTime]);
                }
            }, 'bookings.booking_id', 'booking_id');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_barber_date_status_index');
            $table->dropColumn('end_time');
        });
    }
};
