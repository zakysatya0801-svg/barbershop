<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OwnerSubscription extends Model
{
    use HasFactory;

    public const MONTHLY_PRICE = 50000; /*  memastikan pengajuan yang sudah diproses tidak diproses ulang */

    public const QRIS_IMAGE_PATH = 'subscriptions/merchant-qris.png';

    protected $primaryKey = 'owner_subscription_id';

    protected $fillable = [
        'owner_id',
        'plan',
        'amount',
        'status',
        'is_transition',
        'is_trial',
        'payment_proof_path',
        'starts_at',
        'ends_at',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class, 'owner_id', 'owner_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by', 'admin_id');
    }

    #[Scope]
    protected function activeAt(Builder $query, CarbonInterface $instant): void /* mendefinisikan langganan aktif: statusnya active, sudah memasuki tanggal mulai, dan belum melewati tanggal akhir. */
    {
        $query->where('status', 'active')
            ->where('starts_at', '<=', $instant)
            ->where('ends_at', '>', $instant);
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_transition' => 'boolean',
            'is_trial' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }
}
