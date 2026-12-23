<?php

namespace App\Actions\Forms;

use App\Forms\FormUploads;
use App\Forms\Recipients;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Support\Outbox;
use App\Webhooks\WebhookSender;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores one validated response, its files, its alert and its webhook
 * deliveries in a single transaction. The request key is unique per form, so
 * a double click or a network retry gets the first submission back instead of
 * a second copy. Files are written first and removed if the insert fails.
 */
class RecordSubmission
{
    /**
     * @param  array<string, mixed>  $answers  validated answers keyed by field key
     * @return array{0: Submission, 1: bool} the submission, and whether this call created it
     */
    public function handle(Form $form, FormVersion $version, string $requestKey, array $answers): array
    {
        if ($existing = $this->findExisting($form, $requestKey)) {
            return [$existing, false];
        }

        [$answers, $files] = FormUploads::stash($form->workspace, $answers);

        try {
            $submission = DB::transaction(fn () => $this->insert($form, $version, $requestKey, $answers, $files));
        } catch (UniqueConstraintViolationException $e) {
            FormUploads::discard($files);
            // Another request with the same key committed first.
            if ($existing = $this->findExisting($form, $requestKey)) {
                return [$existing, false];
            }
            throw $e;
        } catch (\Throwable $e) {
            FormUploads::discard($files);
            throw $e;
        }

        return [$submission, true];
    }

    public function findExisting(Form $form, string $requestKey): ?Submission
    {
        return Submission::query()->where('form_id', $form->getKey())->where('request_key', $requestKey)->first();
    }

    protected function insert(Form $form, FormVersion $version, string $requestKey, array $answers, array $files = []): Submission
    {
        $submission = Submission::query()->create([
            'form_id' => $form->getKey(),
            'form_version_id' => $version->getKey(),
            'request_key' => $requestKey,
            'receipt' => strtoupper(Str::random(4).'-'.Str::random(4).'-'.Str::random(4)),
            'received_at' => now(),
        ]);

        foreach ($answers as $key => $value) {
            $submission->values()->create(['field_key' => $key, 'value_json' => $value]);
        }

        foreach ($files as $file) {
            // Content checks ran before the file was written; release it from quarantine.
            $submission->files()->create($file + ['state' => 'quarantined'])->forceFill(['state' => 'clean'])->save();
        }

        foreach ($form->webhooks()->where('active', true)->orderBy('id')->get() as $webhook) {
            WebhookSender::queueForResponse($webhook, $submission);
        }

        $recipient = $form->notify_user_id ? $form->notifyUser : null;
        if ($recipient && Recipients::allows($form->workspace, $recipient->id)) {
            $delivery = Outbox::record($form->workspace, 'form-response:'.$submission->id, $recipient->email, 'form_response', $submission);
            Outbox::sendAfterCommit($delivery);
        }

        return $submission;
    }
}
