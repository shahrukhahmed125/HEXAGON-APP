<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'code',
        'team_id',
        'site_id',
        'kind',
        'job_title',
        'cnic',
        'dob',
        'address',
        'emergency_name',
        'emergency_phone',
        'join_date',
        'salary',
        'police_status',
        'police_ref',
        'police_date',
        'police_doc',
        'notes',
        'photo',
    ];

    protected $casts = [
        'dob' => 'date',
        'join_date' => 'date',
        'police_date' => 'date',
        'salary' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
