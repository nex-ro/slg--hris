<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Pilihan penyetuju & penerima tugas pada form cuti, sesuai divisi pemohon:
 * Atasan   : Manager/SPV divisi pemohon yang tingkatnya di atas pemohon.
 * HRD      : seluruh orang HRD (Head, Manager, SPV, staff).
 * Pimpinan : Head divisi pemohon atau Direktur; pemohon yang Head hanya ke Direktur.
 * Rekan    : orang yang satu divisi dengan pemohon.
 */
class CutiApproval
{
    public function __construct(private DinasApproval $dinas)
    {
    }

    public function options(User $requester): array
    {
        $own = $this->dinas->atasanOptions($requester);
        $isHead = $requester->isHeadOf($requester->divisi);

        $atasan = $isHead ? collect() : $own->where('is_head', false)->values();

        // Disetujui oleh Head divisi, lalu Manager divisi, lalu Direksi
        $managerDivisi = $isHead ? collect() : $own->filter(fn ($o) => str_starts_with($o['peran'], 'Manager '));
        $pimpinan = ($isHead ? collect() : $own->where('is_head', true))
            ->concat($managerDivisi)
            ->concat($this->dinas->direkturOptions($requester))
            ->unique('id')
            ->values();
        // Divisi tanpa Head dan belum ada Direktur: semua Head, agar form tetap bisa diajukan
        if ($pimpinan->isEmpty()) {
            $pimpinan = $this->dinas->pimpinanOptions($requester)->where('level', 3)->values();
        }

        $hrd = $this->dinas->anggotaHrd($requester);

        $defaultPimpinan = $this->dinas->defaultAtasanId($requester);
        if (!$pimpinan->contains('id', $defaultPimpinan)) {
            $defaultPimpinan = $pimpinan->first()['id'] ?? null;
        }

        // Head HRD tidak dipilih otomatis bila ia sudah menjadi Pimpinan
        $headHrd = $hrd->first(fn ($o) => $o['is_head'] && $o['id'] !== $defaultPimpinan)['id'] ?? null;

        return [
            'atasan' => $this->forSelect($atasan),
            'hrd' => $this->forSelect($hrd),
            'pimpinan' => $this->forSelect($pimpinan),
            'rekan' => $this->forSelect($this->dinas->rekanDivisi($requester)),
            'default' => [
                'diketahui_atasan' => $atasan->count() === 1 ? $atasan->first()['id'] : null,
                'diketahui_hrd' => $isHead && $requester->isHeadOf($this->dinas->divisionFor('hrd')) ? null : $headHrd,
                'disetujui' => $defaultPimpinan,
            ],
        ];
    }

    /** Pesan kesalahan bila ada pilihan di luar daftar; null jika semuanya sah. */
    public function invalidChoice(User $requester, array $input): ?string
    {
        $options = $this->options($requester);
        $fields = [
            'diketahui_atasan' => ['atasan', 'Diketahui Atasan'],
            'diketahui_hrd' => ['hrd', 'Diketahui HRD'],
            'disetujui' => ['pimpinan', 'Disetujui Pimpinan'],
            'id_penerima_tugas' => ['rekan', 'Penerima Tugas'],
        ];

        foreach ($fields as $field => [$list, $label]) {
            if (!empty($input[$field]) && !collect($options[$list])->contains('id', (int) $input[$field])) {
                return "Pilihan {$label} tidak sesuai dengan divisi pemohon. Pilih dari daftar yang tersedia.";
            }
        }

        return null;
    }

    private function forSelect(Collection $options): array
    {
        return $options->map(fn ($o) => ['id' => (int) $o['id'], 'name' => $o['name'], 'jabatan' => $o['peran']])
            ->values()->all();
    }
}
