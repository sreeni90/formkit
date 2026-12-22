<?php

namespace Tests\Feature\Forms;

use App\Enums\Role;
use App\Livewire\Forms\Editor;
use App\Models\Form;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A03-02: all six field types can be added, reordered and validated. */
class FormBuilderTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    public function test_a_member_creates_a_form_and_builds_all_six_field_types(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace, Role::Member);

        $this->actingAs($member)->post(route('forms.store', $workspace->slug), ['title' => 'Request a quote'])->assertStatus(303);
        $form = Form::query()->firstOrFail();
        $this->assertSame(Form::DRAFT, $form->state);

        $this->get(route('forms.edit', [$workspace->slug, $form->id]))->assertOk()->assertSee('Add a field');

        $component = Livewire::actingAs($member)->test(Editor::class, ['workspaceId' => $workspace->id, 'formId' => $form->id]);
        foreach (['text', 'email', 'number', 'single', 'multiple', 'dropdown'] as $type) {
            $component->call('addField', $type);
        }
        $component->set('fields.0.label', 'Your name')
            ->set('fields.1.required', true)
            ->call('addOption', 3)
            ->call('moveDown', 0)
            ->call('moveUp', 5)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Draft saved');

        $types = array_column($form->fresh()->draft()['fields'], 'type');
        $this->assertSame(['email', 'text', 'number', 'single', 'dropdown', 'multiple'], $types);
        $this->assertSame('Your name', $form->fresh()->draft()['fields'][1]['label']);
        $this->assertCount(3, $form->fresh()->draft()['fields'][3]['options']);
        $this->assertNull($form->fresh()->active_version_id, 'Saving a draft never publishes.');
    }

    public function test_invalid_drafts_show_errors_next_to_the_field(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->draftForm($workspace);

        Livewire::actingAs($workspace->owner)->test(Editor::class, ['workspaceId' => $workspace->id, 'formId' => $form->id])
            ->set('fields.0.label', '')
            ->set('fields.2.key', 'f_email')
            ->set('fields.1.options.0.label', '')
            ->call('save')
            ->assertHasErrors(['fields.0.label', 'fields.2.key', 'fields.1.options.0.label'])
            ->assertSee('The draft was not saved');

        $this->assertSame('Email', $form->fresh()->draft()['fields'][0]['label'], 'Nothing was saved.');
    }

    public function test_the_draft_endpoint_rejects_duplicate_field_ids(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->draftForm($workspace);
        $schema = $this->quoteSchema();
        $schema['fields'][1]['key'] = 'f_email';

        $this->actingAs($workspace->owner)->putJson(route('forms.draft', [$workspace->slug, $form->id]), ['schema' => $schema])
            ->assertStatus(422)->assertJsonValidationErrors('fields.1.key');

        $schema['fields'][1]['key'] = 'f_budget';
        $this->putJson(route('forms.draft', [$workspace->slug, $form->id]), ['schema' => $schema])->assertOk()->assertJson(['saved' => true]);
    }

    public function test_renaming_a_label_keeps_the_stable_key(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->draftForm($workspace);

        Livewire::actingAs($workspace->owner)->test(Editor::class, ['workspaceId' => $workspace->id, 'formId' => $form->id])
            ->set('fields.1.label', 'Budget range')->call('save')->assertHasNoErrors();

        $field = $form->fresh()->draft()['fields'][1];
        $this->assertSame(['f_budget', 'Budget range'], [$field['key'], $field['label']]);
    }

    public function test_preview_checks_answers_without_storing_them(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->draftForm($workspace);
        $this->actingAs($workspace->owner);

        $this->get(route('forms.preview', [$workspace->slug, $form->id]))->assertOk()->assertSee('Project brief')->assertSee('We use your answers');
        $this->post(route('forms.preview', [$workspace->slug, $form->id]), ['answers' => ['f_brief' => 'Hi']])
            ->assertOk()->assertSee('Please fix these problems')->assertSee('Please answer: Email')->assertSee('>Hi</textarea>', false);
        $this->post(route('forms.preview', [$workspace->slug, $form->id]), ['answers' => $this->validAnswers()])
            ->assertOk()->assertSee('These answers pass every rule');

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_forms_from_another_workspace_are_not_found(): void
    {
        $mine = Workspace::factory()->create();
        $theirs = Workspace::factory()->create();
        $theirForm = $this->draftForm($theirs);

        $this->actingAs($mine->owner);
        $this->get(route('forms.edit', [$mine->slug, $theirForm->id]))->assertNotFound();
        $this->putJson(route('forms.draft', [$mine->slug, $theirForm->id]), ['schema' => $this->quoteSchema()])->assertNotFound();
        $this->post(route('forms.publish', [$mine->slug, $theirForm->id]))->assertNotFound();
        Livewire::actingAs($mine->owner)->test(Editor::class, ['workspaceId' => $mine->id, 'formId' => $theirForm->id])->assertStatus(404);
    }
}
