<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jabatan tambahan seorang pegawai (jabatan utama tetap di users.jabatan & users.divisi). */
class UserPosition extends Model
{
    protected $fillable = ['user_id', 'jabatan', 'divisi', 'is_head', 'is_manager', 'is_spv'];

    protected $casts = ['is_head' => 'boolean', 'is_manager' => 'boolean', 'is_spv' => 'boolean'];
}
