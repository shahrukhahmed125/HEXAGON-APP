<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'address',
        'area',
        'sub_start',
        'sub_end',
        'referral_code',
        'auto_renew',
        'monthly_fee',
        'notes',
        'referred_by',
        'suspended_at',
        'reminded_for',
        'paused_site',
    ];

    protected $casts = [
        'sub_start' => 'date',
        'sub_end' => 'date',
        'auto_renew' => 'boolean',
        'monthly_fee' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cars(): HasMany
    {
        return $this->hasMany(Car::class);
    }
}
