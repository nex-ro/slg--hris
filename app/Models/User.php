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
            'primary_is_head' => 'boolean',
            'primary_is_manager' => 'boolean',
            'primary_is_spv' => 'boolean',
        ];
    }

    /** Urutan prioritas role untuk menentukan halaman awal & role utama. */
    public const ROLE_PRIORITY = ['admin', 'hrd', 'eksekutif', 'it', 'head', 'atasan', 'site', 'pegawai'];

    /** Role yang boleh melihat data semua divisi. */
    public const ALL_DIVISION_ROLES = ['admin', 'hrd', 'eksekutif', 'it'];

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
