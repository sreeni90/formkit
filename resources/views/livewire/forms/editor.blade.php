<form wire:submit="save" class="grid gap-6">
    @if ($status)
        <div role="status" class="rounded-md border border-green-300 bg-green-50 p-3 text-sm text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100">{{ $status }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">
            The draft was not saved. Fix the {{ $errors->count() === 1 ? 'problem' : $errors->count().' problems' }} marked below.
        </div>
    @endif

    <section class="card">
        <label for="form-title" class="block text-sm font-medium">Form title</label>
        <input id="form-title" wire:model="title" class="field-input" maxlength="200" required>
        @error('title') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
    </section>

    <section aria-labelledby="fields-heading" class="grid gap-4">
        <h2 id="fields-heading" class="text-lg font-semibold">Fields</h2>
        @if (! $fields)
            <p class="text-sm text-zinc-700 dark:text-zinc-300">No fields yet. Add one below.</p>
        @endif

        @foreach ($fields as $i => $field)
            @php($p = 'fields.'.$i)
            <fieldset class="card" wire:key="field-{{ $field['key'] ?? $i }}" aria-label="Field {{ $i + 1 }}: {{ $field['label'] ?? '' }}">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="rounded bg-zinc-100 px-2 py-1 text-xs font-semibold dark:bg-zinc-700">{{ $types[$field['type']] ?? $field['type'] }}</span>
                    <span class="text-xs text-zinc-600 dark:text-zinc-400">ID {{ $field['key'] ?? '' }}</span>
                    @if (! empty($field['show_if']['field']))
                        <span class="rounded bg-indigo-50 px-2 py-1 text-xs text-indigo-900 dark:bg-indigo-950 dark:text-indigo-100">Conditional</span>
                    @endif
                    <span class="ml-auto flex gap-1">
                        <button type="button" class="btn-secondary" wire:click="moveUp({{ $i }})" @disabled($i === 0) aria-label="Move {{ $field['label'] ?? 'field' }} up">↑</button>
                        <button type="button" class="btn-secondary" wire:click="moveDown({{ $i }})" @disabled($i === count($fields) - 1) aria-label="Move {{ $field['label'] ?? 'field' }} down">↓</button>
                        <button type="button" class="btn-secondary" wire:click="removeField({{ $i }})" aria-label="Remove {{ $field['label'] ?? 'field' }}">Remove</button>
                    </span>
                </div>
                @error($p.'.key') <p class="mb-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                @error($p.'.type') <p class="mb-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="f{{ $i }}-label" class="block text-sm font-medium">Label</label>
                        <input id="f{{ $i }}-label" wire:model="{{ $p }}.label" class="field-input" maxlength="{{ config('formkit.max_label_length') }}">
                        @error($p.'.label') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="f{{ $i }}-help" class="block text-sm font-medium">Help text (optional)</label>
                        <input id="f{{ $i }}-help" wire:model="{{ $p }}.help" class="field-input" maxlength="{{ config('formkit.max_help_length') }}">
                        @error($p.'.help') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                    </div>
                    <label class="flex min-h-11 items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="{{ $p }}.required"> Required
                    </label>
                    @if (($field['type'] ?? '') === 'file')
                        <fieldset class="sm:col-span-2">
                            <legend class="text-sm font-medium">Accepted files</legend>
                            <div class="flex flex-wrap gap-x-4">
                                @foreach ($fileKinds as $kind => $info)
                                    <label class="flex min-h-11 items-center gap-2 text-sm">
                                        <input type="checkbox" value="{{ $kind }}" wire:model="{{ $p }}.accept"> {{ $info['label'] }}
                                    </label>
                                @endforeach
                            </div>
                            @error($p.'.accept') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                        </fieldset>
                        <div>
                            <label for="f{{ $i }}-maxmb" class="block text-sm font-medium">Largest file (MB)</label>
                            <input id="f{{ $i }}-maxmb" type="number" min="1" max="{{ config('formkit.uploads.max_megabytes') }}" step="1" wire:model="{{ $p }}.max_mb" class="field-input" aria-describedby="f{{ $i }}-maxmb-help">
                            <p id="f{{ $i }}-maxmb-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                                Up to {{ config('formkit.uploads.max_megabytes') }} MB.
                                @if ($serverUploadMb > 0 && $serverUploadMb < (int) ($field['max_mb'] ?? 0))
                                    This server only accepts files up to {{ $serverUploadMb }} MB; ask your host to raise upload_max_filesize and post_max_size.
                                @endif
                                Only managers can download the files.
                            </p>
                            @error($p.'.max_mb') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    @if (($field['type'] ?? '') === 'text')
                        <label class="flex min-h-11 items-center gap-2 text-sm">
                            <input type="checkbox" wire:model="{{ $p }}.multiline"> Several lines
                        </label>
                    @endif

                    @if (in_array($field['type'] ?? '', ['text', 'email', 'number', 'multiple'], true))
                        @php($unit = match ($field['type']) { 'number' => 'value', 'multiple' => 'choices', default => 'characters' })
                        <div>
                            <label for="f{{ $i }}-min" class="block text-sm font-medium">Minimum {{ $unit }}</label>
                            <input id="f{{ $i }}-min" type="number" step="any" wire:model="{{ $p }}.min" class="field-input">
                            @error($p.'.min') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="f{{ $i }}-max" class="block text-sm font-medium">Maximum {{ $unit }}</label>
                            <input id="f{{ $i }}-max" type="number" step="any" wire:model="{{ $p }}.max" class="field-input">
                            @error($p.'.max') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>

                @if (in_array($field['type'] ?? '', \App\Forms\FormSchema::CHOICE_TYPES, true))
                    <div class="mt-4">
                        <p class="mb-2 text-sm font-medium">Options</p>
                        @error($p.'.options') <p class="mb-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                        <div class="grid gap-2">
                            @foreach ($field['options'] ?? [] as $j => $option)
                                <div class="flex items-start gap-2" wire:key="option-{{ $option['key'] ?? $j }}">
                                    <div class="grow">
                                        <label for="f{{ $i }}-o{{ $j }}" class="sr-only">Option {{ $j + 1 }}</label>
                                        <input id="f{{ $i }}-o{{ $j }}" wire:model="{{ $p }}.options.{{ $j }}.label" class="field-input mt-0">
                                        @error($p.'.options.'.$j.'.label') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                                    </div>
                                    <button type="button" class="btn-secondary" wire:click="removeOption({{ $i }}, {{ $j }})" aria-label="Remove option {{ $option['label'] ?? '' }}">Remove</button>
                                </div>
                            @endforeach
                        </div>
                        <button type="button" class="btn-secondary mt-2" wire:click="addOption({{ $i }})">Add option</button>
                    </div>
                @endif

                @if ($i > 0)
                    @php($sources = array_values(array_filter(array_slice($fields, 0, $i), fn ($f) => ($f['type'] ?? '') !== 'file')))
                    @php($condition = $field['show_if'] ?? [])
                    @php($source = collect($sources)->firstWhere('key', $condition['field'] ?? null))
                    <div class="mt-4 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <label for="f{{ $i }}-cond" class="block text-sm font-medium">Show this field</label>
                                <select id="f{{ $i }}-cond" wire:model.live="{{ $p }}.show_if.field" class="field-input">
                                    <option value="">Always</option>
                                    @foreach ($sources as $candidate)
                                        <option value="{{ $candidate['key'] }}">Only when “{{ \Illuminate\Support\Str::limit($candidate['label'] ?? '', 40) }}”…</option>
                                    @endforeach
                                    @if (! empty($condition['field']) && ! $source)
                                        <option value="{{ $condition['field'] }}">A field that is no longer above</option>
                                    @endif
                                </select>
                                @error($p.'.show_if.field') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                            </div>
                            @if ($source)
                                <div>
                                    <label for="f{{ $i }}-op" class="block text-sm font-medium">Comparison</label>
                                    <select id="f{{ $i }}-op" wire:model.live="{{ $p }}.show_if.operator" class="field-input">
                                        @foreach ($operators as $op => $words)
                                            <option value="{{ $op }}">{{ $words }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                @if (in_array($condition['operator'] ?? 'is', ['is', 'is_not'], true))
                                    <div>
                                        <label for="f{{ $i }}-val" class="block text-sm font-medium">Answer</label>
                                        @if (in_array($source['type'] ?? '', \App\Forms\FormSchema::CHOICE_TYPES, true))
                                            <select id="f{{ $i }}-val" wire:model="{{ $p }}.show_if.value" class="field-input">
                                                <option value="">Choose…</option>
                                                @foreach ($source['options'] ?? [] as $option)
                                                    <option value="{{ $option['key'] }}">{{ \Illuminate\Support\Str::limit($option['label'] ?? '', 60) }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            <input id="f{{ $i }}-val" wire:model="{{ $p }}.show_if.value" class="field-input" @if (($source['type'] ?? '') === 'number') type="number" step="any" @endif maxlength="{{ config('formkit.max_label_length') }}">
                                        @endif
                                        @error($p.'.show_if.value') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                                    </div>
                                @endif
                            @endif
                        </div>
                        @if ($source)
                            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">When hidden, the field is not required and any answer to it is not stored.</p>
                        @endif
                    </div>
                @endif
            </fieldset>
        @endforeach

        <div class="card">
            <p class="mb-2 text-sm font-medium" id="add-field-label">Add a field</p>
            <div class="flex flex-wrap gap-2" role="group" aria-labelledby="add-field-label">
                @foreach ($types as $type => $label)
                    <button type="button" class="btn-secondary" wire:click="addField('{{ $type }}')">{{ $label }}</button>
                @endforeach
            </div>
        </div>
    </section>

    <section class="card grid gap-3">
        <div>
            <label for="form-consent" class="block text-sm font-medium">Consent text shown next to the submit button (optional)</label>
            <textarea id="form-consent" wire:model="consent" rows="2" class="field-input" maxlength="1000"></textarea>
            @error('consent') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="form-submit" class="block text-sm font-medium">Submit button text</label>
            <input id="form-submit" wire:model="submitLabel" class="field-input" maxlength="40">
            @error('submit_label') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        </div>
    </section>

    <div class="flex flex-wrap items-center gap-3">
        <button type="submit" class="btn-primary">Save draft</button>
        @if ($dirty)
            <span class="text-sm text-amber-800 dark:text-amber-200">Unsaved changes</span>
        @endif
    </div>
</form>
