<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'name',
        'username',
        'email',
        'password',
        'role',
        'active',
        'tmk',
        'tanggal_keluar',
        'divisi',
        'jabatan',
        'primary_is_head',
        'primary_is_manager',
        'primary_is_spv',
        'keterangan',
        'default_tidak_makan',
        'perlu_absensi',
        'terima_email',
        'tower',
        'ttd',
    ];
    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [   
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'default_tidak_makan' => 'boolean',
            'perlu_absensi' => 'boolean',
            'terima_email' => 'boolean',
            'primary_is_head' => 'boolean',
            'primary_is_manager' => 'boolean',
            'primary_is_spv' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Pegawai baru tanpa username memakai namanya
        static::creating(function (User $user) {
            if (trim((string) $user->username) === '') {
                $user->username = self::usernameUnik($user->name, null, $user->email);
            }
        });
    }

    /** Username yang belum dipakai orang lain, berdasarkan $dasar (biasanya nama). Kembar diberi angka. */
    public static function usernameUnik(?string $dasar, int|string|null $kecualiId = null, ?string $email = null): string
    {
        $dasar = mb_substr(self::rapikanUsername($dasar) ?: (strstr((string) $email, '@', true) ?: 'pegawai'), 0, 90);
        $username = $dasar;

        for ($n = 2; self::usernameDipakai($username, $kecualiId); $n++) {
            $username = "{$dasar} {$n}";
        }

        return $username;
    }

    /** Buang spasi di ujung dan spasi ganda. */
    public static function rapikanUsername(?string $username): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $username));
    }

    /** Huruf besar/kecil dianggap sama. */
    public static function cariUsername(?string $username)
    {
        return static::query()->whereRaw('LOWER(username) = ?', [mb_strtolower(self::rapikanUsername($username))]);
    }

    private static function usernameDipakai(string $username, int|string|null $kecualiId): bool
    {
        return self::cariUsername($username)
            ->when($kecualiId !== null, fn ($q) => $q->where('id', '!=', $kecualiId))
            ->exists();
    }

    /** Urutan prioritas role untuk menentukan halaman awal & role utama. */
    public const ROLE_PRIORITY = ['admin', 'hrd', 'eksekutif', 'it', 'head', 'atasan', 'site', 'pegawai'];

    /** Role yang boleh melihat data semua divisi. */
    public const ALL_DIVISION_ROLES = ['admin', 'hrd', 'eksekutif', 'it'];

    /** Pegawai yang masih bekerja pada atau setelah $tanggal (tanggal keluar = hari kerja terakhir). */
    public function scopeBekerjaSejak($query, string $tanggal)
    {
        return $query->where(fn ($q) => $q->whereNull('tanggal_keluar')
            ->orWhereDate('tanggal_keluar', '>=', $tanggal));
    }

    public function sudahKeluarPada(string $tanggal): bool
    {
        return $this->tanggal_keluar
            && \Carbon\Carbon::parse($this->tanggal_keluar)->toDateString() < $tanggal;
    }

    /**
     * Status pengganti untuk pegawai yang tidak perlu absensi: FP-TR pada hari kerja tanpa catatan.
     * Null jika ia wajib absen, tanggalnya belum tiba, atau di luar masa kerjanya.
     * Hari libur diperiksa oleh pemanggil.
     */
    public function statusTanpaAbsensi(string $tanggal): ?string
    {
        if ($this->perlu_absensi ?? true) {
            return null;
        }

        $belumMasuk = $this->tmk && \Carbon\Carbon::parse($this->tmk)->toDateString() > $tanggal;

        return $tanggal > now()->toDateString() || $belumMasuk || $this->sudahKeluarPada($tanggal)
            ? null
            : 'FP-TR';
    }

    public function positions(): HasMany
    {
        return $this->hasMany(UserPosition::class);
    }

    /**
     * Semua role milik user: role Spatie digabung dengan kolom lama users.role.
     *
     * @return list<string>
     */
    public function roleNames(): array
    {
        return $this->roles->pluck('name')
            ->push($this->role)
            ->map(fn ($name) => strtolower(trim((string) $name)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** Role tertinggi: bisa membuka semua halaman dan mengubah data siapa pun. */
    public function isAdmin(): bool
    {
        return $this->hasAnyRoleName('admin');
    }

    /**
     * Boleh mengubah data milik $target (data pegawai, role, jatah cuti)?
     * Selain admin: tidak boleh mengubah diri sendiri, apalagi seorang admin.
     */
    public function canManage(User $target): bool
    {
        return $this->isAdmin() || ((int) $target->id !== (int) $this->id && !$target->isAdmin());
    }

    public function hasAnyRoleName(string|array $names): bool
    {
        return count(array_intersect($this->roleNames(), (array) $names)) > 0;
    }

    /**
     * Divisi yang dipimpin user: divisi utama (jika ia head) + jabatan tambahan bertanda head.
     *
     * @return list<string>
     */
    public function headDivisions(): array
    {
        $extra = $this->positions->where('is_head', true)->pluck('divisi');
        $divisions = collect();

        // Pilihan di form pegawai menang; data lama (null) mengikuti role
        $primaryIsHead = $this->primary_is_head
            ?? (in_array(strtolower((string) $this->role), ['head', 'atasan'], true)
                || ($this->hasAnyRoleName(['head', 'atasan']) && $extra->isEmpty()));

        if ($primaryIsHead) {
            $divisions->push($this->divisi);
        }

        return $divisions
            ->merge($extra)
            ->map(fn ($d) => trim((string) $d))
            ->filter()
            ->unique(fn ($d) => self::divisionKey($d))
            ->values()
            ->all();
    }

    /**
     * Boleh membuka dokumen & data pribadi milik $owner (cuti, izin, kehadiran)?
     * Pemiliknya sendiri, role yang melihat semua divisi, atau head dari divisi pemilik.
     */
    public function canViewRecordsOf(?User $owner): bool
    {
        if ($this->hasAnyRoleName(self::ALL_DIVISION_ROLES)) {
            return true;
        }

        if (!$owner) {
            return false;
        }

        return (int) $owner->id === (int) $this->id
            || collect([$owner->divisi])->merge($owner->positions->pluck('divisi'))
                ->contains(fn ($divisi) => $this->isHeadOf($divisi));
    }

    public function isHead(): bool
    {
        return $this->hasAnyRoleName(['head', 'atasan'])
            || $this->primary_is_head
            || $this->positions->contains('is_head', true);
    }

    /** SPV, Manager, atau Direktur: lewat role maupun centang di data pegawai. */
    public function isSpvOrManager(): bool
    {
        return $this->hasAnyRoleName(['spv', 'supervisor', 'manager', 'direktur'])
            || $this->primary_is_manager
            || $this->primary_is_spv
            || $this->positions->contains(fn ($p) => $p->is_manager || $p->is_spv);
    }

    /**
     * Boleh membuka halaman persetujuan cuti (/head/cuti)? Head, SPV, Manager, atau siapa pun
     * yang dipilih sebagai penyetuju. Admin menyetujui lewat Kelola Cuti.
     */
    public function bisaMenyetujuiCuti(): bool
    {
        if ($this->isAdmin()) {
            return false;
        }

        return $this->isHead()
            || $this->hasAnyRoleName(['eksekutif', 'it'])
            || $this->isSpvOrManager()
            || PemakaianCuti::where('uid', '!=', $this->id)
                ->where(fn ($q) => $q->where('diketahui_atasan', $this->id)
                    ->orWhere('diketahui_hrd', $this->id)
                    ->orWhere('disetujui', $this->id))
                ->exists();
    }

    public function isHeadOf(?string $divisi): bool
    {
        return $this->findDivision($this->headDivisions(), $divisi) !== null;
    }

    /**
     * Divisi yang bisa dipilih di halaman Head. Tanpa penugasan head, pakai divisi sendiri.
     *
     * @return list<string>
     */
    public function dashboardDivisions(): array
    {
        $divisions = $this->headDivisions();

        if ($this->divisi && (!$divisions || $this->hasAnyRoleName(['admin', 'eksekutif', 'it']))
            && $this->findDivision($divisions, $this->divisi) === null) {
            array_unshift($divisions, $this->divisi);
        }

        return $divisions;
    }

    public function canViewDivision(?string $divisi): bool
    {
        return $this->hasAnyRoleName(self::ALL_DIVISION_ROLES)
            || $this->findDivision($this->dashboardDivisions(), $divisi) !== null;
    }

    public function homeRouteName(): string
    {
        if ($this->hasAnyRoleName(['admin', 'hrd'])) {
            return 'hrd.dashboard';
        }

        return 'dashboard';
    }

    /** User yang memiliki salah satu role, baik di users.role maupun role Spatie. */
    public function scopeWithAnyRoleName($query, string|array $names)
    {
        $names = (array) $names;

        return $query->where(function ($q) use ($names) {
            $q->whereIn('role', $names)
                ->orWhereHas('roles', fn ($r) => $r->whereIn('name', $names));
        });
    }

    /** Samakan penulisan divisi, termasuk bentuk slug di URL (mis. "human-capital"). */
    public static function divisionKey(?string $divisi): string
    {
        return strtolower(trim(str_replace('-', ' ', (string) $divisi)));
    }

    private function findDivision(array $divisions, ?string $divisi): ?string
    {
        $key = self::divisionKey($divisi);

        foreach ($divisions as $d) {
            if ($key !== '' && self::divisionKey($d) === $key) {
                return $d;
            }
        }

        return null;
    }
}
