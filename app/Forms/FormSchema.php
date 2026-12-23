<?php

namespace App\Forms;

use Illuminate\Http\UploadedFile;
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
 *
 * Optional keys, present only when used, so schemas from 0.1.0 keep their shape:
 *   'show_if' => ['field' => 'f_x1y2z3', 'operator' => 'is', 'value' => 'o_a1b2c3']
 *       The field is shown (and validated) only while an earlier field's answer matches.
 *   'accept' => ['pdf', 'image'], 'max_mb' => 5
 *       File fields: the kinds of file accepted and the largest size in megabytes.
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
        'file' => 'File upload',
    ];

    public const CHOICE_TYPES = ['single', 'multiple', 'dropdown'];

    /** Condition operators, with the words the builder and the public form use. */
    public const OPERATORS = [
        'is' => 'is',
        'is_not' => 'is not',
        'answered' => 'is answered',
        'not_answered' => 'is not answered',
    ];

    private const VALUE_OPERATORS = ['is', 'is_not'];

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

        if ($type === 'file') {
            return [
                'key' => self::newKey(),
                'type' => 'file',
                'label' => 'File',
                'help' => '',
                'required' => false,
                'min' => null,
                'max' => null,
                'multiline' => false,
                'options' => [],
                'accept' => ['pdf', 'image'],
                'max_mb' => (int) config('formkit.uploads.default_megabytes'),
            ];
        }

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
            'fields.*.show_if' => ['nullable', 'array'],
            'fields.*.show_if.field' => ['nullable', 'string', 'max:48'],
            'fields.*.show_if.operator' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::OPERATORS))],
            'fields.*.show_if.value' => ['nullable', 'max:'.$maxLabel],
            'fields.*.accept' => ['nullable', 'array'],
            'fields.*.accept.*' => ['string', 'in:'.implode(',', array_keys(self::fileKinds()))],
            'fields.*.max_mb' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('formkit.uploads.max_megabytes')],
            'consent' => ['nullable', 'string', 'max:1000'],
            'submit_label' => ['nullable', 'string', 'max:40'],
        ], [
            'fields.*.max_mb.max' => 'Use at most '.(int) config('formkit.uploads.max_megabytes').' MB.',
            'fields.*.max_mb.min' => 'Use at least 1 MB.',
            'fields.*.show_if.operator.in' => 'Choose how the answer is compared.',
            'fields.*.label.required' => 'Give this field a label.',
            'fields.*.options.*.label.required' => 'Give this option a label.',
            'fields.*.key.regex' => 'This field ID is not valid.',
        ]);

        $validator->after(function ($validator) use ($schema, $maxText) {
            $seen = [];
            $earlier = [];
            $fileFields = 0;
            foreach ((array) ($schema['fields'] ?? []) as $i => $field) {
                if (! is_array($field)) {
                    continue;
                }
                self::checkCondition($validator, $i, $field, $earlier);
                if (($field['type'] ?? null) === 'file') {
                    $fileFields++;
                    if ($fileFields > (int) config('formkit.uploads.max_file_fields')) {
                        $validator->errors()->add("fields.$i.type", 'A form can have at most '.config('formkit.uploads.max_file_fields').' file fields.');
                    }
                    if (! array_filter((array) ($field['accept'] ?? []))) {
                        $validator->errors()->add("fields.$i.accept", 'Choose at least one kind of file.');
                    }
                }
                if (is_string($field['key'] ?? null)) {
                    $earlier[$field['key']] = $field;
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
            $fields[] = self::withOptionalKeys($field, [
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
            ]);
        }

        return [
            'fields' => $fields,
            'consent' => trim((string) ($schema['consent'] ?? '')),
            'submit_label' => trim((string) ($schema['submit_label'] ?? '')) ?: 'Send',
        ];
    }

    /** The file kinds a form can accept, from config. */
    public static function fileKinds(): array
    {
        return (array) config('formkit.uploads.kinds');
    }

    /** Extension => allowed content types for a file field. */
    public static function acceptedTypes(array $field): array
    {
        $types = [];
        foreach ((array) ($field['accept'] ?? []) as $kind) {
            $types += (array) (self::fileKinds()[$kind]['types'] ?? []);
        }

        return $types;
    }

    /** Adds show_if, accept and max_mb only when they apply. */
    private static function withOptionalKeys(array $input, array $field): array
    {
        $condition = self::cleanCondition($input['show_if'] ?? null);
        if ($condition) {
            $field['show_if'] = $condition;
        }
        if ($field['type'] === 'file') {
            $kinds = array_keys(self::fileKinds());
            $field['accept'] = array_values(array_filter($kinds, fn ($k) => in_array($k, (array) ($input['accept'] ?? []), true)));
            $field['max_mb'] = (int) ($input['max_mb'] ?? config('formkit.uploads.default_megabytes'));
        }

        return $field;
    }

    /** A condition in canonical form, or null when the builder left it empty. */
    private static function cleanCondition(mixed $condition): ?array
    {
        if (! is_array($condition) || ! is_string($condition['field'] ?? null) || $condition['field'] === '') {
            return null;
        }
        $operator = $condition['operator'] ?? 'is';
        $value = in_array($operator, self::VALUE_OPERATORS, true) ? trim((string) ($condition['value'] ?? '')) : null;

        return ['field' => $condition['field'], 'operator' => $operator, 'value' => $value];
    }

    /** A condition may only use an earlier, non-file field, and must compare with a real option. */
    private static function checkCondition($validator, int $i, array $field, array $earlier): void
    {
        $condition = self::cleanCondition($field['show_if'] ?? null);
        if ($condition === null) {
            return;
        }
        $path = "fields.$i.show_if";
        $source = $earlier[$condition['field']] ?? null;
        if ($condition['field'] === ($field['key'] ?? null)) {
            $validator->errors()->add("$path.field", 'A field cannot depend on its own answer.');

            return;
        }
        if ($source === null) {
            $validator->errors()->add("$path.field", 'This condition uses a field that is no longer above it. Choose a field higher up the form.');

            return;
        }
        if (($source['type'] ?? null) === 'file') {
            $validator->errors()->add("$path.field", 'A condition cannot depend on a file upload.');

            return;
        }
        if (! isset(self::OPERATORS[$condition['operator']])) {
            return; // reported by the rules above
        }
        if (in_array($condition['operator'], self::VALUE_OPERATORS, true)) {
            if ($condition['value'] === '') {
                $validator->errors()->add("$path.value", 'Choose the answer to compare with.');
            } elseif (in_array($source['type'] ?? null, self::CHOICE_TYPES, true)
                && ! in_array($condition['value'], array_column((array) ($source['options'] ?? []), 'key'), true)) {
                $validator->errors()->add("$path.value", 'Choose one of the options of the field above.');
            } elseif (($source['type'] ?? null) === 'number' && ! is_numeric($condition['value'])) {
                $validator->errors()->add("$path.value", 'Enter a number to compare with.');
            }
        }
    }

    /**
     * Which fields are shown for these answers. Fields are checked in order;
     * a field whose condition uses a hidden field is hidden too.
     *
     * @return array<string, bool> field key => visible
     */
    public static function visibility(array $schema, array $answers): array
    {
        $visible = [];
        $fields = collect($schema['fields'])->keyBy('key');
        foreach ($schema['fields'] as $field) {
            $condition = $field['show_if'] ?? null;
            if (! $condition) {
                $visible[$field['key']] = true;

                continue;
            }
            $source = $fields->get($condition['field']);
            $visible[$field['key']] = $source !== null
                && ($visible[$source['key']] ?? false)
                && self::matches($source, $answers[$source['key']] ?? null, $condition);
        }

        return $visible;
    }

    /** Whether a raw answer meets a condition. Text is compared without case or outer spaces. */
    public static function matches(array $source, mixed $raw, array $condition): bool
    {
        $values = array_values(array_filter(
            array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', is_array($raw) ? $raw : [$raw]),
            fn ($v) => $v !== '',
        ));
        $answered = $values !== [];

        return match ($condition['operator']) {
            'answered' => $answered,
            'not_answered' => ! $answered,
            'is' => $answered && self::equalsAny($source, $values, (string) $condition['value']),
            'is_not' => ! ($answered && self::equalsAny($source, $values, (string) $condition['value'])),
            default => false,
        };
    }

    private static function equalsAny(array $source, array $values, string $expected): bool
    {
        foreach ($values as $value) {
            $equal = match ($source['type']) {
                'number' => is_numeric($value) && is_numeric($expected) && (float) $value === (float) $expected,
                'single', 'multiple', 'dropdown' => $value === $expected,
                default => mb_strtolower($value) === mb_strtolower(trim($expected)),
            };
            if ($equal) {
                return true;
            }
        }

        return false;
    }

    /** A plain sentence for a condition, using the labels of the schema it belongs to. */
    public static function describeCondition(array $schema, array $field): ?string
    {
        $condition = $field['show_if'] ?? null;
        if (! $condition) {
            return null;
        }
        $source = collect($schema['fields'])->firstWhere('key', $condition['field']);
        if (! $source) {
            return null;
        }
        $text = '“'.$source['label'].'” '.self::OPERATORS[$condition['operator']];
        if (in_array($condition['operator'], self::VALUE_OPERATORS, true)) {
            $value = $condition['value'];
            if (in_array($source['type'], self::CHOICE_TYPES, true)) {
                $value = array_column($source['options'], 'label', 'key')[$value] ?? $value;
            }
            $text .= ' “'.$value.'”';
        }

        return $text;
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
     * Fields hidden by a condition are neither required nor stored, whatever the
     * browser sent. File fields read from $files (field key => UploadedFile).
     *
     * @return array<string, mixed> field key => normalized value (absent when empty);
     *                              file fields hold the UploadedFile
     *
     * @throws ValidationException
     */
    public static function validateAnswers(array $schema, mixed $answers, array $files = []): array
    {
        $answers = is_array($answers) ? $answers : [];
        $fields = collect($schema['fields'])->keyBy('key');
        $errors = [];

        foreach (array_merge(array_keys($answers), array_keys($files)) as $key) {
            if (! $fields->has($key) || (array_key_exists($key, $files) && $fields[$key]['type'] !== 'file')) {
                $errors['_form'][] = 'This form received an answer it does not ask for. Reload the form and try again.';
                break;
            }
        }

        $visible = self::visibility($schema, $answers);
        $data = [];
        $rules = [];
        $attributes = [];
        foreach ($fields as $key => $field) {
            if (! ($visible[$key] ?? true)) {
                continue;
            }
            $data[$key] = $field['type'] === 'file' ? ($files[$key] ?? null) : ($answers[$key] ?? null);
            $rules["answers.$key"] = self::rulesFor($field);
            $attributes["answers.$key"] = $field['label'];
            if ($field['type'] === 'multiple') {
                $rules["answers.$key.*"] = ['string', 'distinct', 'in:'.implode(',', array_column($field['options'], 'key'))];
                $attributes["answers.$key.*"] = $field['label'];
            }
        }

        $validator = Validator::make(['answers' => $data], $rules, [
            'answers.*.required' => 'Please answer: :attribute',
            'answers.*.in' => 'Choose one of the listed options for :attribute.',
            'answers.*.*.in' => 'Choose only listed options for :attribute.',
            'answers.*.file' => 'The file for :attribute did not arrive. Choose it again.',
            'answers.*.uploaded' => 'The file for :attribute did not arrive. It may be larger than this server accepts.',
        ], $attributes);

        $validator->after(function ($validator) use ($fields, $data) {
            foreach ($fields as $key => $field) {
                if ($field['type'] === 'file' && ($data[$key] ?? null) instanceof UploadedFile && $data[$key]->isValid()
                    && ($problem = UploadCheck::problem($field, $data[$key]))) {
                    $validator->errors()->add("answers.$key", $problem);
                }
            }
        });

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
            if (! ($visible[$key] ?? true)) {
                continue;
            }
            $value = $data[$key] ?? null;
            $value = match ($field['type']) {
                'number' => ($value === null || $value === '') ? null : $value + 0,
                'multiple' => array_values(array_filter((array) $value, fn ($v) => $v !== '' && $v !== null)) ?: null,
                'file' => $value instanceof UploadedFile ? $value : null,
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
            case 'file':
                $rules[] = 'file';
                $rules[] = 'max:'.(1024 * (int) ($field['max_mb'] ?? config('formkit.uploads.default_megabytes')));
                $rules[] = 'extensions:'.implode(',', array_keys(self::acceptedTypes($field)));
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

        if ($field['type'] === 'file') {
            return is_array($value) ? ($value['name'] ?? '').' ('.self::size((int) ($value['size'] ?? 0)).')' : '';
        }

        if (in_array($field['type'], self::CHOICE_TYPES, true)) {
            $labels = array_column($field['options'], 'label', 'key');

            return implode('; ', array_map(fn ($key) => $labels[$key] ?? $key, (array) $value));
        }

        return is_scalar($value) ? (string) $value : json_encode($value);
    }

    /** Bytes as a short size for people: 820 KB, 2.4 MB. */
    public static function size(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 KB';
        }
        if ($bytes < 1024 * 1024) {
            return max(1, (int) ceil($bytes / 1024)).' KB';
        }

        return round($bytes / 1024 / 1024, 1).' MB';
    }
}
