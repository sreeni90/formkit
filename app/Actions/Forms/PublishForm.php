<?php

namespace App\Actions\Forms;

use App\Forms\FormSchema;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Freezes the draft as a new version and moves the active pointer in one
 * transaction. Visitors who still have an older version open are asked to
 * reload when they submit.
 */
class PublishForm
{
    public function handle(User $actor, Form $form): FormVersion
    {
        return DB::transaction(function () use ($actor, $form) {
            $locked = Form::query()->whereKey($form->getKey())->lockForUpdate()->firstOrFail();
            $schema = FormSchema::normalize($locked->draft());

            if ($schema['fields'] === []) {
                throw ValidationException::withMessages(['publish' => 'Add at least one field before publishing.']);
            }

            $active = $locked->active_version_id ? FormVersion::query()->find($locked->active_version_id) : null;

            if ($active && $active->schema_json == $schema) {
                // Nothing changed: keep the version, just make sure the form is live.
                $version = $active;
            } else {
                $version = FormVersion::query()->create([
                    'form_id' => $locked->id,
                    'version_no' => (int) $locked->versions()->max('version_no') + 1,
                    'schema_json' => $schema,
                    'published_by' => $actor->id,
                    'published_at' => now(),
                ]);
            }

            $locked->forceFill(['active_version_id' => $version->id, 'state' => Form::LIVE, 'draft_json' => $schema])->save();
            $form->setRawAttributes($locked->getAttributes(), true);

            ActivityLogger::record($locked->workspace, $actor, 'form.published', $locked, ['version' => $version->version_no]);

            return $version;
        });
    }
}
