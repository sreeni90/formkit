<?php

namespace App\Actions\Forms;

use App\Forms\FormUploads;
use App\Models\Delivery;
use App\Models\Submission;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

class DeleteSubmission
{
    public function handle(User $actor, Submission $submission): void
    {
        DB::transaction(function () use ($actor, $submission) {
            $form = $submission->form;
            self::remove($submission);
            ActivityLogger::record($form->workspace, $actor, 'response.deleted', $form, ['receipt' => $submission->receipt]);
        });
    }

    /**
     * Delete a response with its answers and files, and stop anything still
     * waiting to tell someone about it. Files go once the delete commits.
     */
    public static function remove(Submission $submission): void
    {
        DB::transaction(function () use ($submission) {
            Delivery::query()->where('kind', 'form_response')->where('subject_id', $submission->id)
                ->whereIn('state', [Delivery::PENDING, Delivery::FAILED])
                ->update(['state' => Delivery::CANCELLED, 'updated_at' => now()]);

            WebhookDelivery::query()->where('submission_id', $submission->id)
                ->whereIn('state', [WebhookDelivery::PENDING, WebhookDelivery::FAILED])
                ->update(['state' => WebhookDelivery::CANCELLED, 'last_error' => 'response_removed', 'next_try_at' => null, 'updated_at' => now()]);

            $files = $submission->files()->get(['id', 'disk_path']);
            $submission->files()->delete();
            $submission->values()->delete();
            $submission->delete();

            DB::afterCommit(fn () => FormUploads::discard($files));
        });
    }
}
