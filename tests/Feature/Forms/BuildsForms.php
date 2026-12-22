<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\CreateForm;
use App\Actions\Forms\PublishForm;
use App\Actions\Forms\SaveDraft;
use App\Models\Form;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Testing\TestResponse;

trait BuildsForms
{
    /** The "Request a quote" form from the handbook example. */
    protected function quoteSchema(): array
    {
        return [
            'fields' => [
                ['key' => 'f_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                ['key' => 'f_budget', 'type' => 'single', 'label' => 'Budget', 'required' => true, 'options' => [
                    ['key' => 'o_small', 'label' => 'Under $5k'],
                    ['key' => 'o_large', 'label' => '$5k or more'],
                ]],
                ['key' => 'f_brief', 'type' => 'text', 'label' => 'Project brief', 'multiline' => true, 'max' => 2000],
            ],
            'consent' => 'We use your answers only to reply to this request.',
            'submit_label' => 'Request a quote',
        ];
    }

    protected function draftForm(Workspace $workspace, ?array $schema = null, ?User $actor = null): Form
    {
        $actor ??= $workspace->owner;
        $form = app(CreateForm::class)->handle($actor, $workspace, 'Request a quote');
        app(SaveDraft::class)->handle($actor, $form, $schema ?? $this->quoteSchema());

        return $form->fresh();
    }

    protected function liveForm(Workspace $workspace, ?array $schema = null, ?User $actor = null): Form
    {
        $form = $this->draftForm($workspace, $schema, $actor);
        app(PublishForm::class)->handle($actor ?? $workspace->owner, $form);

        return $form->fresh();
    }

    /** The hidden nonce fields from a rendered public form. */
    protected function nonceFrom(TestResponse $response): array
    {
        $html = $response->getContent();
        $fields = [];
        foreach (['request_key', 'version', 'expires', 'signature'] as $name) {
            preg_match('/name="'.$name.'" value="([^"]*)"/', $html, $m);
            $fields[$name] = $m[1] ?? null;
        }

        return $fields;
    }

    protected function openForm(Form $form): array
    {
        return $this->nonceFrom($this->get(route('public-forms.show', $form->slug))->assertOk());
    }

    protected function sendAnswers(Form $form, array $nonce, array $answers, array $extra = []): TestResponse
    {
        return $this->post(route('public-forms.submit', $form->slug), array_merge($nonce, ['answers' => $answers], $extra));
    }

    protected function validAnswers(): array
    {
        return ['f_email' => 'lead@example.com', 'f_budget' => 'o_small', 'f_brief' => 'A new website for our studio.'];
    }
}
