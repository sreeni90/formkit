<?php

// Demo data with long labels for the browser pass (tests/Browser/run.mjs).
// Run after `starter:install`: php tests/Browser/seed.php
// Uses the app's own actions, so the same rules apply as in the app.
// The public form's address has a random part, so it is written to
// storage/app/browser-pass.json for the browser pass to visit.

use App\Actions\Forms\CreateForm;
use App\Actions\Forms\PublishForm;
use App\Actions\Forms\RecordSubmission;
use App\Actions\Forms\SaveDraft;
use App\Forms\FormSchema;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$owner = User::query()->where('email', 'owner@example.org')->firstOrFail();
$workspace = $owner->workspaces()->firstOrFail();

$form = app(CreateForm::class)->handle($owner, $workspace, 'Volunteer application for the community seed library and allotment gardens');
app(SaveDraft::class)->handle($owner, $form, [
    'fields' => [
        ['key' => 'f_email', 'type' => 'email', 'label' => 'Email address we can use to confirm your volunteering shifts', 'required' => true],
        ['key' => 'f_days', 'type' => 'single', 'label' => 'Which days can you usually help at the seed library?', 'required' => true, 'options' => [
            ['key' => 'o_weekday', 'label' => 'Weekday mornings before the library opens to the public'],
            ['key' => 'o_weekend', 'label' => 'Weekend afternoons'],
        ]],
        ['key' => 'f_notes', 'type' => 'text', 'label' => 'Anything else we should know', 'multiline' => true, 'max' => 2000],
    ],
    'consent' => 'We use your answers only to organise volunteering shifts and delete them after one season.',
    'submit_label' => 'Send my application',
]);
$form = $form->fresh();
app(PublishForm::class)->handle($owner, $form);
$form = $form->fresh();
$version = $form->activeVersion;
$answers = FormSchema::validateAnswers($version->schema_json, [
    'f_email' => 'a.very.long.volunteer.address@northern-hemisphere-gardening.example.org',
    'f_days' => 'o_weekday',
    'f_notes' => 'I have kept seed records for twelve years and would like to help catalogue the heritage tomato collection.',
]);
app(RecordSubmission::class)->handle($form, $version, str_repeat('b', 32), $answers);

app(CreateForm::class)->handle($owner, $workspace, 'Draft survey');

file_put_contents(storage_path('app/browser-pass.json'), json_encode([
    'guestPaths' => ['/f/'.$form->slug],
    'keyScreens' => [['name' => 'public-form', 'match' => '^/f/'.$form->slug.'$', 'label' => 'Public form'],
        ['name' => 'public-form-error', 'match' => '^/f/'.$form->slug.'/responses-error$', 'label' => 'Public form with errors']],
    'errorForms' => [['name' => 'public form left empty', 'path' => '/f/'.$form->slug, 'removeRequired' => true, 'fields' => ['#f-f_email' => 'not-an-email']]],
]));

echo "Seeded 2 forms and 1 response.\n";
