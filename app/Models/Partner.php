<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Partner extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'kind',
        'name',
        'area',
        'offer',
        'details',
        'phone',
        'map_url',
        'code',
        'active',
        'sort',
    ];

    protected $casts = [
        'active' => 'boolean',
        'sort' => 'integer',
    ];

    public function uses(): HasMany
    {
        return $this->hasMany(PerkUse::class);
    }
}
