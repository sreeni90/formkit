<?php

namespace Tests\Feature\Forms;

use App\Forms\FormSchema;
use App\Livewire\Forms\Editor;
use App\Models\Submission;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.2.0: a field shown only when an earlier answer matches, enforced on the server. */
class ConditionalFieldsTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Budget → (large only) required deadline → (deadline answered) notes. */
    private function conditionalSchema(): array
    {
        $schema = $this->quoteSchema();
        $schema['fields'][] = ['key' => 'f_deadline', 'type' => 'text', 'label' => 'Deadline', 'required' => true,
            'show_if' => ['field' => 'f_budget', 'operator' => 'is', 'value' => 'o_large']];
        $schema['fields'][] = ['key' => 'f_why', 'type' => 'text', 'label' => 'Why that date', 'required' => true,
            'show_if' => ['field' => 'f_deadline', 'operator' => 'answered']];

        return $schema;
    }

    private function storedKeys(): array
    {
        return Submission::query()->latest('id')->firstOrFail()->values()->pluck('field_key')->sort()->values()->all();
    }

    public function test_conditions_keep_their_shape_and_old_schemas_do_not_change(): void
    {
        $schema = FormSchema::normalize($this->conditionalSchema());

        $this->assertSame(['field' => 'f_budget', 'operator' => 'is', 'value' => 'o_large'], $schema['fields'][3]['show_if']);
        $this->assertSame(['field' => 'f_deadline', 'operator' => 'answered', 'value' => null], $schema['fields'][4]['show_if']);
        $this->assertArrayNotHasKey('show_if', $schema['fields'][0]);
        $this->assertArrayNotHasKey('accept', $schema['fields'][0]);

        // An empty choice in the builder means "always shown".
        $plain = $this->quoteSchema();
        $plain['fields'][1]['show_if'] = ['field' => '', 'operator' => 'is', 'value' => ''];
        $this->assertArrayNotHasKey('show_if', FormSchema::normalize($plain)['fields'][1]);
    }

    public function test_conditions_may_only_use_earlier_fields_and_real_options(): void
    {
        $cases = [
            'fields.0.show_if.field' => fn ($s) => [$s['fields'][0]['show_if'] = ['field' => 'f_budget', 'operator' => 'is', 'value' => 'o_small'], $s][1],
            'fields.1.show_if.field' => fn ($s) => [$s['fields'][1]['show_if'] = ['field' => 'f_budget', 'operator' => 'answered'], $s][1],
            'fields.2.show_if.value' => fn ($s) => [$s['fields'][2]['show_if'] = ['field' => 'f_budget', 'operator' => 'is', 'value' => 'o_missing'], $s][1],
            'fields.2.show_if.operator' => fn ($s) => [$s['fields'][2]['show_if'] = ['field' => 'f_budget', 'operator' => 'greater', 'value' => 'o_small'], $s][1],
            'fields.2.show_if.value ' => fn ($s) => [$s['fields'][2]['show_if'] = ['field' => 'f_email', 'operator' => 'is', 'value' => ''], $s][1],
        ];

        foreach ($cases as $path => $change) {
            try {
                FormSchema::normalize($change($this->quoteSchema()));
                $this->fail("Accepted an invalid condition ($path).");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey(trim($path), $e->errors(), $path);
            }
        }

        $withFile = $this->quoteSchema();
        array_unshift($withFile['fields'], ['key' => 'f_cv', 'type' => 'file', 'label' => 'CV', 'accept' => ['pdf']]);
        $withFile['fields'][1]['show_if'] = ['field' => 'f_cv', 'operator' => 'answered'];
        try {
            FormSchema::normalize($withFile);
            $this->fail('A condition on a file field was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fields.1.show_if.field', $e->errors());
        }
    }

    public function test_visibility_follows_answers_in_order_and_hides_dependants_of_hidden_fields(): void
    {
        $schema = FormSchema::normalize($this->conditionalSchema());

        $small = FormSchema::visibility($schema, ['f_budget' => 'o_small', 'f_deadline' => 'June']);
        $this->assertFalse($small['f_deadline']);
        $this->assertFalse($small['f_why'], 'A field that depends on a hidden field is hidden too.');

        $large = FormSchema::visibility($schema, ['f_budget' => 'o_large', 'f_deadline' => 'June']);
        $this->assertTrue($large['f_deadline']);
        $this->assertTrue($large['f_why']);

        $this->assertFalse(FormSchema::visibility($schema, ['f_budget' => 'o_large'])['f_why']);
    }

    public function test_operators_compare_choices_numbers_and_text(): void
    {
        $choice = ['key' => 'f_c', 'type' => 'multiple', 'options' => [['key' => 'o_a'], ['key' => 'o_b']]];
        $this->assertTrue(FormSchema::matches($choice, ['o_a', 'o_b'], ['operator' => 'is', 'value' => 'o_b']));
        $this->assertFalse(FormSchema::matches($choice, ['o_a', 'o_b'], ['operator' => 'is_not', 'value' => 'o_b']));
        $this->assertTrue(FormSchema::matches($choice, [], ['operator' => 'not_answered', 'value' => null]));

        $number = ['key' => 'f_n', 'type' => 'number'];
        $this->assertTrue(FormSchema::matches($number, '10.0', ['operator' => 'is', 'value' => '10']));
        $this->assertFalse(FormSchema::matches($number, 'ten', ['operator' => 'is', 'value' => '10']));

        $text = ['key' => 'f_t', 'type' => 'text'];
        $this->assertTrue(FormSchema::matches($text, '  Yes ', ['operator' => 'is', 'value' => 'yes']));
        $this->assertTrue(FormSchema::matches($text, '', ['operator' => 'is_not', 'value' => 'yes']));
        $this->assertFalse(FormSchema::matches($text, '   ', ['operator' => 'answered', 'value' => null]));
    }

    public function test_a_hidden_required_field_is_not_required_and_its_answer_is_not_stored(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->conditionalSchema());

        // A browser without the script sends every field; the server drops hidden ones.
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers() + ['f_deadline' => 'Next June', 'f_why' => 'Launch'])
            ->assertCreated();

        $this->assertSame(['f_brief', 'f_budget', 'f_email'], $this->storedKeys());
    }

    public function test_a_shown_required_field_is_enforced_on_the_server(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->conditionalSchema());
        $answers = ['f_budget' => 'o_large'] + $this->validAnswers();

        $this->sendAnswers($form, $this->openForm($form), $answers)
            ->assertStatus(422)->assertSee('Please answer: Deadline');
        $this->assertSame(0, Submission::query()->count());

        $this->sendAnswers($form, $this->openForm($form), $answers + ['f_deadline' => 'June'])
            ->assertStatus(422)->assertSee('Please answer: Why that date');

        $this->sendAnswers($form, $this->openForm($form), $answers + ['f_deadline' => 'June', 'f_why' => 'Launch'])
            ->assertCreated();
        $this->assertSame(['f_brief', 'f_budget', 'f_deadline', 'f_email', 'f_why'], $this->storedKeys());
    }

    public function test_the_public_form_carries_conditions_for_the_script_and_a_note_without_it(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->conditionalSchema());

        $this->get(route('public-forms.show', $form->slug))->assertOk()
            ->assertSee('data-show-if=', false)
            ->assertSee('data-start-hidden', false)
            ->assertSee('Only needed if “Budget” is “$5k or more”.')
            ->assertSee("document.documentElement.classList.add('js')", false);
    }

    public function test_after_an_error_the_page_starts_with_the_fields_the_answers_show(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->conditionalSchema());

        $html = $this->sendAnswers($form, $this->openForm($form), ['f_budget' => 'o_large', 'f_email' => 'bad'])
            ->assertStatus(422)->getContent();

        $this->assertMatchesRegularExpression('/data-field="f_deadline"[^>]*data-show-if/s', $html);
        $this->assertDoesNotMatchRegularExpression('/data-field="f_deadline"[^>]*data-start-hidden/s', $html);
    }

    public function test_preview_applies_the_same_rules(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->draftForm($workspace, $this->conditionalSchema());

        $this->actingAs($workspace->owner)
            ->post(route('forms.preview', [$workspace->slug, $form->id]), ['answers' => $this->validAnswers()])
            ->assertOk()->assertSee('These answers pass every rule.');
    }

    public function test_the_builder_sets_a_condition_and_clears_it_when_its_field_is_removed(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->draftForm($workspace);
        $this->actingAs($workspace->owner);

        $editor = Livewire::test(Editor::class, ['workspaceId' => $workspace->id, 'formId' => $form->id])
            ->set('fields.2.show_if.field', 'f_budget')
            ->assertSet('fields.2.show_if.operator', 'is')
            ->set('fields.2.show_if.value', 'o_large')
            ->call('save')
            ->assertHasNoErrors();

        // MySQL stores JSON objects with their keys reordered, so compare without order.
        $this->assertEquals(['field' => 'f_budget', 'operator' => 'is', 'value' => 'o_large'], $form->fresh()->draft()['fields'][2]['show_if']);

        // Moving the field above its source is caught on save.
        $editor->call('moveUp', 2)->call('moveUp', 1)->call('save')->assertHasErrors('fields.0.show_if.field');

        $editor->call('moveDown', 0)->call('moveDown', 1)->call('removeField', 1)->call('save')->assertHasNoErrors();
        $this->assertArrayNotHasKey('show_if', $form->fresh()->draft()['fields'][1]);
    }

    public function test_responses_from_a_form_with_conditions_show_hidden_fields_as_empty(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->conditionalSchema());
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();
        $submission = Submission::query()->firstOrFail();

        $this->actingAs($workspace->owner)
            ->get(route('responses.show', [$workspace->slug, $submission->id]))
            ->assertOk()->assertSee('Deadline')->assertSee('hidden by a condition');
    }
}
