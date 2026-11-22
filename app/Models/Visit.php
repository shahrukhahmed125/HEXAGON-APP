<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends Model
{
    protected $fillable = [
        'car_id',
        'date',
        'kind',
        'slot',
        'team_id',
        'employee_id',
        'status',
        'interior_due',
        'interior_done',
        'interior_note',
        'arrived_at',
        'started_at',
        'finished_at',
        'before_photo',
        'after_photo',
        'absent_photo',
        'note',
        'rating',
        'rating_note',
        'rated_at',
    ];

    protected $casts = [
        'date' => 'date',
        'interior_due' => 'boolean',
        'interior_done' => 'boolean',
        'arrived_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'rated_at' => 'datetime',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
