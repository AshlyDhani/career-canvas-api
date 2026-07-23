<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Models\AdminAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Stream D — records privileged actions to the immutable admin_actions log
 * (Module 12). Call once per admin mutation so there is a complete audit trail.
 */
class AdminAudit
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(User $admin, string $action, ?Model $subject = null, ?string $note = null, ?array $metadata = null): AdminAction
    {
        return AdminAction::create([
            'admin_user_id' => $admin->id,
            'action' => $action,
            'subject_type' => $subject !== null ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'note' => $note,
            'metadata' => $metadata,
        ]);
    }
}
