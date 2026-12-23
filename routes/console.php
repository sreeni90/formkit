<?php

use App\Actions\Forms\DeleteSubmission;
use App\Models\Form;
use App\Models\Invitation;
use App\Models\WebhookDelivery;
use App\Support\Outbox;
use App\Support\Scheduler;
use App\Webhooks\WebhookSender;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('deliveries:retry {--limit=}', function () {
    $count = Outbox::retryDue($this->option('limit') ? (int) $this->option('limit') : null);
    $this->info("Processed {$count} due deliveries.");
})->purpose('Retry outbox emails that are due, in a bounded batch');

Artisan::command('starter:heartbeat', function () {
    Scheduler::beat();
})->purpose('Record that the scheduler ran');

Artisan::command('invitations:purge {--days=30}', function () {
    // Access control never waits for this job: expiry is checked on every request.
    $count = Invitation::query()
        ->where(fn ($q) => $q->where('expires_at', '<', now()->subDays((int) $this->option('days')))
            ->orWhere('revoked_at', '<', now()->subDays((int) $this->option('days'))))
        ->whereNull('accepted_at')
        ->delete();
    $this->info("Removed {$count} expired or revoked invitations.");
})->purpose('Remove old expired and revoked invitations');

Schedule::command('starter:heartbeat')->everyMinute();
Schedule::command('deliveries:retry')->everyMinute()->withoutOverlapping(10);
Schedule::command('invitations:purge')->daily();

Artisan::command('formkit:purge-responses', function () {
    // Inboxes and exports already hide responses past retention; this removes them.
    $removed = 0;
    Form::query()->whereNotNull('retention_days')->each(function (Form $form) use (&$removed) {
        $form->submissions()->where('received_at', '<', $form->retentionCutoff())->chunkById(200, function ($chunk) use (&$removed) {
            foreach ($chunk as $submission) {
                DeleteSubmission::remove($submission);
                $removed++;
            }
        });
    });
    $this->info("Removed {$removed} responses past their retention period.");
})->purpose('Delete form responses older than each form\'s retention period');

Schedule::command('formkit:purge-responses')->daily();

Artisan::command('formkit:webhooks-retry {--limit=25}', function () {
    $count = WebhookSender::retryDue((int) $this->option('limit'));
    $this->info("Processed {$count} due webhook deliveries.");
})->purpose('Retry webhook deliveries that are due, in a bounded batch');

Artisan::command('formkit:webhooks-prune', function () {
    $removed = WebhookDelivery::query()
        ->whereIn('state', [WebhookDelivery::SENT, WebhookDelivery::FAILED, WebhookDelivery::CANCELLED])
        ->where('created_at', '<', now()->subDays((int) config('formkit.webhooks.log_days')))
        ->delete();
    $this->info("Removed {$removed} old webhook log entries.");
})->purpose('Remove webhook log entries older than the log period');

Schedule::command('formkit:webhooks-retry')->everyMinute()->withoutOverlapping(10);
Schedule::command('formkit:webhooks-prune')->daily();
