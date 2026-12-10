<?php

namespace App\Http\Controllers;

use App\Models\GoBarberShop;
use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ShopExploreController extends Controller
{
    public function index(Request $request)
    {
        // Mengambil data barbershop beserta lokasi dan layanan.
        $query = GoBarberShop::with([
            'location',
            'owner.subscriptions' => fn ($query) => $query->activeAt(now()),
            'services' => fn ($query) => $query->withoutGlobalScope('tenant'),
        ])
            ->withAvg([
                'reviews' => fn (Builder $query) => $query->withoutGlobalScope('tenant'),
            ], 'rating')
            ->withCount([
                'reviews' => fn (Builder $query) => $query->withoutGlobalScope('tenant'),
            ]);

        // Filter berdasarkan nama barbershop.
        if ($request->filled('search')) {
            $query->where('barbershop_name', 'like', '%'.$request->search.'%');
        }

        // Filter berdasarkan kota.
        if ($request->filled('city')) {
            $query->where(function (Builder $query) use ($request): void {
                $query->where('location_text', $request->city)
                    ->orWhere(function (Builder $legacyQuery) use ($request): void {
                        $legacyQuery->where(function (Builder $locationTextQuery): void {
                            $locationTextQuery->whereNull('location_text')
                                ->orWhere('location_text', '');
                        })->whereHas('location', function (Builder $locationQuery) use ($request): void {
                            $locationQuery->where('city', $request->city);
                        });
                    });
            });
        }

        // Filter berdasarkan harga maksimal layanan.
        if ($request->filled('max_price')) {
            $query->whereHas('services', function (Builder $query) use ($request): void {
                $query->withoutGlobalScope('tenant')
                    ->where('price', '<=', $request->max_price);
            });
        }

        // Filter barbershop yang sedang buka.
        if ($request->boolean('open_now')) {
            $now = now('Asia/Jakarta')->format('H:i:s');

            $query->where('open_time', '<=', $now)
                ->where('close_time', '>=', $now);
        }

        // Mengambil data barbershop dengan pagination.
        $shops = $query->paginate(4)->withQueryString();

        // Mengambil daftar kota untuk filter.
        $cities = Location::whereNotNull('city')
            ->distinct()
            ->orderBy('city')
            ->pluck('city')
            ->merge(
                GoBarberShop::query()
                    ->whereNotNull('location_text')
                    ->where('location_text', '!=', '')
                    ->distinct()
                    ->orderBy('location_text')
                    ->pluck('location_text')
            )
            ->unique()
            ->sort()
            ->values();

        // Menampilkan halaman Jelajah Barbershop.
        return view('customer.shops.index', [
            'shops' => $shops,
            'cities' => $cities,
        ]);
    }
}
