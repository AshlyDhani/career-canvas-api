<?php

namespace App\Models;

use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Shared\Enums\Role;
use App\Filament\Support\Panels;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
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
            'role' => Role::class,
        ];
    }

    /**
     * Each account type has its own panel: admins the CMS (/admin), employers
     * the recruitment workspace (/recruit), candidates their account (/account).
     * The advertiser panel (/advertiser) is open to every account, since an
     * employer or an admin can book an advert too; it only ever shows a
     * person their own bookings.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === Panels::ADVERTISER || Panels::idFor($this) === $panel->getId();
    }

    /** The company an employer account manages (none until they set it up). */
    public function employerProfile(): HasOne
    {
        return $this->hasOne(EmployerProfile::class);
    }

    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    public function isCandidate(): bool
    {
        return $this->role === Role::Candidate;
    }

    public function isEmployer(): bool
    {
        return $this->role === Role::Employer;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }
}
