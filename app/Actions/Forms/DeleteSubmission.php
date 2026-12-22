<?php

namespace App\Actions\Forms;

use App\Models\Delivery;
use App\Models\Submission;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

class DeleteSubmission
{
    public function handle(User $actor, Submission $submission): void
    {
        DB::transaction(function () use ($actor, $submission) {
            $form = $submission->form;

            // Values cascade with the row. A pending alert for it has nothing left to point at.
            Delivery::query()->where('kind', 'form_response')->where('subject_id', $submission->id)
                ->whereIn('state', [Delivery::PENDING, Delivery::FAILED])
                ->update(['state' => Delivery::CANCELLED, 'updated_at' => now()]);

            $submission->values()->delete();
            $submission->delete();

            ActivityLogger::record($form->workspace, $actor, 'response.deleted', $form, ['receipt' => $submission->receipt]);
        });
    }
}
