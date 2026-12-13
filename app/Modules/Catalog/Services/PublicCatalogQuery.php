<?php

namespace App\Modules\Catalog\Services;

use App\Models\Barber;
use App\Models\GoBarberShop;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;

final class PublicCatalogQuery
{
    /**
     * @return array{
     *     services: Collection<int, Service>,
     *     barbers: Collection<int, Barber>,
     *     products: Collection<int, Product>
     * }
     */
    public function forBarbershop(GoBarberShop $barbershop): array
    {
        return [
            'services' => $this->servicesForBarbershop($barbershop),
            'barbers' => $this->barbersForBarbershop($barbershop),
            'products' => Product::query()
                ->withoutGlobalScope('tenant')
                ->where('go_barbershop_id', $barbershop->go_barbershop_id)
                ->orderBy('name_product')
                ->get([
                    'produk_id',
                    'go_barbershop_id',
                    'name_product',
                    'price',
                    'description',
                    'photo',
                ]),
        ];
    }

    /**
     * @return Collection<int, Service>
     */
    public function servicesForBarbershop(GoBarberShop $barbershop): Collection
    {
        return Service::query()
            ->withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $barbershop->go_barbershop_id)
            ->orderBy('service_name')
            ->get([
                'service_id',
                'go_barbershop_id',
                'service_name',
                'photo',
                'price',
                'duration',
                'is_available',
            ]);
    }

    /**
     * @return Collection<int, Barber>
     */
    public function barbersForBarbershop(GoBarberShop $barbershop): Collection
    {
        return Barber::query()
            ->withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $barbershop->go_barbershop_id)
            ->orderBy('barber_name')
            ->get([
                'barber_id',
                'go_barbershop_id',
                'barber_name',
                'specialty',
                'photo',
            ]);
    }
}
