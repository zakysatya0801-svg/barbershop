<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesApiOwner;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerServiceApiController extends Controller
{
    use ResolvesApiOwner;

    public function __construct(
        private readonly TenantContext $tenantContext
    ) {}

    public function index(Request $request, int $barbershopId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);

        $barbershop = $this->findOwnedBarbershop($owner, $barbershopId);

        if (! $barbershop) {
            return $this->ownedBarbershopNotFound();
        }

        $this->tenantContext->set($barbershop);

        try {
            $services = Service::query()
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
                    'description',
                    'is_available',
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Daftar layanan berhasil diambil.',
                'data' => $services->map(fn (Service $service): array => $this->mapService($service))->values(),
            ]);
        } finally {
            $this->tenantContext->clear();
        }
    }

    public function store(Request $request, int $barbershopId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);

        $validated = $request->validate([
            'service_name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string'],
            'photo' => ['nullable', 'string'],
            'is_available' => ['sometimes', 'boolean'],
        ]);

        $barbershop = $this->findOwnedBarbershop($owner, $barbershopId);

        if (! $barbershop) {
            return $this->ownedBarbershopNotFound();
        }

        $this->tenantContext->set($barbershop);

        try {
            $service = DB::transaction(fn (): Service => Service::create([
                'go_barbershop_id' => $barbershop->go_barbershop_id,
                'service_name' => $validated['service_name'],
                'price' => $validated['price'],
                'duration' => $validated['duration'],
                'description' => $validated['description'] ?? null,
                'photo' => $validated['photo'] ?? null,
                'is_available' => $validated['is_available'] ?? true,
            ]));

            return response()->json([
                'success' => true,
                'message' => 'Layanan berhasil ditambahkan.',
                'data' => $this->mapService($service),
            ], 201);
        } finally {
            $this->tenantContext->clear();
        }
    }

    public function update(Request $request, int $barbershopId, int $serviceId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);

        $validated = $request->validate([
            'service_name' => ['sometimes', 'required', 'string', 'max:255'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'duration' => ['sometimes', 'required', 'integer', 'min:1'],
            'description' => ['sometimes', 'nullable', 'string'],
            'photo' => ['sometimes', 'nullable', 'string'],
            'is_available' => ['sometimes', 'boolean'],
        ]);

        $barbershop = $this->findOwnedBarbershop($owner, $barbershopId);

        if (! $barbershop) {
            return $this->ownedBarbershopNotFound();
        }

        $this->tenantContext->set($barbershop);

        try {
            $service = Service::query()
                ->withoutGlobalScope('tenant')
                ->where('go_barbershop_id', $barbershop->go_barbershop_id)
                ->whereKey($serviceId)
                ->first();

            if (! $service) {
                return $this->resourceNotFound('Layanan tidak ditemukan.');
            }

            $service->fill($validated);
            $service->save();

            return response()->json([
                'success' => true,
                'message' => 'Layanan berhasil diperbarui.',
                'data' => $this->mapService($service),
            ]);
        } finally {
            $this->tenantContext->clear();
        }
    }

    public function destroy(Request $request, int $barbershopId, int $serviceId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);
        $barbershop = $this->findOwnedBarbershop($owner, $barbershopId);

        if (! $barbershop) {
            return $this->ownedBarbershopNotFound();
        }

        $this->tenantContext->set($barbershop);

        try {
            $service = Service::query()
                ->withoutGlobalScope('tenant')
                ->where('go_barbershop_id', $barbershop->go_barbershop_id)
                ->whereKey($serviceId)
                ->first();

            if (! $service) {
                return $this->resourceNotFound('Layanan tidak ditemukan.');
            }

            $service->delete();

            return response()->json([
                'success' => true,
                'message' => 'Layanan berhasil dihapus.',
                'data' => null,
            ]);
        } finally {
            $this->tenantContext->clear();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mapService(Service $service): array
    {
        return [
            'service_id' => $service->service_id,
            'go_barbershop_id' => $service->go_barbershop_id,
            'service_name' => $service->service_name,
            'photo' => $service->photo,
            'price' => $service->price,
            'duration' => $service->duration,
            'description' => $service->description,
            'is_available' => (bool) $service->is_available,
        ];
    }
}
