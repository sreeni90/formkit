<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\PublishForm;
use App\Actions\Forms\SaveDraft;
use App\Actions\Forms\UpdateFormSettings;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Submission;
use App\Models\SubmissionValue;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A03-05: a manager reads, filters, exports and deletes a response. */
class ResponsesTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function submit($form, array $answers = []): Submission
    {
        $this->sendAnswers($form, $this->openForm($form), $answers + $this->validAnswers())->assertCreated();

        return Submission::query()->latest('id')->firstOrFail();
    }

    public function test_a_manager_reads_and_filters_responses_by_date_and_version(): void
    {
        $workspace = Workspace::factory()->create(['timezone' => 'Asia/Kolkata']);
        $form = $this->liveForm($workspace);

        $this->travelTo('2026-12-01 10:00:00');
        $old = $this->submit($form, ['f_email' => 'old@example.com']);

        $schema = $this->quoteSchema();
        $schema['fields'][0]['label'] = 'Work email';
        app(SaveDraft::class)->handle($workspace->owner, $form, $schema);
        $v2 = app(PublishForm::class)->handle($workspace->owner, $form);

        $this->travelTo('2026-12-20 10:00:00');
        $new = $this->submit($form, ['f_email' => 'new@example.com']);

        $this->actingAs($workspace->owner);
        $url = route('forms.responses', [$workspace->slug, $form->id]);
        $this->get($url)->assertOk()->assertSeeInOrder([$new->receipt, $old->receipt]);
        $this->get($url.'?from=2026-12-10')->assertSee($new->receipt)->assertDontSee($old->receipt);
        $this->get($url.'?to=2026-12-10')->assertSee($old->receipt)->assertDontSee($new->receipt);
        $this->get($url.'?version='.$v2->id)->assertSee($new->receipt)->assertDontSee($old->receipt);
        $this->get($url.'?from=2026-12-20&to=2026-12-01')->assertSessionHasErrors('to');

        $this->get(route('responses.show', [$workspace->slug, $new->id]))->assertOk()
            ->assertSee('Work email')->assertSee('new@example.com')->assertSee('Under $5k');
        $this->get(route('responses.show', [$workspace->slug, $old->id]))->assertOk()
            ->assertSee('Email')->assertDontSee('Work email');
    }

    public function test_members_cannot_read_export_or_delete_responses(): void
    {
        $workspace = Workspace::factory()->create();
        $member = $this->memberOf($workspace, Role::Member);
        $form = $this->liveForm($workspace);
        $submission = $this->submit($form);

        $this->actingAs($member);
        $this->get(route('forms.responses', [$workspace->slug, $form->id]))->assertForbidden();
        $this->get(route('responses.show', [$workspace->slug, $submission->id]))->assertForbidden();
        $this->get(route('forms.export', [$workspace->slug, $form->id]))->assertForbidden();
        $this->delete(route('responses.destroy', [$workspace->slug, $submission->id]), ['confirm' => '1'])->assertForbidden();
        $this->get(route('forms.index', $workspace->slug))->assertOk()->assertDontSee('Responses</a>', false);

        $this->assertDatabaseCount('submissions', 1);
    }

    public function test_responses_from_another_workspace_are_not_found(): void
    {
        $mine = Workspace::factory()->create();
        $theirs = Workspace::factory()->create();
        $theirForm = $this->liveForm($theirs);
        $submission = $this->submit($theirForm);

        $this->actingAs($mine->owner);
        $this->get(route('responses.show', [$mine->slug, $submission->id]))->assertNotFound();
        $this->delete(route('responses.destroy', [$mine->slug, $submission->id]), ['confirm' => '1'])->assertNotFound();
        $this->get(route('forms.export', [$mine->slug, $theirForm->id]))->assertNotFound();
        $this->assertDatabaseCount('submissions', 1);
        $this->assertSame(0, ActivityLog::query()->where('workspace_id', $theirs->id)->where('event', 'like', 'response%')->count());
    }

    public function test_deleting_needs_confirmation_and_removes_the_values(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $submission = $this->submit($form);
        $this->actingAs($workspace->owner);

        $this->get(route('responses.show', [$workspace->slug, $submission->id]))->assertSee('Delete this response');
        $this->delete(route('responses.destroy', [$workspace->slug, $submission->id]))->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('submissions', 1);

        $this->delete(route('responses.destroy', [$workspace->slug, $submission->id]), ['confirm' => '1'])->assertStatus(303);
        $this->assertDatabaseCount('submissions', 0);
        $this->assertSame(0, SubmissionValue::query()->count());
        $this->assertTrue(ActivityLog::query()->where('event', 'response.deleted')->exists());
    }

    /** A03-T04 */
    public function test_export_neutralizes_formulas_without_changing_stored_input(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $this->submit($form, ['f_brief' => '=HYPERLINK("https://evil.example","x")']);

        $response = $this->actingAs($workspace->owner)->get(route('forms.export', [$workspace->slug, $form->id]))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('received_at_utc,receipt,version,Email,Budget,"Project brief"', $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(""https://evil.example"",""x"")"', $csv);
        $this->assertStringContainsString('Under $5k', $csv);
        $this->assertSame('=HYPERLINK("https://evil.example","x")', SubmissionValue::query()->where('field_key', 'f_brief')->first()->value_json);
        $this->assertTrue(ActivityLog::query()->where('event', 'responses.exported')->exists());
    }

    public function test_export_streams_one_version_with_its_own_labels(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $v1 = $form->activeVersion;
        $this->submit($form, ['f_email' => 'first@example.com']);

        $schema = $this->quoteSchema();
        $schema['fields'][1]['label'] = 'Budget range';
        app(SaveDraft::class)->handle($workspace->owner, $form, $schema);
        app(PublishForm::class)->handle($workspace->owner, $form);
        $this->submit($form, ['f_email' => 'second@example.com']);

        $this->actingAs($workspace->owner);
        $old = $this->get(route('forms.export', [$workspace->slug, $form->id, 'version' => $v1->id]))->streamedContent();
        $this->assertStringContainsString(',Budget,', $old);
        $this->assertStringContainsString('first@example.com', $old);
        $this->assertStringNotContainsString('second@example.com', $old);

        $current = $this->get(route('forms.export', [$workspace->slug, $form->id]))->streamedContent();
        $this->assertStringContainsString('"Budget range"', $current);
        $this->assertStringContainsString('second@example.com', $current);
    }

    public function test_responses_past_retention_are_hidden_then_purged(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $old = $this->submit($form);
        app(UpdateFormSettings::class)->handle($workspace->owner, $form, ['title' => $form->title, 'retention_days' => 30]);

        $this->travel(31)->days();
        $recent = $this->submit($form);

        $this->actingAs($workspace->owner);
        $this->get(route('forms.responses', [$workspace->slug, $form->id]))->assertSee($recent->receipt)->assertDontSee($old->receipt);
        $this->get(route('responses.show', [$workspace->slug, $old->id]))->assertNotFound();
        $this->assertStringNotContainsString($old->receipt, $this->get(route('forms.export', [$workspace->slug, $form->id]))->streamedContent());

        Artisan::call('formkit:purge-responses');
        $this->assertSame([$recent->id], Submission::query()->pluck('id')->all());
        $this->assertSame(3, SubmissionValue::query()->count());
    }
}
