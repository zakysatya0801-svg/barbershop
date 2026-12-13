<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Admin extends Model
{
    protected $table = 'admins';

    protected $primaryKey = 'admin_id';

    protected $fillable = [
        'user_id',
        'role',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'user_id',
            'user_id'
        );
    }

    public function owner(): HasOne
    {
        return $this->hasOne(
            Owner::class,
            'admin_id',
            'admin_id'
        );
    }

    public function owners(): HasMany
    {
        return $this->hasMany(
            Owner::class,
            'admin_id',
            'admin_id'
        );
    }
}
