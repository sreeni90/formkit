<?php

namespace App\Actions\Forms;

use App\Forms\FormSchema;
use App\Models\Form;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves the editor's schema as the draft. Published versions are untouched,
 * so visitors keep seeing the live version until a manager publishes again.
 */
class SaveDraft
{
    public function handle(User $actor, Form $form, mixed $schema, ?string $title = null): Form
    {
        $normalized = FormSchema::normalize($schema);

        return DB::transaction(function () use ($form, $normalized, $title) {
            $form->forceFill(array_filter([
                'draft_json' => $normalized,
                'title' => $title,
            ], fn ($v) => $v !== null))->save();

            return $form;
        });
    }
}
