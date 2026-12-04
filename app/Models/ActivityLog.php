<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'user_name', 'aksi', 'deskripsi', 'berhasil',
        'method', 'path', 'ip', 'user_agent', 'detail',
    ];

    protected $casts = [
        'berhasil' => 'boolean',
        'detail' => 'array',
    ];
}
