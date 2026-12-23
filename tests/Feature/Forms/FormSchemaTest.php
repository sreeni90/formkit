<?php

namespace Tests\Feature\Forms;

use App\Forms\FormSchema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FormSchemaTest extends TestCase
{
    use BuildsForms;

    public function test_every_field_type_normalizes(): void
    {
        $fields = array_map(fn ($type) => FormSchema::newField($type), array_keys(FormSchema::TYPES));
        $schema = FormSchema::normalize(['fields' => $fields]);

        $this->assertSame(['text', 'email', 'number', 'single', 'multiple', 'dropdown', 'file'], array_column($schema['fields'], 'type'));
        $this->assertCount(2, $schema['fields'][3]['options']);
        $this->assertSame('Send', $schema['submit_label']);
    }

    public function test_duplicate_field_ids_are_rejected(): void
    {
        $schema = $this->quoteSchema();
        $schema['fields'][2]['key'] = 'f_email';

        try {
            FormSchema::normalize($schema);
            $this->fail('Duplicate keys were accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fields.2.key', $e->errors());
        }
    }

    public function test_bad_schemas_are_rejected_with_editor_paths(): void
    {
        $cases = [
            'fields.0.type' => ['fields' => [['key' => 'f_x', 'type' => 'payment', 'label' => 'Pay']]],
            'fields.0.accept' => ['fields' => [['key' => 'f_x', 'type' => 'file', 'label' => 'Upload', 'accept' => []]]],
            'fields.0.label' => ['fields' => [['key' => 'f_x', 'type' => 'text', 'label' => '']]],
            'fields.0.options' => ['fields' => [['key' => 'f_x', 'type' => 'dropdown', 'label' => 'Size', 'options' => []]]],
            'fields.0.max' => ['fields' => [['key' => 'f_x', 'type' => 'number', 'label' => 'Seats', 'min' => 10, 'max' => 2]]],
            'fields.0.key' => ['fields' => [['key' => 'Bad Key!', 'type' => 'text', 'label' => 'Name']]],
        ];

        foreach ($cases as $path => $schema) {
            try {
                FormSchema::normalize($schema);
                $this->fail("Accepted an invalid schema ($path).");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($path, $e->errors(), $path);
            }
        }
    }

    public function test_answers_are_checked_against_the_schema(): void
    {
        $schema = FormSchema::normalize([
            'fields' => [
                ['key' => 'f_name', 'type' => 'text', 'label' => 'Name', 'required' => true, 'min' => 2, 'max' => 10],
                ['key' => 'f_email', 'type' => 'email', 'label' => 'Email'],
                ['key' => 'f_seats', 'type' => 'number', 'label' => 'Seats', 'min' => 1, 'max' => 20],
                ['key' => 'f_tier', 'type' => 'dropdown', 'label' => 'Tier', 'options' => [['key' => 'o_a', 'label' => 'A']]],
                ['key' => 'f_tags', 'type' => 'multiple', 'label' => 'Tags', 'max' => 1, 'options' => [['key' => 'o_x', 'label' => 'X'], ['key' => 'o_y', 'label' => 'Y']]],
            ],
        ]);

        try {
            FormSchema::validateAnswers($schema, ['f_name' => 'A', 'f_email' => 'not-an-email', 'f_seats' => '99', 'f_tier' => 'o_zzz', 'f_tags' => ['o_x', 'o_y']]);
            $this->fail('Invalid answers passed.');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['f_name', 'f_email', 'f_seats', 'f_tier', 'f_tags'], array_keys($e->errors()));
        }

        $clean = FormSchema::validateAnswers($schema, ['f_name' => 'Ada', 'f_seats' => '3', 'f_tags' => ['o_y'], 'f_email' => '']);
        $this->assertSame(['f_name' => 'Ada', 'f_seats' => 3, 'f_tags' => ['o_y']], $clean);
    }

    public function test_unknown_answer_keys_are_refused(): void
    {
        $schema = FormSchema::normalize($this->quoteSchema());

        try {
            FormSchema::validateAnswers($schema, $this->validAnswers() + ['is_admin' => '1']);
            $this->fail('An unknown key was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('_form', $e->errors());
        }
    }

    public function test_choice_values_display_with_the_labels_of_their_version(): void
    {
        $field = ['type' => 'multiple', 'options' => [['key' => 'o_a', 'label' => 'Alpha'], ['key' => 'o_b', 'label' => 'Beta']]];

        $this->assertSame('Alpha; Beta', FormSchema::display($field, ['o_a', 'o_b']));
        $this->assertSame('', FormSchema::display($field, null));
    }
}
