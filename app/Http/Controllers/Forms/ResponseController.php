<?php

namespace App\Http\Controllers\Forms;

use App\Actions\Forms\DeleteSubmission;
use App\Forms\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Support\ActivityLogger;
use App\Support\Csv;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResponseController extends Controller
{
    use Concerns;

    public function index(Request $request, CurrentWorkspace $current, string $form): View
    {
        $record = $this->formIn($current, $form);
        $this->authorize('viewResponses', $record);

        $filters = $this->filters($request, $record);
        $versions = $record->versions()->orderByDesc('version_no')->get();

        $submissions = $this->filtered($record, $filters)
            ->with(['version', 'values'])
            ->orderByDesc('received_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $alerts = Delivery::query()->where('kind', 'form_response')
            ->where('workspace_id', $record->workspace_id)
            ->whereIn('state', [Delivery::PENDING, Delivery::FAILED])
            ->whereIn('subject_id', $record->submissions()->select('id'))
            ->orderBy('id')->get();

        return view('responses.index', [
            'workspace' => $current->workspace,
            'role' => $current->role,
            'form' => $record,
            'versions' => $versions,
            'filters' => $filters,
            'submissions' => $submissions,
            'alerts' => $alerts,
            'canRetry' => $request->user()->can('retryDelivery', $current->workspace),
        ]);
    }

    public function show(CurrentWorkspace $current, string $submission): View
    {
        [$record, $form] = $this->submissionIn($current, $submission);
        $this->authorize('viewResponses', $form);

        $answers = $record->answers();
        $files = $record->files()->where('state', 'clean')->get()->keyBy('field_key');
        $rows = array_map(fn ($field) => [
            'label' => $field['label'],
            'type' => $field['type'],
            'value' => FormSchema::display($field, $answers[$field['key']] ?? null),
            'file' => $field['type'] === 'file' ? $files->get($field['key']) : null,
        ], $record->version->fields());

        return view('responses.show', [
            'workspace' => $current->workspace,
            'form' => $form,
            'submission' => $record,
            'rows' => $rows,
        ]);
    }

    public function destroy(Request $request, CurrentWorkspace $current, DeleteSubmission $delete, string $submission): RedirectResponse
    {
        [$record, $form] = $this->submissionIn($current, $submission);
        $this->authorize('deleteResponses', $form);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm the deletion.']);

        $delete->handle($request->user(), $record);

        return redirect()->route('forms.responses', [$current->workspace->slug, $form->id])
            ->with('status', 'Response '.$record->receipt.' deleted.')->setStatusCode(303);
    }

    /** A visitor's file, for managers only. Always a download, never shown inline. */
    public function file(Request $request, CurrentWorkspace $current, string $submission, string $file): StreamedResponse
    {
        [$record, $form] = $this->submissionIn($current, $submission);
        $this->authorize('viewResponses', $form);

        $stored = $record->files()->whereKey($file)->where('state', 'clean')->firstOrFail();
        abort_unless(Storage::disk('local')->exists($stored->disk_path), 404);

        ActivityLogger::record($current->workspace, $request->user(), 'response.file_downloaded', $form, ['receipt' => $record->receipt, 'name' => $stored->original_name]);

        return Storage::disk('local')->download($stored->disk_path, $stored->original_name, [
            'Content-Type' => $stored->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function export(Request $request, CurrentWorkspace $current, string $form): StreamedResponse
    {
        $record = $this->formIn($current, $form);
        $this->authorize('exportResponses', $record);

        $filters = $this->filters($request, $record);
        $version = $filters['version'] ? $record->versions()->whereKey($filters['version'])->first() : $record->activeVersion;
        abort_unless($version instanceof FormVersion, 404);
        $filters['version'] = $version->id;

        ActivityLogger::record($current->workspace, $request->user(), 'responses.exported', $record, ['version' => $version->version_no]);

        $fields = $version->fields();
        $header = array_merge(['received_at_utc', 'receipt', 'version'], array_map(fn ($f) => $f['label'], $fields));
        $rows = $this->filtered($record, $filters)->with('values')->orderBy('received_at')->orderBy('id')->lazy(200)
            ->map(function (Submission $submission) use ($fields, $version) {
                $answers = $submission->answers();

                return array_merge(
                    [$submission->received_at->utc()->toIso8601String(), $submission->receipt, $version->version_no],
                    array_map(fn ($f) => FormSchema::display($f, $answers[$f['key']] ?? null), $fields),
                );
            });

        $filename = $record->slug.'-v'.$version->version_no.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($header, $rows) {
            fpassthru(Csv::toStream($header, $rows));
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /** @return array{from: ?string, to: ?string, version: ?int} */
    private function filters(Request $request, Form $form): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'version' => ['nullable', 'integer'],
        ]);

        return [
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'version' => isset($data['version']) ? (int) $data['version'] : null,
        ];
    }

    private function filtered(Form $form, array $filters): Builder
    {
        $tz = $form->workspace->timezone ?: 'UTC';
        $query = $form->retainedSubmissions()->getQuery();

        if ($filters['from']) {
            $query->where('received_at', '>=', Carbon::createFromFormat('Y-m-d', $filters['from'], $tz)->startOfDay()->utc());
        }
        if ($filters['to']) {
            $query->where('received_at', '<=', Carbon::createFromFormat('Y-m-d', $filters['to'], $tz)->endOfDay()->utc());
        }
        if ($filters['version']) {
            $query->where('form_version_id', $filters['version']);
        }

        return $query;
    }

    /** @return array{0: Submission, 1: Form} */
    private function submissionIn(CurrentWorkspace $current, string $id): array
    {
        $submission = Submission::query()
            ->whereKey($id)
            ->whereHas('form', fn ($q) => $q->where('workspace_id', $current->workspace->id))
            ->with(['form.workspace', 'version', 'values'])
            ->firstOrFail();

        $cutoff = $submission->form->retentionCutoff();
        abort_if($cutoff && $submission->received_at->lt($cutoff), 404);

        return [$submission, $submission->form];
    }
}
