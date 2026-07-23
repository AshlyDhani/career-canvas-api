<?php

namespace App\Domains\Employer\Models;

use App\Domains\Employer\Enums\UnlockStatus;
use App\Models\User;
use Database\Factories\Employer\ContactUnlockRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream C — the consent gate. An employer's request to see a candidate's
 * contact details; revealed ONLY while status = Accepted (server-enforced).
 */
class ContactUnlockRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'employer_profile_id',
        'candidate_user_id',
        'status',
        'message',
        'responded_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => UnlockStatus::class,
            'responded_at' => 'datetime',
        ];
    }

    public function employerProfile(): BelongsTo
    {
        return $this->belongsTo(EmployerProfile::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_user_id');
    }

    public function isAccepted(): bool
    {
        return $this->status === UnlockStatus::Accepted;
    }

    protected static function newFactory(): ContactUnlockRequestFactory
    {
        return ContactUnlockRequestFactory::new();
    }
}
