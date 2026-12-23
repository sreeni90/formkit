<?php

namespace App\Http\Controllers\Forms;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\FormWebhook;
use App\Models\WebhookDelivery;
use App\Support\ActivityLogger;
use App\Support\CurrentWorkspace;
use App\Webhooks\WebhookSender;
use App\Webhooks\WebhookTarget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Webhook endpoints for one form, managed by managers. A secret is shown in
 * full once, when it is created or replaced; after that only its last
 * characters are shown.
 */
class WebhookController extends Controller
{
    use Concerns;

    public function index(CurrentWorkspace $current, string $form): View
    {
        $record = $this->formIn($current, $form);
        $this->authorize('manage', $record);

        $webhooks = $record->webhooks()->orderBy('id')->get();
        $deliveries = WebhookDelivery::query()
            ->whereIn('form_webhook_id', $webhooks->pluck('id'))
            ->with(['webhook', 'submission'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('forms.webhooks', [
            'workspace' => $current->workspace,
            'form' => $record,
            'webhooks' => $webhooks,
            'deliveries' => $deliveries,
            'maxWebhooks' => (int) config('formkit.webhooks.max_per_form'),
            'retryMinutes' => (array) config('formkit.webhooks.retry_minutes'),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, string $form): RedirectResponse
    {
        $record = $this->formIn($current, $form);
        $this->authorize('manage', $record);
        $data = $request->validate(['url' => ['required', 'string', 'max:500']], ['url.required' => 'Enter the address that should receive new responses.']);
        $url = trim($data['url']);

        if ($record->webhooks()->count() >= (int) config('formkit.webhooks.max_per_form')) {
            throw ValidationException::withMessages(['url' => 'A form can send to at most '.config('formkit.webhooks.max_per_form').' addresses. Remove one first.']);
        }
        if ($record->webhooks()->where('url', $url)->exists()) {
            throw ValidationException::withMessages(['url' => 'This form already sends to this address.']);
        }
        if ($problem = WebhookTarget::problemWith($url)) {
            throw ValidationException::withMessages(['url' => $problem]);
        }

        $webhook = $record->webhooks()->create([
            'url' => $url,
            'secret' => $secret = FormWebhook::newSecret(),
            'active' => true,
            'created_by' => $request->user()->id,
        ]);
        ActivityLogger::record($current->workspace, $request->user(), 'webhook.created', $record, ['url' => $url]);

        return $this->back($current, $record, 'Webhook added. New responses are sent to it from now on.')
            ->with('webhook_secret', ['id' => $webhook->id, 'secret' => $secret]);
    }

    public function update(Request $request, CurrentWorkspace $current, string $form, string $webhook): RedirectResponse
    {
        [$record, $hook] = $this->webhookIn($current, $form, $webhook);
        $data = $request->validate(['active' => ['required', 'boolean']]);

        $hook->forceFill(['active' => (bool) $data['active']])->save();
        ActivityLogger::record($current->workspace, $request->user(), $hook->active ? 'webhook.resumed' : 'webhook.paused', $record, ['url' => $hook->url]);

        return $this->back($current, $record, $hook->active ? 'Webhook resumed.' : 'Webhook paused. Responses that arrive while it is paused are not sent to it.');
    }

    public function rotate(Request $request, CurrentWorkspace $current, string $form, string $webhook): RedirectResponse
    {
        [$record, $hook] = $this->webhookIn($current, $form, $webhook);

        $hook->forceFill(['secret' => $secret = FormWebhook::newSecret()])->save();
        ActivityLogger::record($current->workspace, $request->user(), 'webhook.secret_replaced', $record, ['url' => $hook->url]);

        return $this->back($current, $record, 'New secret made. The old one stops working now.')
            ->with('webhook_secret', ['id' => $hook->id, 'secret' => $secret]);
    }

    public function ping(Request $request, CurrentWorkspace $current, string $form, string $webhook): RedirectResponse
    {
        [$record, $hook] = $this->webhookIn($current, $form, $webhook);

        $delivery = WebhookSender::ping($hook);
        $message = $delivery->state === WebhookDelivery::SENT
            ? 'Test event delivered (HTTP '.$delivery->response_status.').'
            : 'The test event was not delivered: '.self::reason($delivery->last_error).'.';

        return $this->back($current, $record, $message);
    }

    public function destroy(Request $request, CurrentWorkspace $current, string $form, string $webhook): RedirectResponse
    {
        [$record, $hook] = $this->webhookIn($current, $form, $webhook);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);

        $hook->delete();
        ActivityLogger::record($current->workspace, $request->user(), 'webhook.deleted', $record, ['url' => $hook->url]);

        return $this->back($current, $record, 'Webhook removed, with its delivery log.');
    }

    public function retry(Request $request, CurrentWorkspace $current, string $form, string $delivery): RedirectResponse
    {
        $record = $this->formIn($current, $form);
        $this->authorize('manage', $record);

        $row = WebhookDelivery::query()->whereKey($delivery)
            ->whereIn('form_webhook_id', $record->webhooks()->select('id'))
            ->where('event', WebhookSender::EVENT_RESPONSE)
            ->firstOrFail();

        if (! $row->isRetryable()) {
            return $this->back($current, $record, 'This delivery is not waiting to be sent.');
        }

        $row->forceFill(['next_try_at' => now()])->save();
        $state = WebhookSender::attempt($row);

        return $this->back($current, $record, $state === WebhookDelivery::SENT
            ? 'Delivered.'
            : 'Still not delivered: '.self::reason($row->fresh()->last_error).'.');
    }

    /** Plain words for a delivery's error code. */
    public static function reason(?string $code): string
    {
        return match (true) {
            $code === null => 'no error recorded',
            $code === 'timeout' => 'the address did not answer in time',
            $code === 'connection_failed' => 'the connection failed',
            $code === 'dns_failed' => 'the host name could not be found',
            $code === 'blocked_address' => 'the address points to a private network',
            $code === 'redirect_not_followed' => 'the address answered with a redirect, which is not followed',
            $code === 'response_removed' => 'the response was deleted',
            $code === 'endpoint_paused' => 'the webhook was paused',
            $code === 'uncertain_lease_expired' => 'an earlier attempt stopped part way',
            str_starts_with($code, 'http_') => 'the address answered HTTP '.substr($code, 5),
            default => str_replace('_', ' ', $code),
        };
    }

    /** @return array{0: Form, 1: FormWebhook} */
    private function webhookIn(CurrentWorkspace $current, string $form, string $webhook): array
    {
        $record = $this->formIn($current, $form);
        $this->authorize('manage', $record);

        return [$record, $record->webhooks()->whereKey($webhook)->firstOrFail()];
    }

    private function back(CurrentWorkspace $current, Form $form, string $status): RedirectResponse
    {
        return redirect()->route('forms.webhooks', [$current->workspace->slug, $form->id])->with('status', $status)->setStatusCode(303);
    }
}
