<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\UpdateFormSettings;
use App\Enums\Role;
use App\Mail\FormResponseMail;
use App\Models\Delivery;
use App\Models\Workspace;
use App\Support\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ResponseAlertTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    private function breakSmtp(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.timeout' => 1,
        ]);
        Mail::purge('smtp');
    }

    public function test_the_alert_names_the_form_but_never_the_answers(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $this->assertSame($workspace->owner_user_id, $form->notify_user_id);

        Mail::fake();
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();

        Mail::assertSent(FormResponseMail::class, function (FormResponseMail $mail) use ($workspace) {
            $text = $mail->render();
            $this->assertStringContainsString('Request a quote', $text);
            $this->assertStringNotContainsString('lead@example.com', $text);
            $this->assertStringNotContainsString('A new website', $text);

            return $mail->hasTo($workspace->owner->email);
        });
        $this->assertSame(Delivery::SENT, Delivery::query()->value('state'));
    }

    /** A03-T05 */
    public function test_with_smtp_down_the_lead_is_saved_and_a_retryable_alert_is_visible(): void
    {
        $this->breakSmtp();
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);
        $form = $this->liveForm($workspace);

        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated()->assertSee('Thank you');

        $this->assertDatabaseCount('submissions', 1);
        $delivery = Delivery::query()->where('kind', 'form_response')->firstOrFail();
        $this->assertSame(Delivery::PENDING, $delivery->state);
        $this->assertNotNull($delivery->last_error_code);

        $this->actingAs($manager)->get(route('forms.responses', [$workspace->slug, $form->id]))
            ->assertOk()->assertSee('not sent yet')->assertSee('The workspace owner can retry it');
        $this->actingAs($workspace->owner)->get(route('forms.responses', [$workspace->slug, $form->id]))
            ->assertOk()->assertSee('Retry now');

        // Mail comes back: a manual retry sends it once.
        config(['mail.default' => 'array']);
        Mail::fake();
        $this->post(route('deliveries.retry', [$workspace->slug, $delivery->id]))->assertStatus(303);
        Mail::assertSent(FormResponseMail::class, 1);
        $this->assertSame(Delivery::SENT, $delivery->fresh()->state);
        $this->get(route('forms.responses', [$workspace->slug, $form->id]))->assertDontSee('not sent yet');
    }

    public function test_a_pending_alert_is_cancelled_when_the_recipient_loses_access(): void
    {
        $this->breakSmtp();
        $workspace = Workspace::factory()->create();
        $manager = $this->memberOf($workspace, Role::Manager);
        $form = $this->liveForm($workspace);
        app(UpdateFormSettings::class)->handle($workspace->owner, $form, ['title' => $form->title, 'notify_user_id' => $manager->id]);

        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();
        $delivery = Delivery::query()->where('kind', 'form_response')->firstOrFail();

        $manager->memberships()->update(['revoked_at' => now()]);
        Mail::fake();
        $this->assertSame(Delivery::CANCELLED, Outbox::attempt($delivery->fresh()));
        Mail::assertNothingSent();
    }

    public function test_no_recipient_means_no_alert(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        app(UpdateFormSettings::class)->handle($workspace->owner, $form, ['title' => $form->title, 'notify_user_id' => null]);
        Mail::fake();

        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();
        $this->assertDatabaseCount('deliveries', 0);
    }
}
