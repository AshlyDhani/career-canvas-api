<?php

namespace App\Domains\Admin\Models;

use App\Models\User;
use Database\Factories\Admin\AdminActionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream D — an immutable audit record of one privileged action (Module 12).
 * Written by App\Domains\Admin\Services\AdminAudit on every admin mutation.
 * `action` is a free-form verb slug so new admin operations don't require a
 * schema change.
 */
class AdminAction extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_user_id',
        'action',
        'subject_type',
        'subject_id',
        'note',
        'metadata',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    protected static function newFactory(): AdminActionFactory
    {
        return AdminActionFactory::new();
    }
}
