<?php

namespace App\Actions\Forms;

use App\Forms\EmbedOrigins;
use App\Forms\Recipients;
use App\Models\Form;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateFormSettings
{
    public function handle(User $actor, Form $form, array $input): Form
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:200'],
            'notify_user_id' => ['nullable', 'integer'],
            'embed_origins' => ['nullable', 'string', 'max:3000'],
            'retention_days' => ['nullable', Rule::in(array_filter(config('formkit.retention_choices')))],
            'thank_you' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $notify = isset($data['notify_user_id']) ? (int) $data['notify_user_id'] : null;
        if ($notify !== null && ! Recipients::allows($form->workspace, $notify)) {
            throw ValidationException::withMessages(['notify_user_id' => 'Choose a manager with a verified email address.']);
        }

        [$origins, $rejected] = EmbedOrigins::parse($data['embed_origins'] ?? '');
        if ($rejected) {
            throw ValidationException::withMessages(['embed_origins' => 'These are not website origins like https://example.com: '.implode(', ', array_slice($rejected, 0, 5))]);
        }
        if (count($origins) > (int) config('formkit.max_embed_origins')) {
            throw ValidationException::withMessages(['embed_origins' => 'List at most '.config('formkit.max_embed_origins').' websites.']);
        }

        $form->forceFill([
            'title' => $data['title'],
            'notify_user_id' => $notify,
            'embed_origins' => $origins ?: null,
            'retention_days' => isset($data['retention_days']) ? (int) $data['retention_days'] : null,
            'thank_you' => trim((string) ($data['thank_you'] ?? '')) ?: null,
        ])->save();

        ActivityLogger::record($form->workspace, $actor, 'form.settings_updated', $form);

        return $form;
    }
}
