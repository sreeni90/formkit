<?php

namespace Tests\Feature\Forms;

use App\Enums\Role;
use App\Models\Form;
use App\Models\FormWebhook;
use App\Models\Submission;
use App\Models\WebhookDelivery;
use App\Models\Workspace;
use App\Webhooks\HostResolver;
use App\Webhooks\WebhookSender;
use App\Webhooks\WebhookTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** 0.2.0: a signed POST for each new response, retried, with a delivery log. */
class WebhookTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    /** @var array<string, list<string>> */
    private array $dns = [
        'hooks.example.com' => ['93.184.216.34'],
        'rebind.example.com' => ['93.184.216.35'],
        'intranet.example.com' => ['10.0.0.5'],
        'mapped.example.com' => ['::ffff:192.168.1.10'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();

        $test = $this;
        $this->app->instance(HostResolver::class, new class($test) extends HostResolver
        {
            public function __construct(private $test) {}

            public function lookup(string $host): array
            {
                return filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->test->dnsFor($host));
            }
        });
    }

    public function dnsFor(string $host): array
    {
        return $this->dns[$host] ?? [];
    }

    private function hooked(?Workspace $workspace = null, string $url = 'https://hooks.example.com/formkit'): array
    {
        $workspace ??= Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $webhook = $form->webhooks()->create(['url' => $url, 'secret' => 'whsec_test_secret_value', 'active' => true]);

        return [$workspace, $form, $webhook];
    }

    private function submit(Form $form): Submission
    {
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();

        return Submission::query()->latest('id')->firstOrFail();
    }

    public function test_a_new_response_is_posted_signed_after_it_is_saved(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        [, $form, $webhook] = $this->hooked();

        $submission = $this->submit($form);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($submission, $form) {
            $body = $request->body();
            [$t, $v1] = array_map(fn ($part) => explode('=', $part, 2)[1], explode(',', $request->header('FormKit-Signature')[0]));
            $payload = json_decode($body, true);

            return $request->url() === 'https://hooks.example.com/formkit'
                && $request->method() === 'POST'
                && $request->header('Content-Type')[0] === 'application/json'
                && $request->header('FormKit-Event')[0] === 'response.created'
                && hash_equals(hash_hmac('sha256', $t.'.'.$body, 'whsec_test_secret_value'), $v1)
                && abs(time() - (int) $t) < 60
                && $payload['type'] === 'response.created'
                && $payload['form']['slug'] === $form->slug
                && $payload['response']['receipt'] === $submission->receipt
                && $payload['response']['answers'][1]['value'] === 'o_small'
                && $payload['response']['answers'][1]['text'] === 'Under $5k'
                && $request->header('FormKit-Delivery')[0] === $payload['id'];
        });

        $delivery = WebhookDelivery::query()->firstOrFail();
        $this->assertSame(WebhookDelivery::SENT, $delivery->state);
        $this->assertSame(200, $delivery->response_status);
        $this->assertSame(1, $delivery->tries);
        $this->assertNotNull($webhook->fresh()->last_success_at);
    }

    public function test_the_secret_is_encrypted_at_rest(): void
    {
        [, , $webhook] = $this->hooked();

        $raw = DB::table('form_webhooks')->where('id', $webhook->id)->value('secret');
        $this->assertStringNotContainsString('whsec_test_secret_value', $raw);
        $this->assertSame('whsec_test_secret_value', $webhook->fresh()->secret);
        $this->assertArrayNotHasKey('secret', $webhook->fresh()->toArray());
    }

    public function test_failures_are_retried_on_schedule_then_left_failed_and_retryable(): void
    {
        $status = 503;
        Http::fake(['hooks.example.com/*' => function () use (&$status) {
            return Http::response('', $status);
        }]);
        [$workspace, $form] = $this->hooked();
        $this->submit($form);

        $delivery = WebhookDelivery::query()->firstOrFail();
        $this->assertSame(WebhookDelivery::PENDING, $delivery->state);
        $this->assertSame('http_503', $delivery->last_error);
        $this->assertEqualsWithDelta(now()->addMinute()->timestamp, $delivery->next_try_at->timestamp, 5);

        // Not due yet: nothing is sent.
        Artisan::call('formkit:webhooks-retry');
        $this->assertSame(1, $delivery->fresh()->tries);

        foreach ([1, 5, 15, 60, 180] as $minutes) {
            $this->travel($minutes)->minutes();
            Artisan::call('formkit:webhooks-retry');
        }

        $delivery->refresh();
        $this->assertSame(WebhookDelivery::FAILED, $delivery->state);
        $this->assertSame(WebhookSender::maxTries(), $delivery->tries);
        $this->assertNull($delivery->next_try_at);
        Http::assertSentCount(WebhookSender::maxTries());

        // A manager retries it by hand once the receiver is back.
        $status = 204;
        $this->actingAs($workspace->owner)
            ->post(route('forms.webhooks.retry', [$workspace->slug, $form->id, $delivery->id]))
            ->assertStatus(303)->assertSessionHas('status', 'Delivered.');
        $this->assertSame(WebhookDelivery::SENT, $delivery->fresh()->state);
    }

    public function test_redirects_are_not_followed(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest'])]);
        [, $form] = $this->hooked();
        $this->submit($form);

        Http::assertSentCount(1);
        $this->assertSame('redirect_not_followed', WebhookDelivery::query()->firstOrFail()->last_error);
    }

    public function test_private_and_unsafe_addresses_are_refused_when_added_and_when_sent(): void
    {
        $this->assertNull(WebhookTarget::problemWith('https://hooks.example.com/formkit'));
        $this->assertStringContainsString('https://', WebhookTarget::problemWith('http://hooks.example.com/formkit'));
        $this->assertStringContainsString('user name', WebhookTarget::problemWith('https://me:pw@hooks.example.com/formkit'));
        $this->assertStringContainsString('port', WebhookTarget::problemWith('https://hooks.example.com:22/formkit'));
        $this->assertStringContainsString('could not be found', WebhookTarget::problemWith('https://nowhere.example.com/'));
        foreach (['https://intranet.example.com/', 'https://127.0.0.1/', 'https://[::1]/', 'https://169.254.169.254/', 'https://100.64.0.1/', 'https://mapped.example.com/'] as $url) {
            $this->assertStringContainsString('private or local network', (string) WebhookTarget::problemWith($url), $url);
        }

        // A name that points somewhere private by the time of sending is not called.
        Http::fake();
        [, $form] = $this->hooked(url: 'https://rebind.example.com/hook');
        $this->dns['rebind.example.com'] = ['192.168.0.10'];
        $this->submit($form);

        Http::assertNothingSent();
        $this->assertSame('blocked_address', WebhookDelivery::query()->firstOrFail()->last_error);
    }

    public function test_the_request_is_pinned_to_the_checked_address(): void
    {
        $target = WebhookTarget::resolve('https://hooks.example.com/formkit');
        $this->assertSame('hooks.example.com:443:93.184.216.34', $target->curlResolve());
    }

    public function test_managers_add_pause_test_and_remove_webhooks(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $manager = $this->memberOf($workspace, Role::Manager);
        $this->actingAs($manager);
        $base = [$workspace->slug, $form->id];

        $this->get(route('forms.webhooks', $base))->assertOk()->assertSee('No webhooks yet.');

        $this->post(route('forms.webhooks.store', $base), ['url' => 'https://intranet.example.com/hook'])
            ->assertSessionHasErrors('url');
        $this->post(route('forms.webhooks.store', $base), ['url' => 'https://hooks.example.com/formkit'])
            ->assertStatus(303)->assertSessionHas('webhook_secret');
        $this->post(route('forms.webhooks.store', $base), ['url' => 'https://hooks.example.com/formkit'])
            ->assertSessionHasErrors(['url' => 'This form already sends to this address.']);

        $webhook = FormWebhook::query()->firstOrFail();
        $secret = session('webhook_secret')['secret'] ?? null;
        $this->assertStringStartsWith('whsec_', $webhook->secret);

        $page = $this->get(route('forms.webhooks', $base))->assertOk()->assertSee('Secret ending '.$webhook->secretHint());
        $this->assertStringNotContainsString($webhook->secret, $page->getContent());

        $this->post(route('forms.webhooks.ping', [...$base, $webhook->id]))
            ->assertSessionHas('status', 'Test event delivered (HTTP 200).');
        Http::assertSent(fn (Request $r) => json_decode($r->body(), true)['type'] === 'ping');

        $old = $webhook->secret;
        $this->post(route('forms.webhooks.rotate', [...$base, $webhook->id]))->assertSessionHas('webhook_secret');
        $this->assertNotSame($old, $webhook->fresh()->secret);

        $this->put(route('forms.webhooks.update', [...$base, $webhook->id]), ['active' => 0])->assertStatus(303);
        $this->assertFalse($webhook->fresh()->active);
        $this->submit($form);
        $this->assertSame(0, WebhookDelivery::query()->where('event', 'response.created')->count(), 'A paused webhook gets nothing.');

        $this->delete(route('forms.webhooks.destroy', [...$base, $webhook->id]), ['confirm' => '1'])->assertStatus(303);
        $this->assertSame(0, FormWebhook::query()->count());
        $this->assertSame(0, WebhookDelivery::query()->count());
    }

    public function test_only_managers_of_the_form_workspace_reach_webhooks(): void
    {
        [$workspace, $form, $webhook] = $this->hooked();
        $base = [$workspace->slug, $form->id];

        $this->get(route('forms.webhooks', $base))->assertRedirect(route('login'));

        $this->actingAs($this->memberOf($workspace, Role::Member));
        $this->get(route('forms.webhooks', $base))->assertForbidden();
        $this->post(route('forms.webhooks.store', $base), ['url' => 'https://hooks.example.com/other'])->assertForbidden();
        $this->post(route('forms.webhooks.rotate', [...$base, $webhook->id]))->assertForbidden();
        $this->get(route('forms.show', $base))->assertOk()->assertDontSee('Webhooks');

        $other = Workspace::factory()->create();
        $this->actingAs($other->owner);
        $this->get(route('forms.webhooks', [$other->slug, $form->id]))->assertNotFound();
        $this->delete(route('forms.webhooks.destroy', [$other->slug, $form->id, $webhook->id]), ['confirm' => '1'])->assertNotFound();
        $this->assertSame(1, FormWebhook::query()->count());
    }

    public function test_a_limit_of_addresses_per_form(): void
    {
        config(['formkit.webhooks.max_per_form' => 1]);
        [$workspace, $form] = $this->hooked();

        $this->actingAs($workspace->owner)
            ->post(route('forms.webhooks.store', [$workspace->slug, $form->id]), ['url' => 'https://hooks.example.com/second'])
            ->assertSessionHasErrors('url');
    }

    public function test_deleting_a_response_cancels_its_waiting_deliveries(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 500)]);
        [$workspace, $form] = $this->hooked();
        $submission = $this->submit($form);

        $this->actingAs($workspace->owner)
            ->delete(route('responses.destroy', [$workspace->slug, $submission->id]), ['confirm' => '1'])
            ->assertStatus(303);

        $delivery = WebhookDelivery::query()->firstOrFail();
        $this->assertSame(WebhookDelivery::CANCELLED, $delivery->state);
        $this->assertNull($delivery->submission_id);

        $this->travel(2)->minutes();
        Artisan::call('formkit:webhooks-retry');
        Http::assertSentCount(1);
    }

    public function test_a_retry_of_the_same_submission_does_not_send_twice(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        [, $form] = $this->hooked();
        $nonce = $this->openForm($form);

        $this->sendAnswers($form, $nonce, $this->validAnswers())->assertCreated();
        $this->sendAnswers($form, $nonce, $this->validAnswers())->assertOk();

        Http::assertSentCount(1);
        $this->assertSame(1, WebhookDelivery::query()->count());
    }

    public function test_file_answers_are_described_not_sent(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        $workspace = Workspace::factory()->create();
        $schema = $this->quoteSchema();
        $schema['fields'][] = ['key' => 'f_plan', 'type' => 'file', 'label' => 'Plan', 'accept' => ['pdf'], 'max_mb' => 1];
        $form = $this->liveForm($workspace, $schema);
        $form->webhooks()->create(['url' => 'https://hooks.example.com/formkit', 'secret' => 'whsec_x', 'active' => true]);

        $pdf = UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\n%%EOF\n");
        $this->post(route('public-forms.submit', $form->slug), array_merge($this->openForm($form), [
            'answers' => array_merge($this->validAnswers(), ['f_plan' => $pdf]),
        ]))->assertCreated();

        Http::assertSent(function (Request $request) {
            $file = collect(json_decode($request->body(), true)['response']['answers'])->firstWhere('key', 'f_plan');

            return $file['value']['name'] === 'plan.pdf' && $file['value']['type'] === 'application/pdf'
                && strlen($file['value']['sha256']) === 64 && ! str_contains($request->body(), '%PDF');
        });
    }

    public function test_old_log_entries_are_pruned(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        [, $form] = $this->hooked();
        $this->travelTo(now()->subDays(40));
        $this->submit($form);
        $this->travelBack();
        $this->submit($form);

        Artisan::call('formkit:webhooks-prune');
        $this->assertSame(1, WebhookDelivery::query()->count());
    }
}
