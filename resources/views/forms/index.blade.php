<x-layouts.app title="Forms">
    <section class="card mb-6" aria-labelledby="new-form-heading">
        <h2 id="new-form-heading" class="mb-3 text-lg font-semibold">New form</h2>
        <form method="POST" action="{{ route('forms.store', $workspace->slug) }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <div class="grow">
                <x-field name="title" label="Title" maxlength="200" required placeholder="Request a quote" />
            </div>
            <button class="btn-primary mb-4">Create form</button>
        </form>
    </section>

    @if ($forms->isEmpty())
        <p class="text-zinc-700 dark:text-zinc-300">No forms yet. Create one above, add fields, then publish it and paste the embed code into a website.</p>
    @else
        <ul class="grid gap-3">
            @foreach ($forms as $form)
                <li class="card flex flex-wrap items-center gap-3">
                    <div class="mr-auto">
                        <a href="{{ route('forms.show', [$workspace->slug, $form->id]) }}" class="link break-words">{{ $form->title }}</a>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $form->stateLabel() }}@if ($form->activeVersion) · version {{ $form->activeVersion->version_no }}@endif
                            @if ($role->atLeast(\App\Enums\Role::Manager)) · {{ $form->submissions_count }} {{ \Illuminate\Support\Str::plural('response', $form->submissions_count) }}@endif
                        </p>
                    </div>
                    <a class="btn-secondary" href="{{ route('forms.edit', [$workspace->slug, $form->id]) }}">Edit draft</a>
                    @if ($role->atLeast(\App\Enums\Role::Manager))
                        <a class="btn-secondary" href="{{ route('forms.responses', [$workspace->slug, $form->id]) }}">Responses</a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
