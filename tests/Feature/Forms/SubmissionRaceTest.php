<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\RecordSubmission;
use App\Forms\FormSchema;
use App\Models\Delivery;
use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionValue;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A03-04 and A03-T03 under real concurrency: four processes with the same
 * request key race past the "already stored?" check; the unique index lets
 * one win and the others return the winner's receipt.
 */
class SubmissionRaceTest extends TestCase
{
    use BuildsForms, DatabaseTruncation {
        truncateDatabaseTables as truncateAllTables;
    }

    protected function setUp(): void
    {
        // Other processes must see committed rows, so this runs only on MySQL-family servers.
        $driver = $_SERVER['DB_CONNECTION'] ?? $_ENV['DB_CONNECTION'] ?? getenv('DB_CONNECTION') ?: 'sqlite';
        if (! in_array($driver, ['mysql', 'mariadb'], true) || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs MySQL or MariaDB and pcntl: run with DB_CONNECTION=mariadb.');
        }

        parent::setUp();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        // Leave the shared test database empty for the transaction-based tests that follow.
        if ($this->app) {
            $this->truncateAllTables();
        }

        parent::tearDown();
    }

    public function test_parallel_processes_with_one_request_key_store_one_submission(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace);
        $version = $form->activeVersion;
        $answers = FormSchema::validateAnswers($version->schema_json, $this->validAnswers());
        $key = str_repeat('r', 32);
        $start = microtime(true) + 0.5;

        DB::disconnect();
        $children = [];
        for ($i = 0; $i < 4; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                // Child: its own connection, then all children start together.
                DB::purge();
                time_sleep_until($start);
                $code = 0;
                try {
                    app(RecordSubmission::class)->handle(Form::query()->find($form->id), $version, $key, $answers);
                } catch (\Throwable $e) {
                    fwrite(STDERR, $e->getMessage());
                    $code = 1;
                }
                posix_kill(getmypid(), $code === 0 ? SIGKILL : SIGTERM);
            }
            $children[] = $pid;
        }

        $failures = 0;
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            if (pcntl_wifsignaled($status) && pcntl_wtermsig($status) === SIGTERM) {
                $failures++;
            }
        }

        DB::purge();
        $this->assertSame(0, $failures, 'Every racing request got a receipt.');
        $this->assertSame(1, Submission::query()->where('request_key', $key)->count());
        $this->assertSame(3, SubmissionValue::query()->count());
        $this->assertSame(1, Delivery::query()->where('kind', 'form_response')->count());
    }
}
