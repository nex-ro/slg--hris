<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Daftar pilihan divisi & jabatan untuk form pegawai. */
class OrgOption extends Model
{
    public const TYPES = ['divisi', 'jabatan'];

    protected $fillable = ['type', 'name'];

    /** @return list<string> */
    public static function names(string $type): array
    {
        return static::where('type', $type)->orderBy('name')->pluck('name')->all();
    }
}
