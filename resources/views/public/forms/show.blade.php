<x-layouts.form :title="$form->title" :embedded="$embedded">
    <h1 class="mb-6 text-2xl font-semibold break-words">{{ $form->title }}</h1>

    <form method="POST" action="{{ route('public-forms.submit', $form->slug) }}{{ $embedded ? '?embed=1' : '' }}" novalidate
        @if (collect($schema['fields'])->contains('type', 'file')) enctype="multipart/form-data" @endif>
        <input type="hidden" name="request_key" value="{{ $nonce['request_key'] }}">
        <input type="hidden" name="version" value="{{ $nonce['version'] }}">
        <input type="hidden" name="expires" value="{{ $nonce['expires'] }}">
        <input type="hidden" name="signature" value="{{ $nonce['signature'] }}">

        {{-- Spam trap: people never see or fill this field. --}}
        <div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden">
            <label for="website">Leave this field empty</label>
            <input id="website" name="website" type="text" tabindex="-1" autocomplete="off" value="">
        </div>

        @include('forms._fields', ['schema' => $schema, 'values' => $values, 'answerErrors' => $answerErrors, 'chooseAgain' => $chooseAgain ?? []])

        <div class="mt-6 border-t border-zinc-200 pt-4">
            @if (($schema['consent'] ?? '') !== '')
                <p id="consent-text" class="mb-3 text-sm text-zinc-700">{{ $schema['consent'] }}</p>
            @endif
            <button type="submit" class="btn-primary" @if (($schema['consent'] ?? '') !== '') aria-describedby="consent-text" @endif>{{ $schema['submit_label'] ?? 'Send' }}</button>
        </div>
    </form>

    @if ($answerErrors->any())
        <script>document.getElementById('error-summary')?.focus();</script>
    @endif
</x-layouts.form>
