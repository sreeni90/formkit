<?php

namespace App\Forms;

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Collection;

/**
 * People who may receive new-response alerts: active managers and the owner
 * with a verified email address. Alerts never contain the answers.
 */
class Recipients
{
    /** @return Collection<int, User> */
    public static function for(Workspace $workspace): Collection
    {
        return User::query()
            ->whereNotNull('email_verified_at')
            ->whereHas('memberships', fn ($q) => $q->active()->where('workspace_id', $workspace->getKey()))
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => $workspace->roleOf($user)?->atLeast(Role::Manager))
            ->values();
    }

    public static function allows(Workspace $workspace, ?int $userId): bool
    {
        return $userId !== null && self::for($workspace)->contains('id', $userId);
    }
}
