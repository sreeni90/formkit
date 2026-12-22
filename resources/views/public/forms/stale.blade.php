<x-layouts.form :title="$form->title" :embedded="$embedded">
    <div role="alert" class="rounded-lg border border-amber-300 bg-amber-50 p-6 text-amber-950">
        <h1 class="mb-2 text-xl font-semibold">This form has changed</h1>
        <p class="mb-4">The questions were updated while the page was open, so your answers were not saved. Reload the form to see the current version.</p>
        <a class="btn-primary" href="{{ route('public-forms.show', $form->slug) }}{{ $embedded ? '?embed=1' : '' }}">Reload the form</a>
    </div>
</x-layouts.form>
