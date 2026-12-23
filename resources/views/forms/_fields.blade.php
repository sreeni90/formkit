{{--
    Renders a form schema. Used by the public form and the builder preview.
    Expects $schema, $values (key => value) and $answerErrors (MessageBag keyed by field key).
    Optional $chooseAgain: file field keys whose file was not kept after a correction.

    Fields with a condition carry data-show-if. Without JavaScript every field
    is shown with a note saying when it is needed; the server ignores answers
    to fields that are hidden for the answers given.
--}}
@php
    $chooseAgain ??= [];
    $visibility = \App\Forms\FormSchema::visibility($schema, $values);
@endphp
@if ($answerErrors->any())
    <div id="error-summary" role="alert" tabindex="-1" class="mb-6 rounded-md border border-red-300 bg-red-50 p-4 text-sm text-red-900">
        <h2 class="mb-2 font-semibold">Please fix {{ $answerErrors->count() === 1 ? 'this problem' : 'these problems' }}</h2>
        <ul class="list-disc pl-5">
            @foreach ($answerErrors->get('_form') as $message)
                <li>{{ $message }}</li>
            @endforeach
            @foreach ($schema['fields'] as $field)
                @foreach ($answerErrors->get($field['key']) as $message)
                    <li><a class="underline" href="#f-{{ $field['key'] }}">{{ $message }}</a></li>
                @endforeach
            @endforeach
        </ul>
    </div>
@endif

@foreach ($schema['fields'] as $field)
    @php
        $key = $field['key'];
        $id = 'f-'.$key;
        $name = 'answers['.$key.']';
        $value = $values[$key] ?? null;
        $error = $answerErrors->first($key);
        $again = in_array($key, $chooseAgain, true);
        $condition = $field['show_if'] ?? null;
        $conditionText = \App\Forms\FormSchema::describeCondition($schema, $field);
        $describedBy = trim(($field['help'] !== '' ? $id.'-help ' : '').($field['type'] === 'file' ? $id.'-limits ' : '').($error ? $id.'-error ' : '').($again ? $id.'-again' : ''));
    @endphp
    <div class="mb-5" data-field="{{ $key }}"
        @if ($condition) data-show-if="{{ json_encode($condition) }}" data-source-type="{{ collect($schema['fields'])->firstWhere('key', $condition['field'])['type'] ?? '' }}" @if (! ($visibility[$key] ?? true)) data-start-hidden @endif @endif>
        @if ($conditionText)
            <p class="condition-note mb-1 text-sm text-zinc-600">Only needed if {{ $conditionText }}.</p>
        @endif
        @if (in_array($field['type'], ['single', 'multiple'], true))
            <fieldset id="{{ $id }}" tabindex="-1" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                <legend class="text-sm font-medium">{{ $field['label'] }} @if ($field['required'])<span class="text-zinc-600">(required)</span>@endif</legend>
                @if ($field['help'] !== '')<p id="{{ $id }}-help" class="mt-1 text-sm text-zinc-600">{{ $field['help'] }}</p>@endif
                <div class="mt-2 grid gap-2">
                    @foreach ($field['options'] as $option)
                        @php($checked = $field['type'] === 'multiple' ? in_array($option['key'], (array) $value, true) : $value === $option['key'])
                        <label class="flex min-h-11 items-center gap-3 rounded-md border border-zinc-300 bg-white px-3 py-2">
                            <input type="{{ $field['type'] === 'multiple' ? 'checkbox' : 'radio' }}"
                                name="{{ $field['type'] === 'multiple' ? $name.'[]' : $name }}"
                                value="{{ $option['key'] }}" @checked($checked)
                                @if ($field['required'] && $field['type'] === 'single') required @endif
                                @if ($error) aria-invalid="true" @endif>
                            <span>{{ $option['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @else
            <label for="{{ $id }}" class="block text-sm font-medium">{{ $field['label'] }} @if ($field['required'])<span class="text-zinc-600">(required)</span>@endif</label>
            @if ($field['help'] !== '')<p id="{{ $id }}-help" class="mt-1 text-sm text-zinc-600">{{ $field['help'] }}</p>@endif
            @if ($field['type'] === 'file')
                @php($types = \App\Forms\FormSchema::acceptedTypes($field))
                <p id="{{ $id }}-limits" class="mt-1 text-sm text-zinc-600">{{ strtoupper(implode(', ', array_keys($types))) }}, up to {{ (int) ($field['max_mb'] ?? config('formkit.uploads.default_megabytes')) }} MB.</p>
                <input id="{{ $id }}" name="{{ $name }}" type="file" class="field-input"
                    accept="{{ implode(',', array_map(fn ($ext) => '.'.$ext, array_keys($types))) }}"
                    @if ($field['required']) required @endif @if ($error) aria-invalid="true" @endif
                    @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
            @elseif ($field['type'] === 'dropdown')
                <select id="{{ $id }}" name="{{ $name }}" class="field-input" @if ($field['required']) required @endif @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                    <option value="">Choose…</option>
                    @foreach ($field['options'] as $option)
                        <option value="{{ $option['key'] }}" @selected($value === $option['key'])>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            @elseif ($field['type'] === 'text' && $field['multiline'])
                <textarea id="{{ $id }}" name="{{ $name }}" rows="5" class="field-input"
                    @if ($field['max']) maxlength="{{ (int) $field['max'] }}" @endif
                    @if ($field['required']) required @endif @if ($error) aria-invalid="true" @endif
                    @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>{{ is_scalar($value) ? $value : '' }}</textarea>
            @else
                <input id="{{ $id }}" name="{{ $name }}" class="field-input"
                    type="{{ ['email' => 'email', 'number' => 'number'][$field['type']] ?? 'text' }}"
                    value="{{ is_scalar($value) ? $value : '' }}"
                    @if ($field['type'] === 'email') autocomplete="email" maxlength="{{ (int) min($field['max'] ?? 254, 254) }}" @endif
                    @if ($field['type'] === 'text' && $field['max']) maxlength="{{ (int) $field['max'] }}" @endif
                    @if ($field['type'] === 'number') step="any" inputmode="decimal" @if ($field['min'] !== null) min="{{ $field['min'] }}" @endif @if ($field['max'] !== null) max="{{ $field['max'] }}" @endif @endif
                    @if ($field['required']) required @endif @if ($error) aria-invalid="true" @endif
                    @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
            @endif
        @endif
        @if ($error)
            <p id="{{ $id }}-error" class="mt-1 text-sm text-red-700">{{ $error }}</p>
        @endif
        @if ($again)
            <p id="{{ $id }}-again" class="mt-1 text-sm text-amber-800">Choose your file again. Files are kept only once the whole form is sent.</p>
        @endif
    </div>
@endforeach
