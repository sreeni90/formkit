<?php

namespace App\Http\Controllers;

use App\Actions\Forms\RecordSubmission;
use App\Forms\EmbedOrigins;
use App\Forms\FormSchema;
use App\Forms\FormUploads;
use App\Forms\SubmissionNonce;
use App\Models\Form;
use App\Models\FormVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;

/**
 * The public, cookie-free form endpoint. It runs outside the web middleware
 * group: no session, no CSRF cookie and no ambient account authority. The
 * signed nonce in the page replaces both.
 */
class PublicFormController extends Controller
{
    public function show(Request $request, string $slug): Response
    {
        $form = $this->publishedForm($slug);

        if ($form->state === Form::CLOSED) {
            return $this->page($form, 'public.forms.closed', [], 410);
        }

        $version = $form->activeVersion;

        return $this->renderForm($request, $form, $version, SubmissionNonce::issue($form, $version));
    }

    public function submit(Request $request, RecordSubmission $record, string $slug): Response
    {
        $form = $this->publishedForm($slug);

        $length = (int) $request->server('CONTENT_LENGTH', 0);
        if ($length > self::payloadLimit($form) || (self::serverPostLimit() > 0 && $length > self::serverPostLimit())) {
            return $this->page($form, 'public.forms.problem', ['message' => 'This submission is too large. Shorten your answers or choose smaller files, then try again.', 'reload' => true], 413);
        }

        $nonce = SubmissionNonce::verify($form, $request->only(['request_key', 'version', 'expires', 'signature']));
        if ($nonce === null) {
            return $this->page($form, 'public.forms.problem', ['message' => 'This form could not be checked. Reload the page and send it again.', 'reload' => true], 400);
        }

        // A retry of a request that was already stored gets the same receipt.
        if ($existing = $record->findExisting($form, $nonce['request_key'])) {
            return $this->page($form, 'public.forms.received', ['submission' => $existing]);
        }

        if ($form->state !== Form::LIVE) {
            return $this->page($form, 'public.forms.closed', [], 410);
        }

        if ($nonce['version'] !== (int) $form->active_version_id) {
            return $this->page($form, 'public.forms.stale', [], 409);
        }

        $version = $form->activeVersion;
        $answers = $request->input('answers', []);
        $files = array_filter((array) $request->file('answers', []), fn ($file) => $file instanceof UploadedFile);

        if ($nonce['expired']) {
            $bag = new MessageBag(['_form' => ['This page was open for a long time. Check your answers and send them again.']]);

            return $this->renderForm($request, $form, $version, SubmissionNonce::issue($form, $version), (array) $answers, $bag, 422);
        }

        // Spam trap: a filled hidden field gets a thank-you page and nothing is stored.
        if (filled($request->input('website'))) {
            return $this->page($form, 'public.forms.received', ['submission' => null]);
        }

        try {
            $clean = FormSchema::validateAnswers($version->schema_json, $answers, $files);
            FormUploads::checkQuota($form->workspace, $clean);
        } catch (ValidationException $e) {
            $nonceFields = ['request_key' => $nonce['request_key'], 'version' => $nonce['version'], 'expires' => $nonce['expires'], 'signature' => (string) $request->input('signature')];
            $errors = $e->validator->errors();
            // Files are never kept from a form that has to be corrected; say so next to each one.
            $chooseAgain = array_values(array_filter(array_keys($files), fn ($key) => ! $errors->has($key)));

            return $this->renderForm($request, $form, $version, $nonceFields, is_array($answers) ? $answers : [], $errors, 422, $chooseAgain);
        }

        [$submission, $created] = $record->handle($form, $version, $nonce['request_key'], $clean);

        return $this->page($form, 'public.forms.received', ['submission' => $submission], $created ? 201 : 200);
    }

    private function publishedForm(string $slug): Form
    {
        $form = Form::query()->where('slug', $slug)->with(['activeVersion', 'workspace'])->first();

        abort_if(! $form || $form->active_version_id === null || ! $form->activeVersion, 404);

        return $form;
    }

    private function renderForm(Request $request, Form $form, FormVersion $version, array $nonce, array $values = [], ?MessageBag $errors = null, int $status = 200, array $chooseAgain = []): Response
    {
        return $this->page($form, 'public.forms.show', [
            'version' => $version,
            'schema' => $version->schema_json,
            'nonce' => $nonce,
            'values' => $values,
            'answerErrors' => $errors ?? new MessageBag,
            'chooseAgain' => $chooseAgain,
        ], $status);
    }

    /** The largest request this form can need: its text answers plus each file field's limit. */
    public static function payloadLimit(Form $form): int
    {
        $bytes = 1024 * (int) config('formkit.max_payload_kilobytes');
        foreach ($form->activeVersion?->fields() ?? [] as $field) {
            if ($field['type'] === 'file') {
                $bytes += 1024 * 1024 * (int) ($field['max_mb'] ?? config('formkit.uploads.default_megabytes')) + 8192;
            }
        }

        return $bytes;
    }

    /** PHP's post_max_size in bytes (0 when unlimited). A larger request arrives empty. */
    public static function serverPostLimit(): int
    {
        return self::iniBytes((string) ini_get('post_max_size'));
    }

    public static function iniBytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function page(Form $form, string $view, array $data, int $status = 200): Response
    {
        $embedded = request()->boolean('embed');
        $response = response()->view($view, array_merge(['form' => $form, 'embedded' => $embedded], $data), $status);

        $ancestors = EmbedOrigins::frameAncestors((array) $form->embed_origins);
        $response->headers->set('Content-Security-Policy', "frame-ancestors $ancestors; form-action 'self'; base-uri 'none'; object-src 'none'");
        if ($ancestors === "'self'") {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        return $response;
    }
}
