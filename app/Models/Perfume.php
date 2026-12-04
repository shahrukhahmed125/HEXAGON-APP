<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Perfume extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'note', 'hue', 'active', 'sort'];

    protected $casts = ['active' => 'boolean', 'hue' => 'integer'];
}
