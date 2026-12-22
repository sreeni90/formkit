<x-layouts.form :title="$form->title" :embedded="$embedded">
    <div role="status" class="rounded-lg border border-zinc-300 bg-white p-6">
        <h1 class="mb-2 text-xl font-semibold">{{ $form->title }}</h1>
        <p>This form is closed and is not accepting responses.</p>
    </div>
</x-layouts.form>
