<?php

namespace Tests\Feature\Forms;

use App\Actions\Forms\UpdateFormSettings;
use App\Enums\Role;
use App\Forms\FormSchema;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** 0.2.0: file fields with size and type limits, private storage and manager-only downloads. */
class FileUploadTest extends TestCase
{
    use BuildsForms, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function fileSchema(bool $required = true, int $maxMb = 1): array
    {
        $schema = $this->quoteSchema();
        $schema['fields'][] = ['key' => 'f_plan', 'type' => 'file', 'label' => 'Site plan', 'required' => $required, 'accept' => ['pdf', 'image'], 'max_mb' => $maxMb];

        return $schema;
    }

    private function pdf(string $name = 'plan.pdf', int $padKb = 0): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n".str_repeat('0', $padKb * 1024)."\n%%EOF\n");
    }

    private function sendWithFile($form, UploadedFile $file, array $answers = [])
    {
        $nonce = $this->openForm($form);

        return $this->post(route('public-forms.submit', $form->slug), array_merge($nonce, [
            'answers' => array_merge($this->validAnswers(), $answers, ['f_plan' => $file]),
        ]));
    }

    public function test_a_file_is_stored_privately_with_its_response(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema());

        $this->get(route('public-forms.show', $form->slug))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('accept=".pdf,.png,.jpg,.jpeg,.gif,.webp"', false)
            ->assertSee('PDF, PNG, JPG, JPEG, GIF, WEBP, up to 1 MB.');

        $this->sendWithFile($form, $this->pdf('Our "site" plan.pdf'))->assertCreated();

        $file = SubmissionFile::query()->firstOrFail();
        $this->assertSame('clean', $file->state);
        $this->assertSame('application/pdf', $file->mime_type);
        $this->assertSame('Our site plan.pdf', $file->original_name);
        $this->assertStringStartsWith('workspaces/'.$workspace->id.'/form-uploads/', $file->disk_path);
        $this->assertStringNotContainsString('plan', $file->disk_path);
        Storage::disk('local')->assertExists($file->disk_path);

        $value = Submission::query()->firstOrFail()->answers()['f_plan'];
        $this->assertEquals(['name' => 'Our site plan.pdf', 'size' => $file->size, 'type' => 'application/pdf'], $value);
    }

    public function test_type_size_content_and_required_limits_are_enforced(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema(maxMb: 1));

        $this->sendWithFile($form, UploadedFile::fake()->createWithContent('notes.txt', 'plain text'))
            ->assertStatus(422)->assertSee('must have one of the following extensions');
        $this->sendWithFile($form, UploadedFile::fake()->createWithContent('shell.pdf', '<?php system($_GET["c"]); ?>'))
            ->assertStatus(422)->assertSee('does not look like a .pdf file');
        $this->sendWithFile($form, UploadedFile::fake()->createWithContent('photo.png', "%PDF-1.4\n%%EOF"))
            ->assertStatus(422)->assertSee('does not look like a .png file');
        $this->sendWithFile($form, UploadedFile::fake()->createWithContent('page.pdf', "%PDF-1.4\n<script>alert(1)</script>"))
            ->assertStatus(422)->assertSee('content that is not allowed');
        $this->sendWithFile($form, $this->pdf(padKb: 1100))
            ->assertStatus(422)->assertSee('must not be greater than 1024 kilobytes');

        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())
            ->assertStatus(422)->assertSee('Please answer: Site plan');

        // A file sent for a field that is not a file field counts as an unknown answer.
        $this->post(route('public-forms.submit', $form->slug), array_merge($this->openForm($form), [
            'answers' => array_merge($this->validAnswers(), ['f_plan' => $this->pdf(), 'f_brief' => $this->pdf()]),
        ]))->assertStatus(422)->assertSee('received an answer it does not ask for');

        $this->assertSame(0, Submission::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('workspaces'));
    }

    public function test_an_image_upload_is_accepted(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema());

        $this->sendWithFile($form, UploadedFile::fake()->image('site.png', 40, 30))->assertCreated();
        $this->assertSame('image/png', SubmissionFile::query()->firstOrFail()->mime_type);
    }

    public function test_files_are_not_kept_when_another_answer_needs_fixing(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema());

        $this->sendWithFile($form, $this->pdf(), ['f_email' => 'not-an-email'])
            ->assertStatus(422)->assertSee('Choose your file again.');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_retry_with_the_same_request_key_stores_one_file(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema());
        $nonce = $this->openForm($form);
        $send = fn () => $this->post(route('public-forms.submit', $form->slug), array_merge($nonce, ['answers' => $this->validAnswers() + ['f_plan' => $this->pdf()]]));

        $send()->assertCreated();
        $send()->assertOk();

        $this->assertSame(1, SubmissionFile::query()->count());
        $this->assertCount(1, Storage::disk('local')->allFiles('workspaces'));
    }

    public function test_the_workspace_quota_refuses_new_files(): void
    {
        config(['formkit.uploads.workspace_quota_megabytes' => 0]);
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema(required: false));

        $this->sendWithFile($form, $this->pdf())->assertStatus(422)->assertSee('cannot take files right now');
        $this->sendAnswers($form, $this->openForm($form), $this->validAnswers())->assertCreated();
    }

    public function test_an_oversized_request_is_refused_before_anything_is_read(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema(maxMb: 1));

        $this->call('POST', route('public-forms.submit', $form->slug), [], [], [], ['CONTENT_LENGTH' => 3 * 1024 * 1024])
            ->assertStatus(413)->assertSee('choose smaller files');
    }

    public function test_only_managers_of_the_workspace_can_download_a_file(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema());
        $this->sendWithFile($form, $this->pdf('plan.pdf'))->assertCreated();
        $submission = Submission::query()->firstOrFail();
        $file = SubmissionFile::query()->firstOrFail();
        $url = route('responses.file', [$workspace->slug, $submission->id, $file->id]);

        $this->get($url)->assertRedirect(route('login'));

        $this->actingAs($this->memberOf($workspace, Role::Member))->get($url)->assertForbidden();

        $other = Workspace::factory()->create();
        $this->actingAs($other->owner)->get(route('responses.file', [$other->slug, $submission->id, $file->id]))->assertNotFound();
        $this->actingAs($other->owner)->get($url)->assertNotFound();

        $manager = $this->memberOf($workspace, Role::Manager);
        $this->actingAs($manager)->get(route('responses.show', [$workspace->slug, $submission->id]))
            ->assertOk()->assertSee('Download plan.pdf');

        $response = $this->actingAs($manager)->get($url)->assertOk();
        $this->assertStringContainsString('attachment; filename=plan.pdf', $response->headers->get('Content-Disposition'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_deleting_or_purging_a_response_removes_its_files(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema());

        $this->sendWithFile($form, $this->pdf())->assertCreated();
        $first = Submission::query()->latest('id')->firstOrFail();
        $path = SubmissionFile::query()->firstOrFail()->disk_path;

        $this->actingAs($workspace->owner)
            ->delete(route('responses.destroy', [$workspace->slug, $first->id]), ['confirm' => '1'])
            ->assertStatus(303);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, SubmissionFile::query()->count());

        $this->travelTo(now()->subDays(40));
        $this->sendWithFile($form, $this->pdf())->assertCreated();
        $this->travelBack();
        $path = SubmissionFile::query()->firstOrFail()->disk_path;
        app(UpdateFormSettings::class)->handle($workspace->owner, $form, ['title' => $form->title, 'retention_days' => 30]);

        Artisan::call('formkit:purge-responses');
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, Submission::query()->count());
    }

    public function test_the_csv_export_lists_the_file_name(): void
    {
        $workspace = Workspace::factory()->create();
        $form = $this->liveForm($workspace, $this->fileSchema());
        $this->sendWithFile($form, $this->pdf('=cmd.pdf'))->assertCreated();

        $csv = $this->actingAs($workspace->owner)->get(route('forms.export', [$workspace->slug, $form->id]))->streamedContent();

        $this->assertStringContainsString('Site plan', $csv);
        $this->assertStringContainsString("'=cmd.pdf (1 KB)", $csv);
    }

    public function test_the_builder_offers_file_fields_with_limits(): void
    {
        $schema = FormSchema::normalize(['fields' => [FormSchema::newField('file')]]);
        $this->assertSame(['pdf', 'image'], $schema['fields'][0]['accept']);
        $this->assertSame(5, $schema['fields'][0]['max_mb']);

        $tooMany = ['fields' => array_map(fn ($i) => ['key' => 'f_file'.$i, 'type' => 'file', 'label' => 'File '.$i, 'accept' => ['pdf']], range(1, 6))];
        $this->expectException(ValidationException::class);
        FormSchema::normalize($tooMany);
    }
}
