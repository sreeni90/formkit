<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Form;
use App\Models\User;
use App\Models\Workspace;

/**
 * Members build drafts. Managers publish, change settings, read responses,
 * export and delete. Every check reloads the membership.
 */
class FormPolicy
{
    private function atLeast(User $user, Workspace $workspace, Role $role): bool
    {
        return $workspace->roleOf($user)?->atLeast($role) ?? false;
    }

    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Member);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $this->atLeast($user, $workspace, Role::Member);
    }

    public function view(User $user, Form $form): bool
    {
        return $this->atLeast($user, $form->workspace, Role::Member);
    }

    public function editDraft(User $user, Form $form): bool
    {
        return $this->atLeast($user, $form->workspace, Role::Member);
    }

    public function publish(User $user, Form $form): bool
    {
        return $this->atLeast($user, $form->workspace, Role::Manager);
    }

    public function manage(User $user, Form $form): bool
    {
        return $this->atLeast($user, $form->workspace, Role::Manager);
    }

    public function viewResponses(User $user, Form $form): bool
    {
        return $this->atLeast($user, $form->workspace, Role::Manager);
    }

    public function exportResponses(User $user, Form $form): bool
    {
        return $this->atLeast($user, $form->workspace, Role::Manager);
    }

    public function deleteResponses(User $user, Form $form): bool
    {
        return $this->atLeast($user, $form->workspace, Role::Manager);
    }
}
