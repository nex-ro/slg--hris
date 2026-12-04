<?php

namespace App\Services;

use App\Models\OrgOption;
use App\Models\Setting;
use App\Models\SuratDinas;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Alur ACC surat dinas:
 * ACC berurutan, satu per satu:
 * Staff/Manager : Head/Manager/SPV Divisi (dipilih pemohon, default head) -> Head HRD -> Head Finance.
 * Head          : Head HRD -> Head Finance -> Head Direksi.
 */
class DinasApproval
{
    public const LABELS = [
        'atasan' => 'Head Divisi',
        'hrd' => 'Head HRD',
        'finance' => 'Head Finance',
        'direksi' => 'Direksi',
    ];

    private const MANAGER = 2;

    private const SPV = 1;

    private const KEYWORDS = [
        'hrd' => ['hrd', 'human'],
        'finance' => ['finance', 'keuangan'],
        'direksi' => ['direksi', 'direktur', 'director'],
    ];

    // Jika ada beberapa divisi finance, yang memuat kata ini didahulukan,
    // mis. "Tax, Finance, & Accounting" sebelum "Finance Controller & Trading"
    private const PREFERRED = [
        'finance' => ['accounting', 'akuntansi', 'tax', 'pajak'],
    ];

    private ?Collection $users = null;

    private array $divisions = [];

    /**
     * Divisi untuk tahap HRD/Finance/Direksi: dari pengaturan, atau ditebak dari nama divisi.
     * Jika divisi pengaturan belum punya head, dipakai divisi senama yang sudah punya head.
     */
    public function divisionFor(string $slot): ?string
    {
        if (!array_key_exists($slot, $this->divisions)) {
            $configured = Setting::getValue("dinas_divisi_{$slot}", '') ?: null;

            $matches = collect(OrgOption::names('divisi'))
                ->filter(fn ($name) => \Illuminate\Support\Str::contains(strtolower($name), self::KEYWORDS[$slot]))
                // Nama yang persis sama dengan kata kunci didahulukan, mis. "HRD" sebelum "Admin HRD"
                ->sortBy(fn ($name) => match (true) {
                    in_array(strtolower(trim($name)), self::KEYWORDS[$slot], true) => 0,
                    \Illuminate\Support\Str::contains(strtolower($name), self::PREFERRED[$slot] ?? []) => 1,
                    default => 2,
                })
                ->values();

            $this->divisions[$slot] = collect([$configured])->merge($matches)->filter()
                ->first(fn ($name) => $this->headOfDivision($name) !== null)
                ?? $configured
                ?? $matches->first();
        }

        return $this->divisions[$slot];
    }

    private function activeUsers(): Collection
    {
        return $this->users ??= User::with(['roles', 'positions'])->where('active', 1)->whereNull('tanggal_keluar')->get();
    }

    private function headOfDivision(?string $divisi): ?User
    {
        return $divisi ? $this->activeUsers()->first(fn ($u) => $u->isHeadOf($divisi)) : null;
    }

    /**
     * Pilihan Pemberi Tugas (Atasan Langsung) untuk pemohon: head, manager, dan SPV di
     * divisi-divisinya, divisi utama didahulukan. Divisi yang dipimpin pemohon sendiri dilewati.
     * Selain head, hanya yang tingkatnya di atas pemohon (Manager > SPV > staff).
     */
    public function atasanOptions(User $requester): Collection
    {
        $divisions = collect([$requester->divisi])
            ->merge($requester->positions->pluck('divisi'))
            ->filter()
            ->unique(fn ($d) => strtolower(trim($d)))
            ->reject(fn ($d) => $requester->isHeadOf($d));

        $others = $this->activeUsers()->where('id', '!=', $requester->id);
        $option = fn (User $u, string $peran, string $divisi, bool $head) => [
            'id' => $u->id, 'name' => $u->name, 'divisi' => $divisi, 'peran' => "{$peran} {$divisi}", 'is_head' => $head,
        ];

        $options = $divisions->flatMap(fn ($d) => $others->filter(fn ($u) => $u->isHeadOf($d))
            ->map(fn ($u) => $option($u, 'Head', $d, true))->values());

        foreach ([self::MANAGER => 'Manager', self::SPV => 'SPV'] as $level => $peran) {
            $options = $options->concat($divisions
                ->filter(fn ($d) => $level > $this->levelIn($requester, $d))
                ->flatMap(fn ($d) => $others->filter(fn ($u) => $this->levelIn($u, $d) === $level)
                    ->sortBy('name')->map(fn ($u) => $option($u, $peran, $d, false))->values()));
        }

        return $options->unique('id')->values();
    }

    /**
     * Semua Head, Manager, dan SPV: dipakai bila pemohon tidak punya pilihan dari divisinya sendiri
     * (tidak login, pemohon adalah head, atau divisinya belum punya atasan). Staff tidak pernah masuk.
     */
    public function pimpinanOptions(?User $except = null): Collection
    {
        $names = [self::MANAGER => 'Manager', self::SPV => 'SPV'];

        return $this->activeUsers()
            ->reject(fn (User $u) => $except && (int) $u->id === (int) $except->id)
            ->map(function (User $u) use ($names) {
                $head = $u->headDivisions()[0] ?? null;
                if ($head) {
                    return ['id' => $u->id, 'name' => $u->name, 'divisi' => $head, 'peran' => "Head {$head}", 'level' => 3];
                }

                $best = collect([$u->divisi])->merge($u->positions->pluck('divisi'))->filter()
                    ->map(fn ($d) => ['divisi' => $d, 'level' => $this->levelIn($u, $d)])
                    ->sortByDesc('level')->first();

                return ($best['level'] ?? 0) === 0 ? null : [
                    'id' => $u->id, 'name' => $u->name, 'divisi' => $best['divisi'],
                    'peran' => "{$names[$best['level']]} {$best['divisi']}", 'level' => $best['level'],
                ];
            })
            ->filter()
            ->sortBy([['divisi', 'asc'], ['level', 'desc'], ['name', 'asc']])
            ->values();
    }

    /** Pemberi tugas untuk pengajuan seorang Head: Direktur (head divisi Direksi didahulukan). */
    public function direkturOptions(?User $except = null): Collection
    {
        $divisi = $this->divisionFor('direksi');
        if (!$divisi) {
            return collect();
        }

        return $this->activeUsers()
            ->reject(fn (User $u) => $except && (int) $u->id === (int) $except->id)
            ->filter(fn (User $u) => $u->isHeadOf($divisi)
                || collect([[$u->divisi, $u->jabatan]])
                    ->merge($u->positions->map(fn ($p) => [$p->divisi, $p->jabatan]))
                    ->contains(fn ($row) => strcasecmp(trim((string) $row[0]), trim($divisi)) === 0
                        && preg_match('/direktur|director/i', (string) $row[1]) === 1))
            ->sortBy([fn (User $a, User $b) => [!$a->isHeadOf($divisi), $a->name] <=> [!$b->isHeadOf($divisi), $b->name]])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'divisi' => $divisi, 'peran' => 'Direktur'])
            ->values();
    }

    /** Seluruh orang HRD: divisi HRD atau role hrd; Head, Manager, SPV, lalu staff. */
    public function anggotaHrd(?User $except = null): Collection
    {
        $divisi = $this->divisionFor('hrd');
        $names = [3 => 'Head', self::MANAGER => 'Manager', self::SPV => 'SPV', 0 => 'Staff'];

        return $this->activeUsers()
            ->reject(fn (User $u) => $except && (int) $u->id === (int) $except->id)
            ->filter(fn (User $u) => $u->hasAnyRoleName('hrd') || ($divisi && $this->inDivision($u, $divisi)))
            ->map(function (User $u) use ($divisi, $names) {
                $level = !$divisi ? 0 : ($u->isHeadOf($divisi) ? 3 : $this->levelIn($u, $divisi));

                return [
                    'id' => $u->id, 'name' => $u->name, 'level' => $level, 'is_head' => $level === 3,
                    'peran' => $names[$level] . ' ' . ($divisi ?: 'HRD'),
                ];
            })
            ->sortBy([['level', 'desc'], ['name', 'asc']])
            ->values();
    }

    /** Rekan satu divisi (divisi utama maupun tambahan). */
    public function rekanDivisi(User $user): Collection
    {
        $divisions = collect([$user->divisi])->merge($user->positions->pluck('divisi'))->filter();

        return $this->activeUsers()
            ->where('id', '!=', $user->id)
            ->map(function (User $u) use ($divisions) {
                $shared = $divisions->first(fn ($d) => $this->inDivision($u, $d));

                return $shared ? ['id' => $u->id, 'name' => $u->name, 'peran' => $shared] : null;
            })
            ->filter()
            ->sortBy('name')
            ->values();
    }

    private function inDivision(User $user, string $divisi): bool
    {
        return collect([$user->divisi])->merge($user->positions->pluck('divisi'))
            ->contains(fn ($d) => strcasecmp(trim((string) $d), trim($divisi)) === 0);
    }

    /** Pilihan bawaan: head divisi utama pemohon. */
    public function defaultAtasanId(User $requester): ?int
    {
        return $this->atasanOptions($requester)->first(
            fn ($o) => $o['is_head'] && strcasecmp(trim($o['divisi']), trim((string) $requester->divisi)) === 0
        )['id'] ?? null;
    }

    /** Tingkat tertinggi user di sebuah divisi, dari centang Manager/SPV di data pegawai. */
    private function levelIn(User $user, string $divisi): int
    {
        $rows = collect([[$user->divisi, $user->primary_is_manager, $user->primary_is_spv]])
            ->merge($user->positions->map(fn ($p) => [$p->divisi, $p->is_manager, $p->is_spv]))
            ->filter(fn ($row) => strcasecmp(trim((string) $row[0]), trim($divisi)) === 0);

        if ($rows->contains(fn ($row) => (bool) $row[1])) {
            return self::MANAGER;
        }

        return $rows->contains(fn ($row) => (bool) $row[2]) ? self::SPV : 0;
    }

    // Isian jabatan yang hanya berupa tingkatan; dilengkapi nama divisinya
    private const JABATAN_UMUM = ['', 'head', 'atasan', 'manager', 'spv', 'supervisor', 'staff', 'staf', 'pegawai', 'karyawan'];

    /** Jabatan yang ditulis di bawah tanda tangan pemohon pada PDF. */
    public function jabatanPemohon(SuratDinas $surat): string
    {
        $requester = $surat->uid ? $surat->user : null;

        if (!$requester) {
            return trim((string) $surat->jabatan) ?: 'User';
        }

        $divisi = $requester->isHeadOf($requester->divisi)
            ? $requester->divisi
            : ($requester->headDivisions()[0] ?? $requester->divisi);

        return $this->satuJabatan($requester, $divisi) ?: (trim((string) $surat->jabatan) ?: 'User');
    }

    /**
     * Jabatan penandatangan sebuah tahap, diambil dari data pegawainya. Bila ia punya beberapa
     * jabatan, hanya satu yang ditulis: yang sesuai dengan divisi tahap tersebut.
     * Null jika penandatangannya tidak diketahui.
     */
    public function jabatanTtd(string $slot, SuratDinas $surat): ?string
    {
        $decision = $this->decisions($surat)->get($slot);

        if ($decision) {
            $signer = $decision['user_id'] ? User::with(['roles', 'positions'])->find($decision['user_id']) : null;
            if (!$signer) {
                return $decision['jabatan'] ?: null;
            }
        } elseif (!($signer = $this->signerFor($slot, $surat))) {
            return null;
        }

        if ($slot !== 'atasan') {
            return $this->satuJabatan($signer, $this->divisionFor($slot), $slot);
        }

        $requester = $surat->uid ? $surat->user : null;
        $divisi = ($requester ? $this->atasanOptions($requester)->firstWhere('id', $signer->id)['divisi'] ?? null : null)
            ?? $signer->headDivisions()[0] ?? $signer->divisi;

        return $this->satuJabatan($signer, $divisi, $slot);
    }

    private function satuJabatan(User $user, ?string $divisi, ?string $slot = null): ?string
    {
        $row = $this->pilihBaris($user, User::divisionKey($divisi), self::PREFERRED[$slot] ?? []);
        [$jabatan, $d] = [trim((string) $row[0]), trim((string) $row[1])];

        if (!in_array(strtolower($jabatan), self::JABATAN_UMUM, true)) {
            return $jabatan;
        }

        if ($slot === 'direksi') {
            return 'Direktur';
        }

        $peran = match (true) {
            $user->isHeadOf($d) => 'Head Of',
            $this->levelIn($user, $d) === self::MANAGER => 'Manager',
            $this->levelIn($user, $d) === self::SPV => 'SPV',
            default => $jabatan,
        };

        return trim("{$peran} {$d}") ?: null;
    }

    /** @return array{0: ?string, 1: ?string} [jabatan, divisi] */
    private function pilihBaris(User $user, string $divisiKey, array $preferred): array
    {
        $rows = collect([[$user->jabatan, $user->divisi]])
            ->merge($user->positions->map(fn ($p) => [$p->jabatan, $p->divisi]));

        $cocok = $rows->filter(fn ($r) => User::divisionKey($r[1]) === $divisiKey);
        $calon = $cocok->isNotEmpty() ? $cocok : $rows;

        return $calon->first(fn ($r) => \Illuminate\Support\Str::contains(strtolower((string) $r[0]), $preferred))
            ?? $calon->first();
    }

    /** Sebutan penandatangan tahap atasan, mis. "Head IT", "Manager IT", atau "SPV HRD". */
    public function atasanTitle(SuratDinas $surat): string
    {
        $saved = $this->decisions($surat)->get('atasan')['jabatan'] ?? null;
        if ($saved) {
            return $saved;
        }

        $requester = $surat->uid ? $surat->user : null;
        $signer = $this->signerFor('atasan', $surat);

        if (!$signer) {
            return $requester?->divisi ? "Head {$requester->divisi}" : self::LABELS['atasan'];
        }

        $option = $requester ? $this->atasanOptions($requester)->firstWhere('id', $signer->id) : null;

        return $option['peran'] ?? 'Atasan Langsung';
    }

    public function isHeadLetter(SuratDinas $surat): bool
    {
        $saysHead = strtolower(trim((string) $surat->jabatan)) === 'head';
        $requester = $surat->uid ? $surat->user : null;

        if (!$requester) {
            return $saysHead;
        }

        return $requester->isHeadOf($requester->divisi) || ($saysHead && $requester->headDivisions() !== []);
    }

    /** Orang yang seharusnya menandatangani sebuah tahap. */
    public function signerFor(string $slot, SuratDinas $surat): ?User
    {
        if ($slot !== 'atasan') {
            return $this->headOfDivision($this->divisionFor($slot));
        }

        $requester = $surat->uid ? $surat->user : null;
        $chosen = $surat->pemberi_tugas_id
            ? $this->activeUsers()->firstWhere('id', (int) $surat->pemberi_tugas_id)
            : null;

        // Head/Manager/SPV yang dipilih pemohon
        if ($requester && $chosen && $this->atasanOptions($requester)->contains('id', $chosen->id)) {
            return $chosen;
        }

        // Selain itu head divisi pemohon; tanpa head (atau pemohon tanpa akun): pemberi tugas
        return $this->headOfDivision($requester?->divisi) ?? $surat->pemberiTugasUser;
    }

    /** Tahap yang wajib; pemohon tidak meng-ACC pengajuannya sendiri. */
    public function requiredSlots(SuratDinas $surat): array
    {
        $slots = $this->isHeadLetter($surat) ? ['hrd', 'finance', 'direksi'] : ['atasan', 'hrd', 'finance'];

        return array_values(array_filter(
            $slots,
            fn ($slot) => !$surat->uid || (int) $this->signerFor($slot, $surat)?->id !== (int) $surat->uid
        ));
    }

    public function decisions(SuratDinas $surat): Collection
    {
        $decisions = $surat->approvals->keyBy('slot')->map(fn ($a) => [
            'user_id' => $a->user_id, 'nama' => $a->nama, 'jabatan' => $a->jabatan,
            'status' => $a->status, 'catatan' => $a->catatan, 'tanggal' => $a->decided_at,
        ]);

        // ACC atasan yang tercatat sebelum alur ini
        if (!$decisions->has('atasan') && $surat->status_atasan) {
            $decisions['atasan'] = [
                'user_id' => $surat->disetujui_atasan_id, 'nama' => $surat->disetujui_atasan_nama,
                'jabatan' => $surat->disetujui_atasan_jabatan, 'status' => $surat->status_atasan,
                'catatan' => $surat->catatan_atasan, 'tanggal' => $surat->disetujui_atasan_pada,
            ];
        }

        // Surat lama yang sudah final tetap menampilkan penandatangan HRD-nya
        if ($surat->approvals->isEmpty() && $surat->status === 'Disetujui' && $surat->disetujui_oleh_nama) {
            $decisions['hrd'] = [
                'user_id' => $surat->disetujui_oleh_id, 'nama' => $surat->disetujui_oleh_nama,
                'jabatan' => $surat->disetujui_oleh_jabatan, 'status' => 'Disetujui',
                'catatan' => null, 'tanggal' => $surat->disetujui_pada,
            ];
        }

        return $decisions;
    }

    /** Daftar tahap beserta nama penandatangan, untuk tampilan dan PDF. */
    public function steps(SuratDinas $surat): array
    {
        $decisions = $this->decisions($surat);
        $required = $this->requiredSlots($surat);
        $all = $this->isHeadLetter($surat) ? ['hrd', 'finance', 'direksi'] : ['atasan', 'hrd', 'finance'];

        return collect($all)->mapWithKeys(function ($slot) use ($surat, $decisions, $required) {
            $decision = $decisions->get($slot);

            return [$slot => [
                'slot' => $slot,
                'label' => $slot === 'atasan' ? $this->atasanTitle($surat) : self::LABELS[$slot],
                'required' => in_array($slot, $required, true),
                'status' => $decision['status'] ?? null,
                'user_id' => $decision['user_id'] ?? null,
                'nama' => $decision['nama'] ?? $this->signerFor($slot, $surat)?->name,
                'catatan' => $decision['catatan'] ?? null,
                'tanggal' => $decision['tanggal'] ?? null,
            ]];
        })->all();
    }

    private function eligible(User $user, string $slot, SuratDinas $surat): bool
    {
        if ((int) $surat->uid === (int) $user->id) {
            return false;
        }

        if ($slot !== 'atasan') {
            return $user->isHeadOf($this->divisionFor($slot));
        }

        return (int) $this->signerFor($slot, $surat)?->id === (int) $user->id;
    }

    /** Tahap wajib yang belum diputuskan, sesuai urutan ACC. */
    private function openSlots(SuratDinas $surat): array
    {
        $decisions = $this->decisions($surat);

        return array_values(array_filter($this->requiredSlots($surat), fn ($s) => !$decisions->has($s)));
    }

    /**
     * Tahap yang saat ini bisa diputuskan oleh user. ACC berurutan: hanya giliran terdepan,
     * beserta tahap berikutnya yang langsung menyusul jika dipegang orang yang sama.
     */
    public function pendingSlotsFor(User $user, SuratDinas $surat): array
    {
        if (in_array($surat->status, ['Disetujui', 'Ditolak'], true)) {
            return [];
        }

        $mine = [];
        foreach ($this->openSlots($surat) as $slot) {
            if (!$this->eligible($user, $slot, $surat)) {
                break;
            }
            $mine[] = $slot;
        }

        return $mine;
    }

    public function isFullyApproved(SuratDinas $surat): bool
    {
        $decisions = $this->decisions($surat);

        foreach ($this->requiredSlots($surat) as $slot) {
            if (($decisions->get($slot)['status'] ?? null) !== 'Disetujui') {
                return false;
            }
        }

        return true;
    }

    /** Tahap yang sedang menunggu giliran. */
    public function currentSlot(SuratDinas $surat): ?string
    {
        return $this->openSlots($surat)[0] ?? null;
    }

    /** Penandatangan tahap yang sedang menunggu, untuk notifikasi email. */
    public function waitingSigners(SuratDinas $surat): Collection
    {
        $slot = $this->currentSlot($surat);

        return collect($slot ? [$this->signerFor($slot, $surat)] : [])->filter()->values();
    }

    public function isFinalApprover(User $user): bool
    {
        foreach (['hrd', 'finance', 'direksi'] as $slot) {
            if ($user->isHeadOf($this->divisionFor($slot))) {
                return true;
            }
        }

        return false;
    }
}
