<?php

namespace App\Actions\Forms;

use App\Forms\FormSchema;
use App\Forms\Recipients;
use App\Models\Form;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

class CreateForm
{
    public function handle(User $actor, Workspace $workspace, string $title): Form
    {
        return DB::transaction(function () use ($actor, $workspace, $title) {
            $recipients = Recipients::for($workspace);
            $notify = $recipients->firstWhere('id', $actor->id) ?? $recipients->firstWhere('id', $workspace->owner_user_id) ?? $recipients->first();

            $form = Form::query()->create([
                'workspace_id' => $workspace->id,
                'slug' => Form::uniqueSlugFrom($title),
                'title' => $title,
                'state' => Form::DRAFT,
                'draft_json' => FormSchema::empty(),
                'notify_user_id' => $notify?->id,
                'retention_days' => null,
                'created_by' => $actor->id,
            ]);

            ActivityLogger::record($workspace, $actor, 'form.created', $form, ['title' => $title]);

            return $form;
        });
    }
}
