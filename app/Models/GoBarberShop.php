<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GoBarberShop extends Model
{
    use SoftDeletes;

    protected $table = 'go_barbershops';

    protected $primaryKey = 'go_barbershop_id';

    protected $fillable = [
        'owner_id',
        'location_id',
        'location_text',
        'barbershop_name',
        'description',
        'photo',
        'open_time',
        'close_time',
    ];

    /**
     * Relasi QR Token.
     */
    public function qrTokens(): HasMany
    {
        return $this->hasMany(
            BarbershopQrToken::class,
            'go_barbershop_id',
            'go_barbershop_id'
        );
    }

    /**
     * Mengambil token aktif terbaru.
     */
    public function activeToken(): HasOne
    {
        return $this->hasOne(
            BarbershopQrToken::class,
            'go_barbershop_id',
            'go_barbershop_id'
        )->ofMany([
            'issued_at' => 'max',
            'id' => 'max',
        ], function (Builder $query): void {
            $query->where('status', 'active')
                ->whereNull('revoked_at')
                ->where(function (Builder $query): void {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                });
        });
    }

    /**
     * Relasi lokasi barbershop.
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(
            Location::class,
            'location_id',
            'location_id'
        );
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(
            Owner::class,
            'owner_id',
            'owner_id'
        );
    }

    protected function locationLabel(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $locationText = trim((string) $this->location_text);

                if ($locationText !== '') {
                    return $locationText;
                }

                return collect([
                    $this->location?->city,
                    $this->location?->province,
                ])->filter()->implode(', ');
            },
        );
    }

    /**
     * Relasi skema komisi.
     */
    public function commissionSchemes(): HasMany
    {
        return $this->hasMany(
            CommissionScheme::class,
            'go_barbershop_id',
            'go_barbershop_id'
        );
    }

    /**
     * Relasi layanan.
     * Foreign key services: go_barbershop_id
     */
    public function services(): HasMany
    {
        return $this->hasMany(
            Service::class,
            'go_barbershop_id',
            'go_barbershop_id'
        );
    }

    /**
     * Relasi barber.
     * Foreign key barbers: go_barbershop_id
     */
    public function barbers(): HasMany
    {
        return $this->hasMany(
            Barber::class,
            'go_barbershop_id',
            'go_barbershop_id'
        );
    }

    /**
     * Relasi ulasan.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(
            Review::class,
            'go_barbershop_id',
            'go_barbershop_id'
        );
    }

    protected function photoUrl(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if (! $this->photo) {
                    return null;
                }

                if (Str::startsWith($this->photo, ['http://', 'https://', '//'])) {
                    return $this->photo;
                }

                if (Str::startsWith($this->photo, ['/'])) {
                    return asset(ltrim($this->photo, '/'));
                }

                if (Str::startsWith($this->photo, ['storage/', 'images/'])) {
                    return asset($this->photo);
                }

                /** @var FilesystemAdapter $publicDisk */
                $publicDisk = Storage::disk('public');

                return $publicDisk->url($this->photo);
            },
        );
    }

    /**
     * Menentukan key untuk route model binding.
     */
    public function getRouteKeyName(): string
    {
        return 'go_barbershop_id';
    }
}
