<x-layouts.app :title="'Preview: '.$form->title">
    @include('forms._tabs')
    <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">This is the saved draft. Use it to check labels and error messages. Preview answers are checked but never stored.</p>
    @if ($checked)
        <div role="status" class="mb-4 rounded-md border border-green-300 bg-green-50 p-3 text-sm text-green-900">These answers pass every rule. Nothing was stored.</div>
    @endif
    @if (! $schema['fields'])
        <p>The draft has no fields yet. Add some in the builder.</p>
    @else
        <form method="POST" action="{{ route('forms.preview', [$workspace->slug, $form->id]) }}" novalidate class="card max-w-xl bg-white text-zinc-900"
            @if (collect($schema['fields'])->contains('type', 'file')) enctype="multipart/form-data" @endif>
            @csrf
            @include('forms._fields', ['schema' => $schema, 'values' => $values, 'answerErrors' => $answerErrors])
            <div class="mt-6 border-t border-zinc-200 pt-4">
                @if ($schema['consent'] !== '')
                    <p class="mb-3 text-sm text-zinc-700">{{ $schema['consent'] }}</p>
                @endif
                <button type="submit" class="btn-primary">Check answers ({{ $schema['submit_label'] }})</button>
            </div>
        </form>
    @endif
</x-layouts.app>
