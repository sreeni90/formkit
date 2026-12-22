<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\PublishForm;
use App\Actions\Forms\SaveDraft;
use App\Actions\Forms\UpdateFormSettings;
use App\Models\Delivery;
use App\Models\Submission;
use App\Models\SubmissionValue;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicFormTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_the_public_form_sets_no_cookies_and_has_accessible_labels(): void
    {
        $form = $this->liveForm(Workspace::factory()->create());

        $response = $this->get(route('public-forms.show', $form->slug))->assertOk()
            ->assertSee('<label for="f-f_email"', false)
            ->assertSee('<legend class="text-sm font-medium">Budget', false)
            ->assertSee('name="website"', false)
            ->assertSee('We use your answers only to reply to this request.');

        $this->assertSame([], $response->headers->getCookies(), 'No session or CSRF cookie on the public form.');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $nonce = $this->nonceFrom($response);
        $post = $this->sendAnswers($form, $nonce, $this->validAnswers())->assertCreated();
        $this->assertSame([], $post->headers->getCookies());
    }

    public function test_draft_and_unknown_forms_are_not_found(): void
    {
        $form = $this->draftForm(Workspace::factory()->create());

        $this->get(route('public-forms.show', $form->slug))->assertNotFound();
        $this->get('/f/no-such-form')->assertNotFound();
        $this->post(route('public-forms.submit', $form->slug), [])->assertNotFound();
    }

    /** A03-T01 */
    public function test_missing_required_email_and_unknown_key_store_nothing(): void
    {
        $form = $this->liveForm(Workspace::factory()->create());
        $nonce = $this->openForm($form);

        $this->sendAnswers($form, $nonce, ['f_budget' => 'o_large', 'f_brief' => 'Keep this text', 'f_admin' => 'yes'])
            ->assertStatus(422)
            ->assertSee('Please fix these problems')
            ->assertSee('Please answer: Email')
            ->assertSee('does not ask for')
            ->assertSee('>Keep this text</textarea>', false)
            ->assertSee('value="o_large" checked', false);

        $this->assertDatabaseCount('submissions', 0);
        $this->assertDatabaseCount('submission_values', 0);
        $this->assertDatabaseCount('deliveries', 0);

        // The same page can be corrected and sent.
        $this->sendAnswers($form, $nonce, $this->validAnswers())->assertCreated();
        $this->assertDatabaseCount('submissions', 1);
    }

    /** A03-T02 */
    public function test_a_submission_against_a_superseded_version_gets_409_and_old_answers_keep_their_labels(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);

        $first = $this->openForm($form);
        $this->sendAnswers($form, $first, $this->validAnswers())->assertCreated();
        $stillOpenOnV1 = $this->openForm($form);

        $schema = $this->quoteSchema();
        $schema['fields'][1]['label'] = 'Budget range';
        $schema['fields'][1]['options'][0]['label'] = 'Up to $5,000';
        app(SaveDraft::class)->handle($workspace->owner, $form, $schema);
        app(PublishForm::class)->handle($workspace->owner, $form);

        $this->sendAnswers($form, $stillOpenOnV1, $this->validAnswers())
            ->assertStatus(409)->assertSee('This form has changed')->assertSee('Reload the form');
        $this->assertDatabaseCount('submissions', 1);

        $submission = Submission::query()->firstOrFail();
        $this->actingAs($workspace->owner)->get(route('responses.show', [$workspace->slug, $submission->id]))
            ->assertOk()->assertSee('Budget')->assertSee('Under $5k')->assertDontSee('Budget range')->assertDontSee('Up to $5,000');

        // A fresh page on v2 works and shows the new wording.
        $this->get(route('public-forms.show', $form->slug))->assertSee('Budget range');
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();
        $this->assertSame([1, 2], Submission::query()->orderBy('id')->with('version')->get()->pluck('version.version_no')->all());
    }

    /** A03-T03 */
    public function test_a_double_click_with_one_request_key_saves_once_and_alerts_once(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $nonce = $this->openForm($form);

        $first = $this->sendAnswers($form, $nonce, $this->validAnswers())->assertCreated();
        $second = $this->sendAnswers($form, $nonce, $this->validAnswers())->assertOk();

        $receipt = Submission::query()->value('receipt');
        $first->assertSee($receipt);
        $second->assertSee($receipt);
        $this->assertDatabaseCount('submissions', 1);
        $this->assertSame(3, SubmissionValue::query()->count());
        $this->assertSame(1, Delivery::query()->where('kind', 'form_response')->count());
    }

    public function test_altered_or_foreign_nonces_are_refused(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $other = $this->liveForm($workspace);
        $nonce = $this->openForm($form);

        $this->sendAnswers($form, ['signature' => str_repeat('a', 64)] + $nonce, $this->validAnswers())->assertStatus(400);
        $this->sendAnswers($form, ['request_key' => str_repeat('b', 32)] + $nonce, $this->validAnswers())->assertStatus(400);
        $this->sendAnswers($form, ['expires' => (string) ($nonce['expires'] + 3600)] + $nonce, $this->validAnswers())->assertStatus(400);
        $this->sendAnswers($other, $nonce, $this->validAnswers())->assertStatus(400);
        $this->sendAnswers($form, [], $this->validAnswers())->assertStatus(400);

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_an_expired_page_keeps_the_answers_and_issues_a_new_nonce(): void
    {
        $form = $this->liveForm(Workspace::factory()->create());
        $nonce = $this->openForm($form);

        $this->travel(config('formkit.nonce_ttl_minutes') + 1)->minutes();
        $response = $this->sendAnswers($form, $nonce, $this->validAnswers())
            ->assertStatus(422)->assertSee('open for a long time')->assertSee('value="lead@example.com"', false);
        $this->assertDatabaseCount('submissions', 0);

        $fresh = $this->nonceFrom($response);
        $this->assertNotSame($nonce['request_key'], $fresh['request_key']);
        $this->sendAnswers($form, $fresh, $this->validAnswers())->assertCreated();
    }

    public function test_the_spam_trap_stores_nothing(): void
    {
        $form = $this->liveForm(Workspace::factory()->create());

        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers(), ['website' => 'https://spam.example'])
            ->assertOk()->assertSee('Thank you')->assertDontSee('Receipt');

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_submissions_are_throttled_and_oversized_payloads_refused(): void
    {
        $form = $this->liveForm(Workspace::factory()->create());
        config(['formkit.submissions_per_minute' => 2]);

        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertStatus(429);

        $this->travel(2)->minutes();
        $this->call('POST', route('public-forms.submit', $form->slug), [], [], [], ['CONTENT_LENGTH' => 1024 * 1024])
            ->assertStatus(413);
    }

    public function test_the_thank_you_page_shows_plain_text_copy_and_a_receipt(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        app(UpdateFormSettings::class)->handle($workspace->owner, $form, ['title' => $form->title, 'thank_you' => "<b>Thanks</b>\nWe reply soon."]);

        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())
            ->assertCreated()->assertSee('&lt;b&gt;Thanks&lt;/b&gt;', false)->assertSee('Receipt');
    }

    /** A03-T06 */
    public function test_framing_is_limited_to_approved_origins_and_the_hosted_page_still_works(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);

        $none = $this->get(route('public-forms.show', $form->slug).'?embed=1')->assertOk();
        $this->assertStringContainsString("frame-ancestors 'self';", $none->headers->get('Content-Security-Policy'));
        $this->assertSame('SAMEORIGIN', $none->headers->get('X-Frame-Options'));

        app(UpdateFormSettings::class)->handle($workspace->owner, $form, ['title' => $form->title, 'embed_origins' => 'https://studio.example']);

        $embedded = $this->get(route('public-forms.show', $form->slug).'?embed=1')->assertOk();
        $csp = $embedded->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self' https://studio.example;", $csp);
        $this->assertStringNotContainsString('https://evil.example', $csp);
        $this->assertNull($embedded->headers->get('X-Frame-Options'), 'X-Frame-Options would block the approved origin.');

        // The hosted page is a top-level page: framing rules never stop it.
        $this->get(route('public-forms.show', $form->slug))->assertOk()->assertSee('Request a quote');
        $this->sendAnswers($form, $this->nonceFrom($embedded), $this->validAnswers(), ['embed' => 1])->assertCreated();
    }
}
