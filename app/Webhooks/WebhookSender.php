<?php

namespace App\Webhooks;

use App\Forms\FormSchema;
use App\Models\FormWebhook;
use App\Models\Submission;
use App\Models\WebhookDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends webhook deliveries. Each attempt claims the row with a lease, rebuilds
 * the body from the response as it is now, signs it and posts it to the
 * checked address. Failures are retried on a fixed schedule, then left as
 * failed for a manager to retry.
 *
 * Signature header: FormKit-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<body>">
 */
class WebhookSender
{
    public const EVENT_RESPONSE = 'response.created';

    public const EVENT_PING = 'ping';

    /** Queue a delivery for a new response, to be sent after the response is committed. */
    public static function queueForResponse(FormWebhook $webhook, Submission $submission): WebhookDelivery
    {
        $delivery = WebhookDelivery::query()->firstOrCreate(
            ['event_key' => 'webhook:'.$webhook->id.':response:'.$submission->id],
            [
                'uuid' => (string) Str::uuid(),
                'form_webhook_id' => $webhook->id,
                'submission_id' => $submission->id,
                'event' => self::EVENT_RESPONSE,
                'state' => WebhookDelivery::PENDING,
                'next_try_at' => now(),
            ],
        );

        // After commit, and after the visitor has their receipt where the server allows it.
        DB::afterCommit(fn () => \Illuminate\Support\defer(fn () => self::attempt($delivery->fresh())));

        return $delivery;
    }

    /** Send a test event now. Pings are not retried. */
    public static function ping(FormWebhook $webhook): WebhookDelivery
    {
        $delivery = WebhookDelivery::query()->create([
            'uuid' => $uuid = (string) Str::uuid(),
            'form_webhook_id' => $webhook->id,
            'event' => self::EVENT_PING,
            'event_key' => 'webhook:'.$webhook->id.':ping:'.$uuid,
            'state' => WebhookDelivery::PENDING,
            'next_try_at' => now(),
        ]);

        self::attempt($delivery);

        return $delivery->fresh();
    }

    public static function attempt(?WebhookDelivery $delivery): ?string
    {
        if (! $delivery) {
            return null;
        }

        $claimed = WebhookDelivery::query()
            ->whereKey($delivery->getKey())
            ->whereIn('state', [WebhookDelivery::PENDING, WebhookDelivery::FAILED])
            ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', now()))
            ->update([
                'state' => WebhookDelivery::SENDING,
                'lease_until' => now()->addSeconds(60),
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return $delivery->fresh()?->state;
        }

        $delivery->refresh()->load('webhook.form');
        $webhook = $delivery->webhook;

        if (! $webhook->active) {
            return self::finish($delivery, WebhookDelivery::CANCELLED, null, 'endpoint_paused');
        }

        $payload = self::payload($delivery);
        if ($payload === null) {
            // The response was deleted or is past retention: there is nothing to send.
            return self::finish($delivery, WebhookDelivery::CANCELLED, null, 'response_removed');
        }

        try {
            $target = WebhookTarget::resolve($webhook->url);
        } catch (WebhookRefused $e) {
            return self::failed($delivery, null, $e->reason, 0);
        }

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $timestamp = now()->getTimestamp();
        $started = hrtime(true);

        try {
            $response = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$target->curlResolve()]],
            ])
                ->timeout((int) config('formkit.webhooks.timeout_seconds'))
                ->connectTimeout((int) config('formkit.webhooks.connect_timeout_seconds'))
                ->withHeaders([
                    'User-Agent' => 'FormKit-Webhooks/1',
                    'FormKit-Event' => $delivery->event,
                    'FormKit-Delivery' => $delivery->uuid,
                    'FormKit-Signature' => self::signatureHeader($webhook->secret, $timestamp, $body),
                ])
                ->withBody($body, 'application/json')
                ->post($target->url);
        } catch (ConnectionException $e) {
            $reason = str_contains(strtolower($e->getMessage()), 'timed out') ? 'timeout' : 'connection_failed';

            return self::failed($delivery, null, $reason, self::elapsed($started));
        } catch (\Throwable $e) {
            report($e);

            return self::failed($delivery, null, 'request_error', self::elapsed($started));
        }

        $status = $response->status();
        if ($status >= 200 && $status < 300) {
            $webhook->forceFill(['last_success_at' => now()])->save();

            return self::finish($delivery, WebhookDelivery::SENT, $status, null, self::elapsed($started));
        }

        $reason = $status >= 300 && $status < 400 ? 'redirect_not_followed' : 'http_'.$status;

        return self::failed($delivery, $status, $reason, self::elapsed($started));
    }

    /** The JSON body for a delivery, or null when its response no longer exists. */
    public static function payload(WebhookDelivery $delivery): ?array
    {
        $form = $delivery->webhook->form;
        $base = [
            'id' => $delivery->uuid,
            'type' => $delivery->event,
            'created_at' => $delivery->created_at->utc()->toIso8601String(),
            'form' => [
                'id' => $form->id,
                'slug' => $form->slug,
                'title' => $form->title,
                'url' => route('public-forms.show', $form->slug),
            ],
        ];

        if ($delivery->event === self::EVENT_PING) {
            return $base + ['response' => null, 'test' => true];
        }

        $submission = $delivery->submission_id ? Submission::query()->with(['version', 'values', 'files'])->find($delivery->submission_id) : null;
        if (! $submission || (int) $submission->form_id !== (int) $form->id) {
            return null;
        }
        $cutoff = $form->retentionCutoff();
        if ($cutoff && $submission->received_at->lt($cutoff)) {
            return null;
        }

        $answers = $submission->answers();
        $files = $submission->files->keyBy('field_key');
        $rows = [];
        foreach ($submission->version->fields() as $field) {
            if (! array_key_exists($field['key'], $answers)) {
                continue;
            }
            $value = $answers[$field['key']];
            if ($field['type'] === 'file' && $file = $files->get($field['key'])) {
                $value = ['name' => $file->original_name, 'size' => (int) $file->size, 'type' => $file->mime_type, 'sha256' => $file->sha256];
            }
            $rows[] = [
                'key' => $field['key'],
                'label' => $field['label'],
                'type' => $field['type'],
                'value' => $value,
                'text' => FormSchema::display($field, $answers[$field['key']]),
            ];
        }

        return $base + [
            'response' => [
                'receipt' => $submission->receipt,
                'received_at' => $submission->received_at->utc()->toIso8601String(),
                'version' => $submission->version->version_no,
                'answers' => $rows,
            ],
        ];
    }

    public static function signatureHeader(string $secret, int $timestamp, string $body): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /** Retry deliveries that are due, in a bounded batch. */
    public static function retryDue(int $limit = 25): int
    {
        $due = WebhookDelivery::query()
            ->where(fn ($q) => $q->where('state', WebhookDelivery::PENDING)
                ->orWhere(fn ($q) => $q->where('state', WebhookDelivery::SENDING)->where('lease_until', '<', now())))
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($due as $delivery) {
            if ($delivery->state === WebhookDelivery::SENDING) {
                // The earlier attempt stopped part way; the receiver may have it already and can use FormKit-Delivery to tell.
                $delivery->forceFill(['state' => WebhookDelivery::PENDING, 'last_error' => 'uncertain_lease_expired'])->save();
            }
            try {
                self::attempt($delivery);
            } catch (\Throwable $e) {
                // One broken row (for example an endpoint removed mid-run) must not stop the batch.
                report($e);
            }
        }

        return $due->count();
    }

    /** Most attempts a response delivery gets before it is left as failed. */
    public static function maxTries(): int
    {
        return count((array) config('formkit.webhooks.retry_minutes')) + 1;
    }

    private static function failed(WebhookDelivery $delivery, ?int $status, string $reason, int $ms): string
    {
        $tries = $delivery->tries + 1;
        $delays = array_values((array) config('formkit.webhooks.retry_minutes'));
        $final = $delivery->event === self::EVENT_PING || $tries >= self::maxTries();

        Log::info('Webhook delivery failed', ['delivery_id' => $delivery->id, 'reason' => $reason, 'tries' => $tries]);
        $delivery->webhook->forceFill(['last_failure_at' => now()])->save();

        $delivery->forceFill([
            'state' => $final ? WebhookDelivery::FAILED : WebhookDelivery::PENDING,
            'tries' => $tries,
            'next_try_at' => $final ? null : now()->addMinutes((int) ($delays[$tries - 1] ?? end($delays))),
            'lease_until' => null,
            'response_status' => $status,
            'last_error' => substr($reason, 0, 120),
            'duration_ms' => $ms,
        ])->save();

        return $delivery->state;
    }

    private static function finish(WebhookDelivery $delivery, string $state, ?int $status, ?string $reason, ?int $ms = null): string
    {
        $delivery->forceFill([
            'state' => $state,
            'tries' => $state === WebhookDelivery::SENT ? $delivery->tries + 1 : $delivery->tries,
            'sent_at' => $state === WebhookDelivery::SENT ? now() : null,
            'next_try_at' => null,
            'lease_until' => null,
            'response_status' => $status,
            'last_error' => $reason,
            'duration_ms' => $ms,
        ])->save();

        return $state;
    }

    private static function elapsed(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
