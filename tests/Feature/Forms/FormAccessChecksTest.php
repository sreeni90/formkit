<?php

namespace Tests\Feature\Forms;

use App\Enums\Role;
use App\Livewire\Forms\Editor;
use App\Models\Form;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Shared checks S-T03, S-T04 and S-T08 applied to FormKit's own screens. */
class FormAccessChecksTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    public function test_a_member_removed_with_the_builder_open_cannot_save(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace, Role::Member);
        $form = $this->draftForm($workspace);

        $editor = Livewire::actingAs($member)->test(Editor::class, ['workspaceId' => $workspace->id, 'formId' => $form->id]);
        $member->memberships()->update(['revoked_at' => now()]);

        $editor->set('fields.0.label', 'Changed after removal')->call('save')->assertStatus(404);
        $this->assertSame('Email', $form->fresh()->draft()['fields'][0]['label']);
        $this->actingAs($member)->get(route('forms.index', $workspace->slug))->assertNotFound();
    }

    public function test_a_demoted_manager_cannot_publish_or_export(): void
    {
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);
        $form = $this->draftForm($workspace);
        $manager->memberships()->update(['role' => Role::Member->value]);

        $this->actingAs($manager)->post(route('forms.publish', [$workspace->slug, $form->id]))->assertForbidden();
        $this->get(route('forms.export', [$workspace->slug, $form->id]))->assertForbidden();
        $this->assertSame(Form::DRAFT, $form->fresh()->state);
    }

    public function test_hidden_fields_cannot_change_protected_form_attributes(): void
    {
        $theirs = Workspace::factory()->create();
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $before = $form->only(['workspace_id', 'slug', 'state', 'active_version_id', 'created_by']);

        $this->actingAs($workspace->owner)->put(route('forms.settings.update', [$workspace->slug, $form->id]), [
            'title' => 'Renamed',
            'workspace_id' => $theirs->id,
            'slug' => 'taken-over',
            'state' => Form::DRAFT,
            'active_version_id' => 999,
            'created_by' => $theirs->owner_user_id,
        ])->assertStatus(303);

        $form->refresh();
        $this->assertSame('Renamed', $form->title);
        $this->assertSame($before, $form->only(['workspace_id', 'slug', 'state', 'active_version_id', 'created_by']));

        $this->post(route('forms.store', $workspace->slug), ['title' => 'Another', 'workspace_id' => $theirs->id, 'state' => Form::LIVE])->assertStatus(303);
        $this->assertSame([$workspace->id, Form::DRAFT], [Form::query()->latest('id')->first()->workspace_id, Form::query()->latest('id')->first()->state]);
    }

    public function test_form_screens_have_labels_landmarks_and_long_titles_wrap(): void
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $long = str_repeat('Very long form title ', 9);
        $form = $this->liveForm($workspace);
        $form->forceFill(['title' => trim($long)])->save();
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers());
        $this->actingAs($workspace->owner);

        $pages = [
            route('forms.index', $workspace->slug),
            route('forms.show', [$workspace->slug, $form->id]),
            route('forms.edit', [$workspace->slug, $form->id]),
            route('forms.preview', [$workspace->slug, $form->id]),
            route('forms.settings', [$workspace->slug, $form->id]),
            route('forms.responses', [$workspace->slug, $form->id]),
            route('public-forms.show', $form->slug),
        ];

        foreach ($pages as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('<main id="main"', $html, $url);
            $this->assertStringContainsString('name="viewport"', $html, $url);
            $this->assertStringContainsString('break-words', $html, $url);

            // Every visible input, select and textarea has a label or an accessible name.
            preg_match_all('/<(input|select|textarea)\b[^>]*>/i', $html, $controls);
            foreach ($controls[0] as $control) {
                if (preg_match('/type="(hidden|submit)"/', $control)) {
                    continue;
                }
                $named = preg_match('/aria-label=|wire:model="fields\.\d+\.(required|multiline)"|name="(confirm|answers\[f_budget\])"/', $control)
                    || (preg_match('/id="([^"]+)"/', $control, $id) && str_contains($html, 'for="'.$id[1].'"'));
                $this->assertTrue((bool) $named, "Unlabelled control on $url: $control");
            }
        }
    }
}
