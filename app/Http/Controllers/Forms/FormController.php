<?php

namespace App\Http\Controllers\Forms;

use App\Actions\Forms\ChangeFormState;
use App\Actions\Forms\CreateForm;
use App\Actions\Forms\PublishForm;
use App\Actions\Forms\SaveDraft;
use App\Actions\Forms\UpdateFormSettings;
use App\Forms\FormSchema;
use App\Forms\FormUploads;
use App\Forms\Recipients;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Form;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FormController extends Controller
{
    use Concerns;

    public function index(CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('viewAny', [Form::class, $workspace]);

        $forms = $workspace->forms()->with('activeVersion')->withCount('submissions')->orderByDesc('updated_at')->get();

        return view('forms.index', ['workspace' => $workspace, 'role' => $current->role, 'forms' => $forms]);
    }

    public function store(Request $request, CurrentWorkspace $current, CreateForm $create): RedirectResponse
    {
        $this->authorize('create', [Form::class, $current->workspace]);
        $data = $request->validate(['title' => ['required', 'string', 'max:200']]);

        $form = $create->handle($request->user(), $current->workspace, trim($data['title']));

        return redirect()->route('forms.edit', [$current->workspace->slug, $form->id])->with('status', 'Form created. Add your first field.')->setStatusCode(303);
    }

    public function edit(CurrentWorkspace $current, string $form): View
    {
        $record = $this->formIn($current, $form);
        $this->authorize('editDraft', $record);

        return view('forms.edit', ['workspace' => $current->workspace, 'form' => $record]);
    }

    /** Save the editor schema from JSON. The Livewire editor uses the same action. */
    public function draft(Request $request, CurrentWorkspace $current, SaveDraft $save, string $form): JsonResponse
    {
        $record = $this->formIn($current, $form);
        $this->authorize('editDraft', $record);

        $save->handle($request->user(), $record, $request->input('schema'));

        return response()->json(['saved' => true, 'fields' => count($record->draft()['fields'])]);
    }

    public function show(CurrentWorkspace $current, string $form): View
    {
        $record = $this->formIn($current, $form);
        $this->authorize('view', $record);

        $draftChanged = $record->activeVersion && $record->activeVersion->schema_json != $record->draft();

        return view('forms.show', [
            'workspace' => $current->workspace,
            'role' => $current->role,
            'form' => $record,
            'versions' => $record->versions()->withCount('submissions')->orderByDesc('version_no')->get(),
            'draftChanged' => $draftChanged || ! $record->activeVersion,
            'hostedUrl' => route('public-forms.show', $record->slug),
        ]);
    }

    public function publish(Request $request, CurrentWorkspace $current, PublishForm $publish, string $form): RedirectResponse
    {
        $record = $this->formIn($current, $form);
        $this->authorize('publish', $record);

        $version = $publish->handle($request->user(), $record);

        return redirect()->route('forms.show', [$current->workspace->slug, $record->id])
            ->with('status', 'Version '.$version->version_no.' is live.')->setStatusCode(303);
    }

    public function close(Request $request, CurrentWorkspace $current, ChangeFormState $change, string $form): RedirectResponse
    {
        $record = $this->formIn($current, $form);
        $this->authorize('manage', $record);
        $change->close($request->user(), $record);

        return back()->with('status', 'The form is closed. Visitors see a closed notice.')->setStatusCode(303);
    }

    public function reopen(Request $request, CurrentWorkspace $current, ChangeFormState $change, string $form): RedirectResponse
    {
        $record = $this->formIn($current, $form);
        $this->authorize('manage', $record);
        $change->reopen($request->user(), $record);

        return back()->with('status', 'The form is live again on its latest published version.')->setStatusCode(303);
    }

    public function settings(CurrentWorkspace $current, string $form): View
    {
        $record = $this->formIn($current, $form);
        $this->authorize('manage', $record);

        return view('forms.settings', [
            'workspace' => $current->workspace,
            'form' => $record,
            'recipients' => Recipients::for($current->workspace),
            'retentionChoices' => config('formkit.retention_choices'),
            'filesUsed' => FormUploads::usedBytes($current->workspace),
            'filesQuota' => FormUploads::quotaBytes(),
        ]);
    }

    public function updateSettings(Request $request, CurrentWorkspace $current, UpdateFormSettings $update, string $form): RedirectResponse
    {
        $record = $this->formIn($current, $form);
        $this->authorize('manage', $record);

        $update->handle($request->user(), $record, $request->only(['title', 'notify_user_id', 'embed_origins', 'retention_days', 'thank_you']));

        return redirect()->route('forms.settings', [$current->workspace->slug, $record->id])->with('status', 'Settings saved.')->setStatusCode(303);
    }

    /** The draft rendered like the public form. Preview answers are checked, never stored. */
    public function preview(Request $request, CurrentWorkspace $current, string $form): View
    {
        $record = $this->formIn($current, $form);
        $this->authorize('editDraft', $record);

        $schema = $record->draft();
        $bag = new MessageBag;
        $values = [];
        $checked = false;

        if ($request->isMethod('post')) {
            $values = (array) $request->input('answers', []);
            try {
                $files = array_filter((array) $request->file('answers', []), fn ($file) => $file instanceof UploadedFile);
                FormSchema::validateAnswers($schema, $values, $files);
                $checked = true;
            } catch (ValidationException $e) {
                $bag = $e->validator->errors();
            }
        }

        return view('forms.preview', [
            'workspace' => $current->workspace,
            'form' => $record,
            'schema' => $schema,
            'values' => $values,
            'answerErrors' => $bag,
            'checked' => $checked,
            'errors' => (new ViewErrorBag)->put('default', new MessageBag),
        ]);
    }

    /** Alerts for this form's responses that have not been delivered yet. */
    public static function pendingAlerts(Form $form): int
    {
        return Delivery::query()->where('kind', 'form_response')
            ->where('workspace_id', $form->workspace_id)
            ->whereIn('state', [Delivery::PENDING, Delivery::FAILED, Delivery::SENDING])
            ->whereIn('subject_id', $form->submissions()->select('id'))
            ->count();
    }
}
