<?php

namespace App\Actions\Forms;

use App\Forms\Recipients;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Submission;
use App\Support\Outbox;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores one validated response and its alert in a single transaction. The
 * request key is unique per form, so a double click or a network retry gets
 * the first submission back instead of a second copy.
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

        try {
            $submission = DB::transaction(fn () => $this->insert($form, $version, $requestKey, $answers));
        } catch (UniqueConstraintViolationException $e) {
            // Another request with the same key committed first.
            if ($existing = $this->findExisting($form, $requestKey)) {
                return [$existing, false];
            }
            throw $e;
        }

        return [$submission, true];
    }

    public function findExisting(Form $form, string $requestKey): ?Submission
    {
        return Submission::query()->where('form_id', $form->getKey())->where('request_key', $requestKey)->first();
    }

    protected function insert(Form $form, FormVersion $version, string $requestKey, array $answers): Submission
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

        $recipient = $form->notify_user_id ? $form->notifyUser : null;
        if ($recipient && Recipients::allows($form->workspace, $recipient->id)) {
            $delivery = Outbox::record($form->workspace, 'form-response:'.$submission->id, $recipient->email, 'form_response', $submission);
            Outbox::sendAfterCommit($delivery);
        }

        return $submission;
    }
}
