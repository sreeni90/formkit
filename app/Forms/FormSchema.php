<?php

namespace App\Forms;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A form schema is plain data: a list of fields with stable keys, plus the
 * consent and submit text. Drafts and published versions use the same shape.
 * Keys never change once created, so a renamed label still points at the same
 * stored answers, and every version keeps the wording its visitors saw.
 *
 *   ['fields' => [['key' => 'f_x1y2z3', 'type' => 'email', 'label' => 'Email',
 *     'help' => '', 'required' => true, 'min' => null, 'max' => null,
 *     'multiline' => false, 'options' => [['key' => 'o_a1b2c3', 'label' => 'Small']]]],
 *    'consent' => '', 'submit_label' => 'Send']
 */
class FormSchema
{
    public const TYPES = [
        'text' => 'Text',
        'email' => 'Email',
        'number' => 'Number',
        'single' => 'Single choice',
        'multiple' => 'Multiple choice',
        'dropdown' => 'Dropdown',
    ];

    public const CHOICE_TYPES = ['single', 'multiple', 'dropdown'];

    private const KEY_PATTERN = '/^[a-z][a-z0-9_]{2,47}$/';

    public static function empty(): array
    {
        return ['fields' => [], 'consent' => '', 'submit_label' => 'Send'];
    }

    public static function newKey(string $prefix = 'f'): string
    {
        return $prefix.'_'.Str::lower(Str::random(8));
    }

    /** A new field of the given type with sensible defaults. */
    public static function newField(string $type): array
    {
        abort_unless(isset(self::TYPES[$type]), 422);

        return [
            'key' => self::newKey(),
            'type' => $type,
            'label' => self::TYPES[$type],
            'help' => '',
            'required' => false,
            'min' => null,
            'max' => $type === 'text' ? config('formkit.default_text_length') : null,
            'multiline' => false,
            'options' => in_array($type, self::CHOICE_TYPES, true)
                ? [['key' => self::newKey('o'), 'label' => 'Option 1'], ['key' => self::newKey('o'), 'label' => 'Option 2']]
                : [],
        ];
    }

    /**
     * Validate an editor schema and return it in canonical form. Errors use
     * the editor's paths (fields.2.label), so they show next to the input.
     *
     * @throws ValidationException
     */
    public static function normalize(mixed $schema): array
    {
        $maxLabel = (int) config('formkit.max_label_length');
        $maxText = (int) config('formkit.max_text_length');

        $validator = Validator::make(is_array($schema) ? $schema : [], [
            'fields' => ['present', 'array', 'max:'.config('formkit.max_fields')],
            'fields.*' => ['array'],
            'fields.*.key' => ['required', 'string', 'regex:'.self::KEY_PATTERN],
            'fields.*.type' => ['required', 'string', 'in:'.implode(',', array_keys(self::TYPES))],
            'fields.*.label' => ['required', 'string', 'max:'.$maxLabel],
            'fields.*.help' => ['nullable', 'string', 'max:'.config('formkit.max_help_length')],
            'fields.*.required' => ['boolean'],
            'fields.*.multiline' => ['boolean'],
            'fields.*.min' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000'],
            'fields.*.max' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000'],
            'fields.*.options' => ['array', 'max:'.config('formkit.max_options')],
            'fields.*.options.*' => ['array'],
            'fields.*.options.*.key' => ['required', 'string', 'regex:'.self::KEY_PATTERN],
            'fields.*.options.*.label' => ['required', 'string', 'max:'.$maxLabel],
            'consent' => ['nullable', 'string', 'max:1000'],
            'submit_label' => ['nullable', 'string', 'max:40'],
        ], [
            'fields.*.label.required' => 'Give this field a label.',
            'fields.*.options.*.label.required' => 'Give this option a label.',
            'fields.*.key.regex' => 'This field ID is not valid.',
        ]);

        $validator->after(function ($validator) use ($schema, $maxText) {
            $seen = [];
            foreach ((array) ($schema['fields'] ?? []) as $i => $field) {
                if (! is_array($field)) {
                    continue;
                }
                $key = $field['key'] ?? null;
                if (is_string($key)) {
                    if (isset($seen[$key])) {
                        $validator->errors()->add("fields.$i.key", 'Two fields share the ID '.$key.'. Each field needs its own ID.');
                    }
                    $seen[$key] = true;
                }

                $type = $field['type'] ?? null;
                $min = $field['min'] ?? null;
                $max = $field['max'] ?? null;
                if (is_numeric($min) && is_numeric($max) && $min > $max) {
                    $validator->errors()->add("fields.$i.max", 'The maximum must be at least the minimum.');
                }
                if ($type === 'text' || $type === 'email') {
                    if ($min !== null && $min !== '' && (! ctype_digit((string) $min) || $min < 0)) {
                        $validator->errors()->add("fields.$i.min", 'Use a whole number of characters.');
                    }
                    if ($max !== null && $max !== '' && (! ctype_digit((string) $max) || $max < 1 || $max > $maxText)) {
                        $validator->errors()->add("fields.$i.max", "Use a whole number from 1 to $maxText.");
                    }
                }
                if (in_array($type, self::CHOICE_TYPES, true)) {
                    $options = (array) ($field['options'] ?? []);
                    if (count($options) < 1) {
                        $validator->errors()->add("fields.$i.options", 'Add at least one option.');
                    }
                    $optionKeys = [];
                    foreach ($options as $j => $option) {
                        $optionKey = is_array($option) ? ($option['key'] ?? null) : null;
                        if (is_string($optionKey) && isset($optionKeys[$optionKey])) {
                            $validator->errors()->add("fields.$i.options.$j.key", 'Two options share the same ID.');
                        }
                        $optionKeys[$optionKey] = true;
                    }
                }
            }
        });

        $validator->validate();

        $fields = [];
        foreach ($schema['fields'] as $field) {
            $type = $field['type'];
            $isChoice = in_array($type, self::CHOICE_TYPES, true);
            $usesBounds = in_array($type, ['text', 'email', 'number', 'multiple'], true);
            $fields[] = [
                'key' => $field['key'],
                'type' => $type,
                'label' => trim($field['label']),
                'help' => trim((string) ($field['help'] ?? '')),
                'required' => (bool) ($field['required'] ?? false),
                'min' => $usesBounds ? self::number($field['min'] ?? null) : null,
                'max' => $usesBounds
                    ? (self::number($field['max'] ?? null) ?? ($type === 'text' ? (int) config('formkit.default_text_length') : null))
                    : null,
                'multiline' => $type === 'text' && (bool) ($field['multiline'] ?? false),
                'options' => $isChoice
                    ? array_values(array_map(fn ($o) => ['key' => $o['key'], 'label' => trim($o['label'])], $field['options']))
                    : [],
            ];
        }

        return [
            'fields' => $fields,
            'consent' => trim((string) ($schema['consent'] ?? '')),
            'submit_label' => trim((string) ($schema['submit_label'] ?? '')) ?: 'Send',
        ];
    }

    private static function number(mixed $value): int|float|null
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return $value + 0;
    }

    /**
     * Validate answers against a published schema. Unknown keys are refused
     * rather than ignored, so a visitor never sends data the agency did not ask for.
     *
     * @return array<string, mixed> field key => normalized value (absent when empty)
     *
     * @throws ValidationException
     */
    public static function validateAnswers(array $schema, mixed $answers): array
    {
        $answers = is_array($answers) ? $answers : [];
        $fields = collect($schema['fields'])->keyBy('key');
        $errors = [];

        foreach (array_keys($answers) as $key) {
            if (! $fields->has($key)) {
                $errors['_form'][] = 'This form received an answer it does not ask for. Reload the form and try again.';
                break;
            }
        }

        $rules = [];
        $attributes = [];
        foreach ($fields as $key => $field) {
            $rules["answers.$key"] = self::rulesFor($field);
            $attributes["answers.$key"] = $field['label'];
            if ($field['type'] === 'multiple') {
                $rules["answers.$key.*"] = ['string', 'distinct', 'in:'.implode(',', array_column($field['options'], 'key'))];
                $attributes["answers.$key.*"] = $field['label'];
            }
        }

        $validator = Validator::make(['answers' => $answers], $rules, [
            'answers.*.required' => 'Please answer: :attribute',
            'answers.*.in' => 'Choose one of the listed options for :attribute.',
            'answers.*.*.in' => 'Choose only listed options for :attribute.',
        ], $attributes);

        if ($validator->fails() || $errors) {
            $messages = $errors;
            foreach ($validator->errors()->messages() as $path => $list) {
                // answers.f_key or answers.f_key.0 → f_key
                $key = explode('.', $path)[1] ?? '_form';
                $messages[$key] = array_merge($messages[$key] ?? [], $list);
            }
            throw ValidationException::withMessages($messages);
        }

        $clean = [];
        foreach ($fields as $key => $field) {
            $value = $answers[$key] ?? null;
            $value = match ($field['type']) {
                'number' => ($value === null || $value === '') ? null : $value + 0,
                'multiple' => array_values(array_filter((array) $value, fn ($v) => $v !== '' && $v !== null)) ?: null,
                default => ($value === null || $value === '') ? null : (string) $value,
            };
            if ($value !== null) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private static function rulesFor(array $field): array
    {
        $rules = [$field['required'] ? 'required' : 'nullable'];
        $min = $field['min'];
        $max = $field['max'];

        switch ($field['type']) {
            case 'text':
                $rules[] = 'string';
                $min !== null && $rules[] = 'min:'.(int) $min;
                $rules[] = 'max:'.(int) ($max ?? config('formkit.default_text_length'));
                break;
            case 'email':
                array_push($rules, 'string', 'email:rfc', 'max:'.(int) min($max ?? 254, 254));
                $min !== null && $rules[] = 'min:'.(int) $min;
                break;
            case 'number':
                $rules[] = 'numeric';
                $rules[] = 'min:'.($min ?? -1000000000);
                $rules[] = 'max:'.($max ?? 1000000000);
                break;
            case 'single':
            case 'dropdown':
                $rules[] = 'string';
                $rules[] = 'in:'.implode(',', array_column($field['options'], 'key'));
                break;
            case 'multiple':
                $rules[] = 'array';
                $min !== null && $min > 0 && $rules[] = 'min:'.(int) $min;
                $max !== null && $rules[] = 'max:'.(int) $max;
                break;
        }

        return $rules;
    }

    /** A stored value as text, using the option labels of the schema it was answered against. */
    public static function display(array $field, mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (in_array($field['type'], self::CHOICE_TYPES, true)) {
            $labels = array_column($field['options'], 'label', 'key');

            return implode('; ', array_map(fn ($key) => $labels[$key] ?? $key, (array) $value));
        }

        return is_scalar($value) ? (string) $value : json_encode($value);
    }
}
