<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Owner;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ServiceController extends Controller
{
    /**
     * Mengambil data Owner berdasarkan akun yang sedang login.
     */
    private function getOwner(Request $request): Owner
    {
        return $request->user()
            ->admin
            ->owners()
            ->firstOrFail();
    }

    /**
     * Menampilkan daftar service milik Owner.
     */
    public function index(Request $request): View
    {
        $owner = $this->getOwner($request);

        $barbershopIds = $owner->goBarberShops()
            ->pluck('go_barbershop_id');

        $services = Service::query()
            ->whereIn('go_barbershop_id', $barbershopIds)
            ->with('goBarbershop')
            ->latest()
            ->paginate(10);

        return view('owner.services.index', compact('services'));
    }

    /**
     * Menampilkan form tambah service.
     */
    public function create(): View
    {
        return view('owner.services.create');
    }

    /**
     * Menyimpan service baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $owner = $this->getOwner($request);

        // Menggunakan barbershop pertama milik Owner.
        $barbershop = $owner->goBarberShops()->firstOrFail();

        $validated = $request->validate([
            'service_name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'is_available' => ['required', 'boolean'],
        ]);

        // Menyimpan foto ke storage/app/public/services.
        if ($request->hasFile('photo')) {
            $validated['photo'] = $request->file('photo')
                ->store('services', 'public');
        }

        // Mengikat service ke barbershop milik Owner.
        $validated['go_barbershop_id'] = $barbershop->go_barbershop_id;

        Service::create($validated);

        return redirect()
            ->route('owner.layanan.index')
            ->with('success', 'Layanan berhasil ditambahkan.');
    }

    /**
     * Menampilkan form edit service.
     */
    public function edit(Request $request, int $service): View
    {
        $owner = $this->getOwner($request);

        $barbershopIds = $owner->goBarberShops()
            ->pluck('go_barbershop_id');

        $service = Service::query()
            ->whereIn('go_barbershop_id', $barbershopIds)
            ->findOrFail($service);

        return view('owner.services.edit', compact('service'));
    }

    /**
     * Memperbarui data service.
     */
    public function update(
        Request $request,
        int $service
    ): RedirectResponse {
        $owner = $this->getOwner($request);

        $barbershopIds = $owner->goBarberShops()
            ->pluck('go_barbershop_id');

        $service = Service::query()
            ->whereIn('go_barbershop_id', $barbershopIds)
            ->findOrFail($service);

        $validated = $request->validate([
            'service_name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'is_available' => ['required', 'boolean'],
        ]);

        // Foto lama tetap digunakan jika tidak ada foto baru.
        if ($request->hasFile('photo')) {
            $oldPhoto = $service->photo;

            $newPhoto = $request->file('photo')
                ->store('services', 'public');

            $validated['photo'] = $newPhoto;

            $service->update($validated);

            // Hapus foto lama setelah data berhasil diperbarui.
            if ($oldPhoto) {
                Storage::disk('public')->delete($oldPhoto);
            }
        } else {
            unset($validated['photo']);

            $service->update($validated);
        }

        return redirect()
            ->route('owner.layanan.index')
            ->with('success', 'Layanan berhasil diperbarui.');
    }

    /**
     * Menghapus service.
     */
    public function destroy(
        Request $request,
        int $service
    ): RedirectResponse {
        $owner = $this->getOwner($request);

        $barbershopIds = $owner->goBarberShops()
            ->pluck('go_barbershop_id');

        $service = Service::query()
            ->whereIn('go_barbershop_id', $barbershopIds)
            ->findOrFail($service);

        // Menghapus foto service jika tersedia.
        if ($service->photo) {
            Storage::disk('public')->delete($service->photo);
        }

        $service->delete();

        return redirect()
            ->route('owner.layanan.index')
            ->with('success', 'Layanan berhasil dihapus.');
    }
}
