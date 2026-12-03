<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SuratDinas extends Model
{
    use HasFactory;

    protected $table = 'surat_dinas';

    protected $fillable = [
        'uid',
        'email',
        'nama_lengkap',
        'nomor_surat',
        'jabatan',
        'pemberi_tugas',
        'pemberi_tugas_id',
        'tanggal_berangkat',
        'tanggal_kembali',
        'keterangan_kembali',
        'tujuan',
        'keperluan',
        'transportasi',
        'ajukan_advance',
        'panjar_nominal',
        'panjar_terbilang',
        'nama_rekening',
        'nomor_rekening',
        'nama_bank',
        'status',
        'status_atasan',
        'catatan_atasan',
        'disetujui_atasan_id',
        'disetujui_atasan_nama',
        'disetujui_atasan_jabatan',
        'disetujui_atasan_pada',
        'catatan',
        'disetujui_oleh_id',
        'disetujui_oleh_nama',
        'disetujui_oleh_jabatan',
        'disetujui_pada',
    ];

    protected $casts = [
        'tanggal_berangkat' => 'date:Y-m-d',
        'tanggal_kembali' => 'date:Y-m-d',
        'disetujui_atasan_pada' => 'datetime',
        'disetujui_pada' => 'datetime',
        'ajukan_advance' => 'boolean',
    ];

    public function approvals()
    {
        return $this->hasMany(SuratDinasApproval::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'uid');
    }

    public function pemberiTugasUser()
    {
        return $this->belongsTo(User::class, 'pemberi_tugas_id');
    }

    public function atasanApprover()
    {
        return $this->belongsTo(User::class, 'disetujui_atasan_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'disetujui_oleh_id');
    }
}
