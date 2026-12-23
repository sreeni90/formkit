# Using FormKit

## Build a form

1. Open **Forms**, type a title and choose **Create form**.
2. In the **Builder**, add fields. Each type has its own settings:

   | Type | Settings |
   | --- | --- |
   | Text | Label, help, required, minimum and maximum characters (default maximum 1,000, at most 5,000), one line or several lines |
   | Email | Label, help, required, maximum characters (at most 254) |
   | Number | Label, help, required, minimum and maximum value (decimals allowed) |
   | Single choice | Label, help, required, options (shown as radio buttons) |
   | Multiple choice | Label, help, required, options, minimum and maximum number of choices |
   | Dropdown | Label, help, required, options |
   | File upload | Label, help, required, accepted kinds (PDF; images: PNG, JPEG, GIF, WebP; plain text and CSV), largest file from 1 to 10 MB (default 5). At most 5 per form. |

3. Use the arrow buttons to reorder fields. Add consent text, which appears next to the submit button, and the button's own text.
4. **Save draft.** Errors appear next to the field they belong to and nothing is saved until they are fixed.
5. Open **Preview** to see the draft as visitors will and to try the error messages. Preview answers are never stored.

Each field and option gets a permanent ID when it is added (shown in the builder as `ID f_…`). Changing a label keeps the ID, so earlier answers stay attached to the same question.

## Conditional fields

Any field after the first can be shown only when an earlier field's answer matches. Under the field, set **Show this field** to **Only when** a field above, then choose the comparison:

| Comparison | Shown when |
| --- | --- |
| is | The answer equals the value. For choices, pick the option; for multiple choice, the option is among those ticked. Text is compared without case or outer spaces; numbers by value. |
| is not | The answer is anything else, including no answer. |
| is answered | Anything was entered or chosen. |
| is not answered | Nothing was entered or chosen. |

A field whose condition uses a hidden field is hidden too, so chains work as expected. A condition can only use a field above it and never a file upload; moving a field above the one it depends on is caught when you save. Removing a field clears the conditions that used it.

Visitors see fields appear and disappear as they answer. Without JavaScript every field is shown, with a note such as "Only needed if “Budget” is “$5k or more”". Either way the server decides from the answers it receives: a hidden field is never required, and anything sent for it is dropped, not stored. In the inbox and the CSV a hidden field reads as empty.

## File uploads

A **File upload** field takes one file. Visitors see the accepted types and size under the label. The server checks the extension against the field's kinds, checks that the content matches the extension (a script renamed to `.pdf` is refused), refuses files that contain markup or scripts and checks that images can be read. Files are stored under random names in `storage/app/private/workspaces/<id>/form-uploads`, never in `public/`.

If another answer needs correcting, the file is not kept; the form asks the visitor to choose it again. A retried submission with the same request key stores one file, not two.

Only managers and the owner can download a file, from the response page. Downloads are always sent as attachments with `Content-Security-Policy: sandbox` and `nosniff`, and each download is written to the activity log. Deleting a response, or the retention purge, deletes its files; deleting the workspace deletes them all.

Limits: 10 MB per file at most (`formkit.uploads.max_megabytes`), 5 file fields per form and 1 GB of form files per workspace (`workspace_quota_megabytes`). When the quota is full, forms refuse new files with a message and still accept the other answers. The form settings page shows the space used. PHP's own `upload_max_filesize` and `post_max_size` must be at least as large as your biggest field; the builder warns when they are smaller, and a request larger than `post_max_size` gets a clear 413 page instead of an empty form.

## Webhooks

Managers add up to three https addresses on the form's **Webhooks** tab. Each new response is posted to each active address as JSON, signed with that address's secret, after the response is saved. The secret is shown once when it is made; **Replace secret** makes a new one. **Send a test event** posts a `ping`. **Pause** stops sending to an address; responses that arrive while it is paused are not sent later.

Failed deliveries are retried after 1, 5, 15, 60 and 180 minutes while cron runs, then marked failed with a **Retry now** button. The log keeps the last 30 days. Details, the payload and how to check the signature are in [WEBHOOKS.md](WEBHOOKS.md).

## Publish, close and reopen

A manager presses **Publish** on the **Publish and share** page. The draft is checked, frozen as the next version number and made active in one transaction. Publishing an unchanged draft creates no new version.

Editing the draft never changes what visitors see. Visitors who still have an older version open are told the form changed and asked to reload; their answers are not stored against the wrong wording (HTTP 409).

**Close the form** to stop responses: the public page shows a closed notice (HTTP 410). **Reopen** brings back the latest published version, not the unpublished draft.

## Share and embed

The **Publish and share** page shows the hosted URL and an iframe snippet. Before the iframe works on a client's website, add that site's origin (scheme, host and optional port, like `https://www.client.example`) in the form's **Settings**. Up to 10 origins per form. Every other site is refused by the browser through `Content-Security-Policy: frame-ancestors`; the hosted page always works.

The public pages set no cookies. Each page view carries a signed token bound to the form, the version and a random request key, valid for 3 hours. That token replaces the session and CSRF cookie, so the form works when third-party cookies are blocked. A visitor who leaves the page open longer keeps their answers and is asked to send again.

Spam protection: a hidden field that people never fill, 10 submissions per minute per address and form, and a 64 KB size limit plus each file field's own limit. All limits live in `config/formkit.php`.

## Responses

Managers open **Responses** to filter by date (in the workspace's time zone) and version. A response shows each answer under the label from the version it was given to. **Delete this response** asks for a confirmation tick and removes the answers and files too. A file answer shows a download link; in the CSV it is the file name and size.

**Export version N (CSV)** streams one version at a time with that version's labels. Values that a spreadsheet would treat as a formula (starting with `=`, `+`, `-`, `@`, tab or carriage return) are prefixed with an apostrophe in the CSV only; the stored answer is unchanged.

Retention: choose 30, 90, 180, 365 or 730 days, or keep until deleted. Responses past the period disappear from the inbox and exports at once, and `php artisan formkit:purge-responses` (scheduled daily) deletes them.

## Alerts

The alert recipient is a manager or the owner with a verified email address. The alert names the form and the time and links to the inbox; it never contains the answers. The response is committed before the alert is attempted. If email fails, the response stays saved, the inbox shows that an alert is waiting, cron retries it, and the owner can press **Retry now**. An alert for a deleted response, or for someone who lost access, is cancelled.

## Not in this release

Payments and cross-form analytics are deferred. FormKit is not meant for sensitive regulated data (health, payment card or government ID numbers), and file uploads are not scanned for viruses: open visitors' files with the same care as email attachments.

## Demo script

1. Build "Request a quote" with Email (required), Budget (single choice: Under $5k, $5k or more) and Project brief (text, several lines).
2. Publish, add the second website's origin in Settings and paste the embed code there.
3. Submit a sample request from the embedded form.
4. Rename the Budget options, save and publish again (version 2).
5. Open the first response: it still shows the original labels. Export version 1 and check the same labels in the CSV.

## How it is built

| Table | Purpose |
| --- | --- |
| `forms` | Workspace, public slug, title, state, draft schema, active version, alert recipient, embed origins, retention, thank-you text |
| `form_versions` | Frozen schema per published version, unique per form and version number |
| `submissions` | Form, version, request key (unique per form), receipt, received time |
| `submission_values` | One row per answered field: field key and JSON value, unique per submission and field |
| `submission_files` | A file sent with a response: field key, random private path, original name, detected type, size, SHA-256 |
| `form_webhooks` | Webhook address per form, encrypted secret, active flag, last success and failure |
| `webhook_deliveries` | One row per address and event: state, tries, next try, HTTP status, error code, duration. The body is rebuilt at each attempt and never stored. |

Code: `app/Forms` (schema rules and conditions, upload checks and storage, nonce, embed origins, alert recipients), `app/Webhooks` (address checks, signing and sending), `app/Actions/Forms`, `app/Http/Controllers/Forms`, `app/Http/Controllers/PublicFormController.php`, `app/Livewire/Forms/Editor.php`. Public routes are in `routes/forms.php`, outside the web middleware group.
