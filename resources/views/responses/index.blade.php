<x-layouts.app :title="'Responses: '.$form->title">
    @include('forms._tabs')

    @if ($alerts->isNotEmpty())
        <div role="status" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
            <p class="mb-2">{{ $alerts->count() }} new-response {{ \Illuminate\Support\Str::plural('alert', $alerts->count()) }} not sent yet. The responses are saved; only the email is waiting. It is retried automatically when cron runs.</p>
            @if ($canRetry)
                <ul class="grid gap-1">
                    @foreach ($alerts as $alert)
                        <li class="flex flex-wrap items-center gap-2">
                            <span>Alert to {{ $alert->recipient }} ({{ $alert->state }}, {{ $alert->tries }} {{ \Illuminate\Support\Str::plural('try', $alert->tries) }})</span>
                            <form method="POST" action="{{ route('deliveries.retry', [$workspace->slug, $alert->id]) }}">@csrf<button class="btn-secondary">Retry now</button></form>
                        </li>
                    @endforeach
                </ul>
            @else
                <p>The workspace owner can retry it by hand.</p>
            @endif
        </div>
    @endif

    <form method="GET" action="{{ route('forms.responses', [$workspace->slug, $form->id]) }}" class="card mb-6 flex flex-wrap items-end gap-3">
        <div>
            <label for="from" class="block text-sm font-medium">From</label>
            <input id="from" name="from" type="date" class="field-input" value="{{ $filters['from'] }}">
        </div>
        <div>
            <label for="to" class="block text-sm font-medium">To</label>
            <input id="to" name="to" type="date" class="field-input" value="{{ $filters['to'] }}">
        </div>
        <div>
            <label for="version" class="block text-sm font-medium">Version</label>
            <select id="version" name="version" class="field-input">
                <option value="">All versions</option>
                @foreach ($versions as $version)
                    <option value="{{ $version->id }}" @selected($filters['version'] === $version->id)>Version {{ $version->version_no }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn-secondary">Filter</button>
        @error('to') <p class="w-full text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
    </form>

    @if ($versions->isNotEmpty())
        <div class="mb-4 flex flex-wrap gap-2">
            @foreach ($versions as $version)
                <a class="btn-secondary" href="{{ route('forms.export', [$workspace->slug, $form->id, 'version' => $version->id, 'from' => $filters['from'], 'to' => $filters['to']]) }}">Export version {{ $version->version_no }} (CSV)</a>
            @endforeach
        </div>
    @endif

    @if ($form->retention_days)
        <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">Responses older than {{ $form->retention_days }} days are removed.</p>
    @endif

    @if ($submissions->isEmpty())
        <p>No responses match.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">Responses</caption>
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                        <th scope="col" class="py-2 pr-4">Received ({{ $workspace->timezone }})</th>
                        <th scope="col" class="py-2 pr-4">Version</th>
                        <th scope="col" class="py-2 pr-4">First answer</th>
                        <th scope="col" class="py-2">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($submissions as $submission)
                        @php
                            $fields = $submission->version->fields();
                            $answers = $submission->answers();
                            $first = collect($fields)->first(fn ($f) => isset($answers[$f['key']]));
                        @endphp
                        <tr class="border-b border-zinc-100 dark:border-zinc-800">
                            <td class="py-2 pr-4"><a class="link" href="{{ route('responses.show', [$workspace->slug, $submission->id]) }}">{{ $submission->received_at->timezone($workspace->timezone)->format('Y-m-d H:i') }}</a></td>
                            <td class="py-2 pr-4">{{ $submission->version->version_no }}</td>
                            <td class="max-w-xs truncate py-2 pr-4">@if ($first){{ $first['label'] }}: {{ \App\Forms\FormSchema::display($first, $answers[$first['key']]) }}@endif</td>
                            <td class="py-2 font-mono">{{ $submission->receipt }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $submissions->links() }}</div>
    @endif
</x-layouts.app>
