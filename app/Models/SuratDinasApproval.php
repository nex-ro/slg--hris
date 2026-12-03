<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuratDinasApproval extends Model
{
    protected $fillable = ['surat_dinas_id', 'slot', 'user_id', 'nama', 'jabatan', 'status', 'catatan', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
