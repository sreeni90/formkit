<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\RecordSubmission;
use App\Forms\FormSchema;
use App\Models\Delivery;
use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionValue;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A03-04: a request that loses the insert race returns the first submission. */
class SubmissionRetryTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    public function test_losing_the_insert_race_returns_the_winners_submission(): void
    {
        Mail::fake();
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $version = $form->activeVersion;
        $answers = FormSchema::validateAnswers($version->schema_json, $this->validAnswers());

        [$winner] = app(RecordSubmission::class)->handle($form, $version, str_repeat('k', 32), $answers);

        // A request that checked before the winner committed, then tried to insert.
        $late = new class extends RecordSubmission
        {
            public function findExisting(Form $form, string $requestKey): ?Submission
            {
                static $calls = 0;

                return ++$calls === 1 ? null : parent::findExisting($form, $requestKey);
            }
        };

        [$result, $created] = $late->handle($form, $version, str_repeat('k', 32), $answers);

        $this->assertFalse($created);
        $this->assertSame($winner->receipt, $result->receipt);
        $this->assertSame(1, Submission::query()->count());
        $this->assertSame(3, SubmissionValue::query()->count());
        $this->assertSame(1, Delivery::query()->count());
    }
}
