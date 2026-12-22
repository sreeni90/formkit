<x-layouts.app :title="'Response '.$submission->receipt">
    @include('forms._tabs')
    <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">
        {{ $form->title }}, version {{ $submission->version->version_no }}, received {{ $submission->received_at->timezone($workspace->timezone)->toDayDateTimeString() }} ({{ $workspace->timezone }}).
        Labels are shown as the visitor saw them.
    </p>

    <dl class="card mb-6 grid gap-4">
        @foreach ($rows as $row)
            <div>
                <dt class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ $row['label'] }}</dt>
                <dd class="whitespace-pre-line break-words">{{ $row['value'] !== '' ? $row['value'] : '—' }}</dd>
            </div>
        @endforeach
    </dl>

    <details class="card border-red-300 dark:border-red-800">
        <summary class="cursor-pointer font-semibold">Delete this response</summary>
        <form method="POST" action="{{ route('responses.destroy', [$workspace->slug, $submission->id]) }}" class="mt-4">
            @csrf
            @method('DELETE')
            <label class="mb-4 flex min-h-11 items-center gap-2 text-sm">
                <input type="checkbox" name="confirm" value="1" required>
                Delete response {{ $submission->receipt }} and all its answers. This cannot be undone.
            </label>
            @error('confirm') <p class="mb-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
            <button class="btn-danger">Delete response</button>
        </form>
    </details>
</x-layouts.app>
