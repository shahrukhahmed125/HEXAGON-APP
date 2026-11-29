<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends Model
{
    protected $fillable = [
        'employee_id',
        'month',
        'status',
        'paid_at',
        'method',
        'extra_lines',
        'override',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'extra_lines' => 'array',
        'override' => 'array',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
