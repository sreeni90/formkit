<?php

namespace App\Livewire\Forms;

use App\Actions\Forms\SaveDraft;
use App\Forms\FormSchema;
use App\Livewire\Concerns\BelongsToWorkspace;
use App\Models\Form;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The form builder. Field keys are created here once and never change, so a
 * renamed label still points at the same answers in every version.
 */
class Editor extends Component
{
    use AuthorizesRequests, BelongsToWorkspace;

    #[Locked]
    public int $formId;

    public string $title = '';

    public array $fields = [];

    public string $consent = '';

    public string $submitLabel = 'Send';

    public ?string $status = null;

    public bool $dirty = false;

    public function mount(int $workspaceId, int $formId): void
    {
        $this->workspaceId = $workspaceId;
        $this->formId = $formId;
        $form = $this->form();

        $draft = $form->draft();
        $this->title = $form->title;
        $this->fields = $draft['fields'];
        $this->consent = (string) ($draft['consent'] ?? '');
        $this->submitLabel = (string) ($draft['submit_label'] ?? 'Send');
    }

    protected function form(): Form
    {
        $form = $this->workspace()->forms()->whereKey($this->formId)->firstOrFail();
        $this->authorize('editDraft', $form);

        return $form;
    }

    public function updated(): void
    {
        $this->dirty = true;
        $this->status = null;
    }

    public function addField(string $type): void
    {
        $this->form();
        abort_unless(isset(FormSchema::TYPES[$type]), 422);
        abort_if(count($this->fields) >= (int) config('formkit.max_fields'), 422);

        $this->fields[] = FormSchema::newField($type);
        $this->updated();
    }

    public function moveUp(int $index): void
    {
        $this->swap($index, $index - 1);
    }

    public function moveDown(int $index): void
    {
        $this->swap($index, $index + 1);
    }

    private function swap(int $a, int $b): void
    {
        $this->form();
        if (! isset($this->fields[$a], $this->fields[$b])) {
            return;
        }
        [$this->fields[$a], $this->fields[$b]] = [$this->fields[$b], $this->fields[$a]];
        $this->resetErrorBag();
        $this->updated();
    }

    public function removeField(int $index): void
    {
        $this->form();
        unset($this->fields[$index]);
        $this->fields = array_values($this->fields);
        $this->resetErrorBag();
        $this->updated();
    }

    public function addOption(int $index): void
    {
        $this->form();
        if (! isset($this->fields[$index]) || ! in_array($this->fields[$index]['type'] ?? null, FormSchema::CHOICE_TYPES, true)) {
            return;
        }
        $options = $this->fields[$index]['options'] ?? [];
        abort_if(count($options) >= (int) config('formkit.max_options'), 422);
        $options[] = ['key' => FormSchema::newKey('o'), 'label' => 'Option '.(count($options) + 1)];
        $this->fields[$index]['options'] = $options;
        $this->updated();
    }

    public function removeOption(int $index, int $option): void
    {
        $this->form();
        if (! isset($this->fields[$index]['options'][$option])) {
            return;
        }
        unset($this->fields[$index]['options'][$option]);
        $this->fields[$index]['options'] = array_values($this->fields[$index]['options']);
        $this->resetErrorBag();
        $this->updated();
    }

    public function save(SaveDraft $save): void
    {
        $form = $this->form();
        $this->validate(['title' => ['required', 'string', 'max:200']]);

        $save->handle(auth()->user(), $form, [
            'fields' => $this->fields,
            'consent' => $this->consent,
            'submit_label' => $this->submitLabel,
        ], trim($this->title));

        $draft = $form->fresh()->draft();
        $this->fields = $draft['fields'];
        $this->dirty = false;
        $this->status = 'Draft saved. Visitors keep seeing the published version until a manager publishes.';
    }

    public function render()
    {
        return view('livewire.forms.editor', ['types' => FormSchema::TYPES]);
    }
}
