<?php

namespace App\Actions\Forms;

use App\Models\Form;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Close a live form, or reopen a closed one on its latest published version. */
class ChangeFormState
{
    public function close(User $actor, Form $form): void
    {
        $this->move($actor, $form, Form::LIVE, Form::CLOSED, 'form.closed');
    }

    public function reopen(User $actor, Form $form): void
    {
        $this->move($actor, $form, Form::CLOSED, Form::LIVE, 'form.reopened');
    }

    private function move(User $actor, Form $form, string $from, string $to, string $event): void
    {
        DB::transaction(function () use ($actor, $form, $from, $to, $event) {
            $locked = Form::query()->whereKey($form->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== $from || $locked->active_version_id === null) {
                throw ValidationException::withMessages(['state' => 'This form cannot change to '.$to.' from '.$locked->state.'.']);
            }

            $locked->forceFill(['state' => $to])->save();
            $form->setRawAttributes($locked->getAttributes(), true);
            ActivityLogger::record($locked->workspace, $actor, $event, $locked);
        });
    }
}
