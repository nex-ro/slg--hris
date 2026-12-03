<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $fillable = ['name', 'initial', 'location', 'active'];

    protected $casts = ['active' => 'boolean'];
}
