<x-layouts.app :title="'Webhooks: '.$form->title">
    @include('forms._tabs')

    <p class="mb-4 max-w-2xl text-sm text-zinc-700 dark:text-zinc-300">
        FormKit posts each new response as JSON to these addresses, signed with the webhook's secret.
        Failed deliveries are retried after {{ implode(', ', array_map(fn ($m) => $m < 60 ? $m.' min' : ($m / 60).' h', $retryMinutes)) }}, then marked failed.
        Retries run when cron runs. <a class="link" href="https://github.com/sreeni90/formkit/blob/main/docs/WEBHOOKS.md">How to check the signature</a>.
    </p>

    @if (session('webhook_secret'))
        <div role="status" class="card mb-6 border-amber-300 dark:border-amber-700">
            <h2 class="mb-2 font-semibold">Copy this secret now</h2>
            <p class="mb-2 text-sm">It is shown only once. Your receiving code uses it to check the FormKit-Signature header.</p>
            <label for="new-secret" class="sr-only">Webhook secret</label>
            <input id="new-secret" class="field-input font-mono text-sm" readonly value="{{ session('webhook_secret')['secret'] }}">
        </div>
    @endif

    <section aria-labelledby="endpoints-heading" class="mb-8 grid gap-4">
        <h2 id="endpoints-heading" class="text-lg font-semibold">Addresses</h2>
        @forelse ($webhooks as $webhook)
            <div class="card grid gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-sm break-all">{{ $webhook->url }}</span>
                    <span class="rounded px-2 py-1 text-xs font-semibold {{ $webhook->active ? 'bg-green-100 text-green-900 dark:bg-green-950 dark:text-green-100' : 'bg-zinc-100 dark:bg-zinc-700' }}">{{ $webhook->active ? 'Active' : 'Paused' }}</span>
                </div>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    Secret ending {{ $webhook->secretHint() }}.
                    Last delivered: {{ $webhook->last_success_at?->timezone($workspace->timezone)->format('Y-m-d H:i') ?? 'never' }}.
                    @if ($webhook->last_failure_at) Last failure: {{ $webhook->last_failure_at->timezone($workspace->timezone)->format('Y-m-d H:i') }}. @endif
                </p>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('forms.webhooks.ping', [$workspace->slug, $form->id, $webhook->id]) }}">@csrf<button class="btn-secondary">Send a test event</button></form>
                    <form method="POST" action="{{ route('forms.webhooks.update', [$workspace->slug, $form->id, $webhook->id]) }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="active" value="{{ $webhook->active ? 0 : 1 }}">
                        <button class="btn-secondary">{{ $webhook->active ? 'Pause' : 'Resume' }}</button>
                    </form>
                    <form method="POST" action="{{ route('forms.webhooks.rotate', [$workspace->slug, $form->id, $webhook->id]) }}">@csrf<button class="btn-secondary">Replace secret</button></form>
                </div>
                <details>
                    <summary class="cursor-pointer text-sm font-semibold">Remove this address</summary>
                    <form method="POST" action="{{ route('forms.webhooks.destroy', [$workspace->slug, $form->id, $webhook->id]) }}" class="mt-3">
                        @csrf @method('DELETE')
                        <label class="mb-3 flex min-h-11 items-center gap-2 text-sm">
                            <input type="checkbox" name="confirm" value="1" required> Stop sending to this address and delete its delivery log.
                        </label>
                        <button class="btn-danger">Remove</button>
                    </form>
                </details>
            </div>
        @empty
            <p class="text-sm">No webhooks yet.</p>
        @endforelse

        @if ($webhooks->count() < $maxWebhooks)
            <form method="POST" action="{{ route('forms.webhooks.store', [$workspace->slug, $form->id]) }}" class="card">
                @csrf
                <x-field name="url" label="Add an address" type="url" placeholder="https://example.com/hooks/formkit" maxlength="500" required
                    help="https only. Addresses on private or local networks are refused." />
                <button class="btn-primary">Add webhook</button>
            </form>
        @endif
    </section>

    <section aria-labelledby="log-heading">
        <h2 id="log-heading" class="mb-2 text-lg font-semibold">Recent deliveries</h2>
        @if ($deliveries->isEmpty())
            <p class="text-sm">Nothing sent yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">Recent webhook deliveries, newest first</caption>
                    <thead>
                        <tr class="border-b border-zinc-200 dark:border-zinc-700">
                            <th scope="col" class="py-2 pr-4">Created ({{ $workspace->timezone }})</th>
                            <th scope="col" class="py-2 pr-4">Event</th>
                            <th scope="col" class="py-2 pr-4">Result</th>
                            <th scope="col" class="py-2">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($deliveries as $delivery)
                            <tr class="border-b border-zinc-100 align-top dark:border-zinc-800">
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $delivery->created_at->timezone($workspace->timezone)->format('Y-m-d H:i') }}</td>
                                <td class="py-2 pr-4">
                                    {{ $delivery->event === 'ping' ? 'Test' : 'Response '.($delivery->submission?->receipt ?? '(deleted)') }}
                                    @if ($webhooks->count() > 1)<span class="block break-all text-xs text-zinc-600 dark:text-zinc-400">{{ $delivery->webhook->url }}</span>@endif
                                </td>
                                <td class="py-2 pr-4">
                                    {{ ucfirst($delivery->state) }}@if ($delivery->response_status), HTTP {{ $delivery->response_status }}@endif.
                                    {{ $delivery->tries }} {{ \Illuminate\Support\Str::plural('try', $delivery->tries) }}.
                                    @if ($delivery->state !== 'sent' && $delivery->last_error)
                                        <span class="block text-zinc-600 dark:text-zinc-400">{{ ucfirst(\App\Http\Controllers\Forms\WebhookController::reason($delivery->last_error)) }}.</span>
                                    @endif
                                    @if ($delivery->state === 'pending' && $delivery->next_try_at)
                                        <span class="block text-zinc-600 dark:text-zinc-400">Next try {{ $delivery->next_try_at->timezone($workspace->timezone)->format('H:i') }}.</span>
                                    @endif
                                </td>
                                <td class="py-2">
                                    @if ($delivery->event === 'response.created' && $delivery->isRetryable())
                                        <form method="POST" action="{{ route('forms.webhooks.retry', [$workspace->slug, $form->id, $delivery->id]) }}">@csrf<button class="btn-secondary">Retry now</button></form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.app>
