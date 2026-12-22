<x-layouts.app :title="$form->title">
    @include('forms._tabs')
    @php($manager = $role->atLeast(\App\Enums\Role::Manager))

    <section class="card mb-6" aria-labelledby="state-heading">
        <h2 id="state-heading" class="mb-2 text-lg font-semibold">Status: {{ $form->stateLabel() }}</h2>
        @if ($form->activeVersion)
            <p class="mb-3 text-sm text-zinc-700 dark:text-zinc-300">Visitors see version {{ $form->activeVersion->version_no }}, published {{ $form->activeVersion->published_at->timezone($workspace->timezone)->toDayDateTimeString() }}.</p>
        @else
            <p class="mb-3 text-sm text-zinc-700 dark:text-zinc-300">Not published yet. Visitors cannot see this form.</p>
        @endif
        @if ($draftChanged && $form->activeVersion)
            <p class="mb-3 text-sm text-amber-800 dark:text-amber-200">The draft has changes that are not published.</p>
        @endif
        @error('publish') <p class="mb-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('fields') <p class="mb-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('state') <p class="mb-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror

        @if ($manager)
            <div class="flex flex-wrap gap-2">
                @if ($draftChanged)
                    <form method="POST" action="{{ route('forms.publish', [$workspace->slug, $form->id]) }}">@csrf<button class="btn-primary">{{ $form->activeVersion ? 'Publish a new version' : 'Publish' }}</button></form>
                @endif
                @if ($form->state === \App\Models\Form::LIVE)
                    <form method="POST" action="{{ route('forms.close', [$workspace->slug, $form->id]) }}">@csrf<button class="btn-secondary">Close the form</button></form>
                @elseif ($form->state === \App\Models\Form::CLOSED)
                    <form method="POST" action="{{ route('forms.reopen', [$workspace->slug, $form->id]) }}">@csrf<button class="btn-secondary">Reopen version {{ $form->activeVersion->version_no }}</button></form>
                @endif
            </div>
        @else
            <p class="text-sm">A manager publishes the draft when it is ready.</p>
        @endif
    </section>

    @if ($form->activeVersion)
        <section class="card mb-6" aria-labelledby="share-heading">
            <h2 id="share-heading" class="mb-3 text-lg font-semibold">Share</h2>
            <label for="hosted-url" class="block text-sm font-medium">Hosted page</label>
            <input id="hosted-url" class="field-input mb-4 font-mono text-sm" readonly value="{{ $hostedUrl }}">
            <label for="embed-code" class="block text-sm font-medium">Embed code</label>
            <textarea id="embed-code" class="field-input font-mono text-sm" rows="3" readonly><iframe src="{{ $hostedUrl }}?embed=1" title="{{ $form->title }}" style="width:100%;min-height:640px;border:0" loading="lazy"></iframe></textarea>
            <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">
                @if ($form->embed_origins)
                    Websites allowed to embed it: {{ implode(', ', $form->embed_origins) }}.
                @else
                    No website may embed it yet; only the hosted page works.
                @endif
                @if ($manager) <a class="link" href="{{ route('forms.settings', [$workspace->slug, $form->id]) }}">Change in settings</a>. @endif
                The form uses no cookies, so it works when a browser blocks third-party cookies.
            </p>
        </section>
    @endif

    @if ($versions->isNotEmpty())
        <section class="card" aria-labelledby="versions-heading">
            <h2 id="versions-heading" class="mb-3 text-lg font-semibold">Published versions</h2>
            <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                @foreach ($versions as $version)
                    <li class="flex flex-wrap gap-2 py-2">
                        <span class="mr-auto">Version {{ $version->version_no }} · {{ count($version->fields()) }} fields · {{ $version->published_at->timezone($workspace->timezone)->toDayDateTimeString() }}</span>
                        @if ($manager)
                            <a class="link" href="{{ route('forms.responses', [$workspace->slug, $form->id, 'version' => $version->id]) }}">{{ $version->submissions_count }} {{ \Illuminate\Support\Str::plural('response', $version->submissions_count) }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
