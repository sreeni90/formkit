<x-layouts.form :title="$form->title" :embedded="$embedded">
    <div role="alert" class="rounded-lg border border-red-300 bg-red-50 p-6 text-red-950">
        <h1 class="mb-2 text-xl font-semibold">Your response was not saved</h1>
        <p class="mb-4">{{ $message }}</p>
        @if ($reload ?? false)
            <a class="btn-primary" href="{{ route('public-forms.show', $form->slug) }}{{ $embedded ? '?embed=1' : '' }}">Reload the form</a>
        @endif
    </div>
</x-layouts.form>
