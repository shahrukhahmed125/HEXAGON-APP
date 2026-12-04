<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Car extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'customer_id',
        'plate',
        'make',
        'model',
        'body_type',
        'color',
        'year',
        'site_id',
        'parking',
        'team_id',
        'slot',
        'interior_days',
        'perfume_id',
        'instructions',
        'last_interior',
        'photo',
        'active',
    ];

    protected $casts = [
        'last_interior' => 'datetime',
        'active' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function perfume(): BelongsTo
    {
        return $this->belongsTo(Perfume::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }
}
