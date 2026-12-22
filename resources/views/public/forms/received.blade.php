<x-layouts.form :title="$form->title" :embedded="$embedded">
    <div role="status" class="rounded-lg border border-green-300 bg-green-50 p-6 text-green-950">
        <h1 class="mb-2 text-xl font-semibold">Thank you</h1>
        @if ($form->thank_you)
            <p class="whitespace-pre-line">{{ $form->thank_you }}</p>
        @else
            <p>Your response has been received.</p>
        @endif
        @if ($submission)
            <p class="mt-4 text-sm">Receipt: <strong>{{ $submission->receipt }}</strong></p>
        @endif
    </div>
</x-layouts.form>
