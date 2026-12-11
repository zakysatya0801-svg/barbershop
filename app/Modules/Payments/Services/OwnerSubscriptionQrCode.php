<?php

namespace App\Modules\Payments\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

class OwnerSubscriptionQrCode
{
    private const IMAGE_PATHS = [
        'png' => 'subscriptions/merchant-qris.png',
        'jpg' => 'subscriptions/merchant-qris.jpg',
        'jpeg' => 'subscriptions/merchant-qris.jpeg',
    ];

    public function imagePath(): ?string
    {
        foreach (self::IMAGE_PATHS as $path) {
            if (Storage::disk('public')->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    public function replace(UploadedFile $image): void
    {
        $extension = match ($image->getMimeType()) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            default => throw new InvalidArgumentException('QRIS must be a PNG or JPEG image.'),
        };
        $path = self::IMAGE_PATHS[$extension];
        $storedPath = $image->storeAs(
            'subscriptions',
            basename($path),
            'public'
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('Gambar QRIS gagal disimpan.');
        }

        $obsoletePaths = array_values(array_filter(
            self::IMAGE_PATHS,
            fn (string $existingPath): bool => $existingPath !== $path
        ));

        Storage::disk('public')->delete($obsoletePaths);
    }
}
