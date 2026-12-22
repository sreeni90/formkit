<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\SaveDraft;
use App\Enums\Role;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    public function test_a_manager_publishes_versions_and_a_member_cannot(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace, Role::Member);
        $manager = $this->memberOf($workspace, Role::Manager);
        $form = $this->draftForm($workspace, actor: $member);

        $this->actingAs($member)->post(route('forms.publish', [$workspace->slug, $form->id]))->assertForbidden();
        $this->actingAs($member)->get(route('forms.show', [$workspace->slug, $form->id]))->assertOk()->assertSee('A manager publishes the draft');
        $this->assertNull($form->fresh()->active_version_id);

        $this->actingAs($manager)->post(route('forms.publish', [$workspace->slug, $form->id]))->assertStatus(303);
        $form->refresh();
        $this->assertSame(Form::LIVE, $form->state);
        $this->assertSame(1, $form->activeVersion->version_no);

        // Publishing an unchanged draft keeps the version.
        $this->post(route('forms.publish', [$workspace->slug, $form->id]))->assertStatus(303);
        $this->assertSame(1, FormVersion::query()->count());

        $schema = $this->quoteSchema();
        $schema['fields'][1]['label'] = 'Budget range';
        app(SaveDraft::class)->handle($member, $form, $schema);
        $this->post(route('forms.publish', [$workspace->slug, $form->id]))->assertStatus(303);
        $this->assertSame(2, $form->fresh()->activeVersion->version_no);
        $this->assertSame('Budget', FormVersion::query()->where('version_no', 1)->first()->fields()[1]['label'], 'v1 stays frozen.');

        $this->get(route('forms.show', [$workspace->slug, $form->id]))->assertOk()
            ->assertSee(route('public-forms.show', $form->slug).'?embed=1')->assertSee('Version 2');
    }

    public function test_an_empty_draft_cannot_be_published(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->draftForm($workspace, ['fields' => []]);

        $this->actingAs($workspace->owner)->post(route('forms.publish', [$workspace->slug, $form->id]))->assertSessionHasErrors('publish');
        $this->assertSame(Form::DRAFT, $form->fresh()->state);
    }

    public function test_closing_and_reopening_serves_the_latest_published_snapshot(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $this->actingAs($workspace->owner);

        // An unpublished draft edit must not leak into the reopened form.
        $schema = $this->quoteSchema();
        $schema['fields'][0]['label'] = 'Work email (draft only)';
        app(SaveDraft::class)->handle($workspace->owner, $form, $schema);

        $this->post(route('forms.close', [$workspace->slug, $form->id]))->assertStatus(303);
        $this->get(route('public-forms.show', $form->slug))->assertStatus(410)->assertSee('This form is closed');

        $this->post(route('forms.reopen', [$workspace->slug, $form->id]))->assertStatus(303);
        $this->get(route('public-forms.show', $form->slug))->assertOk()->assertSee('Email')->assertDontSee('draft only');
        $this->assertSame(1, $form->fresh()->activeVersion->version_no);

        $this->post(route('forms.reopen', [$workspace->slug, $form->id]))->assertSessionHasErrors('state');
    }

    public function test_settings_accept_only_verified_managers_and_real_origins(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace, Role::Member);
        $unverified = $this->memberOf($workspace, Role::Manager, ['email_verified_at' => null]);
        $manager = $this->memberOf($workspace, Role::Manager);
        $form = $this->liveForm($workspace);
        $url = route('forms.settings.update', [$workspace->slug, $form->id]);
        $valid = ['title' => 'Quote', 'notify_user_id' => $manager->id, 'embed_origins' => "https://studio.example\nhttp://localhost:8080/", 'retention_days' => 90, 'thank_you' => 'Thanks! We reply within two days.'];

        $this->actingAs($member)->put($url, $valid)->assertForbidden();
        $this->actingAs($workspace->owner);
        $this->put($url, ['notify_user_id' => $member->id] + $valid)->assertSessionHasErrors('notify_user_id');
        $this->put($url, ['notify_user_id' => $unverified->id] + $valid)->assertSessionHasErrors('notify_user_id');
        $this->put($url, ['embed_origins' => "https://ok.example\nhttps://evil.example/path\njavascript:alert(1)"] + $valid)->assertSessionHasErrors('embed_origins');
        $this->put($url, ['retention_days' => 7] + $valid)->assertSessionHasErrors('retention_days');

        $this->put($url, $valid)->assertStatus(303)->assertSessionHasNoErrors();
        $form->refresh();
        $this->assertSame(['https://studio.example', 'http://localhost:8080'], $form->embed_origins);
        $this->assertSame([$manager->id, 90], [$form->notify_user_id, $form->retention_days]);
    }
}
