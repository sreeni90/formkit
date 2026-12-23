<x-layouts.app :title="'Settings: '.$form->title">
    @include('forms._tabs')
    <form method="POST" action="{{ route('forms.settings.update', [$workspace->slug, $form->id]) }}" class="card grid gap-2">
        @csrf
        @method('PUT')
        <x-field name="title" label="Title" :value="$form->title" maxlength="200" required />

        <div class="mb-4">
            <label for="notify_user_id" class="block text-sm font-medium">Send new-response alerts to</label>
            <select id="notify_user_id" name="notify_user_id" class="field-input" aria-describedby="notify-help">
                <option value="">Nobody</option>
                @foreach ($recipients as $user)
                    <option value="{{ $user->id }}" @selected((int) old('notify_user_id', $form->notify_user_id) === $user->id)>{{ $user->name }} ({{ $user->email }})</option>
                @endforeach
            </select>
            <p id="notify-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Managers with a verified email address. Alerts say a response arrived; the answers stay in this app.</p>
            @error('notify_user_id') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        </div>

        <div class="mb-4">
            <label for="embed_origins" class="block text-sm font-medium">Websites allowed to embed this form</label>
            <textarea id="embed_origins" name="embed_origins" rows="3" class="field-input font-mono text-sm" aria-describedby="origins-help">{{ old('embed_origins', implode("\n", $form->embed_origins ?? [])) }}</textarea>
            <p id="origins-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">One per line, like https://www.example.com. Browsers block the iframe on any other website. The hosted page always works.</p>
            @error('embed_origins') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        </div>

        <div class="mb-4">
            <label for="retention_days" class="block text-sm font-medium">Keep responses for</label>
            <select id="retention_days" name="retention_days" class="field-input">
                @foreach ($retentionChoices as $days)
                    <option value="{{ $days }}" @selected((string) old('retention_days', $form->retention_days) === (string) $days)>{{ $days ? $days.' days' : 'Until deleted' }}</option>
                @endforeach
            </select>
            @error('retention_days') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Files sent with responses are deleted with them. Form files in this workspace: {{ \App\Forms\FormSchema::size($filesUsed) }} of {{ \App\Forms\FormSchema::size($filesQuota) }}.</p>
        </div>

        <div class="mb-4">
            <label for="thank_you" class="block text-sm font-medium">Thank-you message (plain text)</label>
            <textarea id="thank_you" name="thank_you" rows="3" class="field-input" maxlength="1000">{{ old('thank_you', $form->thank_you) }}</textarea>
            @error('thank_you') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        </div>

        <div><button class="btn-primary">Save settings</button></div>
    </form>
</x-layouts.app>
