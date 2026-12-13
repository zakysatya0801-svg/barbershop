<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesApiOwner;
use App\Http\Controllers\Controller;
use App\Models\Barber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerBarberApiController extends Controller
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
            $barbers = Barber::query()
                ->withoutGlobalScope('tenant')
                ->where('go_barbershop_id', $barbershop->go_barbershop_id)
                ->orderBy('barber_name')
                ->get(['barber_id', 'go_barbershop_id', 'barber_name', 'specialty', 'photo']);

            return response()->json([
                'success' => true,
                'message' => 'Daftar barber berhasil diambil.',
                'data' => $barbers->map(fn (Barber $barber): array => $this->mapBarber($barber))->values(),
            ]);
        } finally {
            $this->tenantContext->clear();
        }
    }

    public function store(Request $request, int $barbershopId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);

        $validated = $request->validate([
            'barber_name' => ['required', 'string', 'max:255'],
            'specialty' => ['required', 'string', 'max:255'],
            'photo' => ['nullable', 'string'],
        ]);

        $barbershop = $this->findOwnedBarbershop($owner, $barbershopId);

        if (! $barbershop) {
            return $this->ownedBarbershopNotFound();
        }

        $this->tenantContext->set($barbershop);

        try {
            $barber = DB::transaction(fn (): Barber => Barber::create([
                'barber_name' => $validated['barber_name'],
                'specialty' => $validated['specialty'],
                'photo' => $validated['photo'] ?? null,
            ]));

            return response()->json([
                'success' => true,
                'message' => 'Barber berhasil ditambahkan.',
                'data' => $this->mapBarber($barber),
            ], 201);
        } finally {
            $this->tenantContext->clear();
        }
    }

    public function update(Request $request, int $barbershopId, int $barberId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);

        $validated = $request->validate([
            'barber_name' => ['sometimes', 'required', 'string', 'max:255'],
            'specialty' => ['sometimes', 'required', 'string', 'max:255'],
            'photo' => ['sometimes', 'nullable', 'string'],
        ]);

        $barbershop = $this->findOwnedBarbershop($owner, $barbershopId);

        if (! $barbershop) {
            return $this->ownedBarbershopNotFound();
        }

        $this->tenantContext->set($barbershop);

        try {
            $barber = $this->findOwnedBarber($barbershop->go_barbershop_id, $barberId);

            if (! $barber) {
                return $this->resourceNotFound('Barber tidak ditemukan.');
            }

            $barber->fill($validated);
            $barber->save();

            return response()->json([
                'success' => true,
                'message' => 'Barber berhasil diperbarui.',
                'data' => $this->mapBarber($barber),
            ]);
        } finally {
            $this->tenantContext->clear();
        }
    }

    public function destroy(Request $request, int $barbershopId, int $barberId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);
        $barbershop = $this->findOwnedBarbershop($owner, $barbershopId);

        if (! $barbershop) {
            return $this->ownedBarbershopNotFound();
        }

        $this->tenantContext->set($barbershop);

        try {
            $barber = $this->findOwnedBarber($barbershop->go_barbershop_id, $barberId);

            if (! $barber) {
                return $this->resourceNotFound('Barber tidak ditemukan.');
            }

            DB::transaction(function () use ($barber): void {
                $barber->schedules()->delete();
                $barber->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Barber berhasil dihapus.',
                'data' => null,
            ]);
        } finally {
            $this->tenantContext->clear();
        }
    }

    private function findOwnedBarber(int $barbershopId, int $barberId): ?Barber
    {
        return Barber::query()
            ->withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $barbershopId)
            ->whereKey($barberId)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapBarber(Barber $barber): array
    {
        return [
            'barber_id' => $barber->barber_id,
            'go_barbershop_id' => $barber->go_barbershop_id,
            'barber_name' => $barber->barber_name,
            'specialty' => $barber->specialty,
            'photo' => $barber->photo,
        ];
    }
}
