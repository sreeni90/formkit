# Checks

Results of the FormKit cases (A03-T01 to A03-T06) and the shared release cases (S-T01 to S-T10) for FormKit 0.1.0, before its first release.

## Run of 22 December 2026, FormKit 0.1.0 on starter 0.1.0 (pre-release)

Environment: Laravel 13.48.0, Livewire 4.4.13, PHP 8.3.6 (CLI, `php artisan serve` and the PHP built-in web server), Node 22. Databases: MariaDB 10.11.14 and SQLite. The automated suite (148 tests) passed on both; on MariaDB it includes the full browser install, the restore into a second database and the four-process submission race.

Release ZIP `formkit-0.1.0-install.zip` (SHA-256 `5c31f50d7d223b9e7c3e7a584b6db31f71fdcbdedac1ad177ded04ae6477d0dd`, built from the commit before this file) was extracted into an empty folder and served with the PHP built-in server on an empty MariaDB database. Over plain HTTP: the browser installer unlocked with the secret file and finished; `/install` then returned 404, the secret file was gone and `.env` had mode 600; `/.env`, `/composer.json` and `/storage/logs/laravel.log` returned 404. The owner signed in, created "Request a quote", saved a three-field draft, published version 1, a cookie-less client loaded the public form (no `Set-Cookie`) and submitted it (201 with a receipt), and the manager exported a CSV with the formula answer neutralized. The ZIP is rebuilt for the real release, so its checksum will differ.

Not run here, and covered by CI or still open: MySQL 8.4 and PHP 8.4 (CI jobs), a real shared-hosting account, a real SMTP server, and loading the iframe on a second site (it was checked through its headers). The 360 px keyboard pass and screenshots now run in headless Chrome (S-T08).

## FormKit cases

| Case | Result | Evidence |
| --- | --- | --- |
| A03-T01 Omit a required email and add an unknown key | Pass | `PublicFormTest::test_missing_required_email_and_unknown_key_store_nothing`: 422 with an error summary, the email error and the unknown-answer error; typed answers are kept; no submission, value or alert row. The same page then submits normally. |
| A03-T02 Publish v2 while a visitor has v1 open | Pass | `PublicFormTest::test_a_submission_against_a_superseded_version_gets_409…`: the v1 page gets 409 with a reload link and stores nothing; the stored v1 response still shows "Budget" and "Under $5k" after the labels changed in v2. `ResponsesTest` checks the same for the inbox and the per-version CSV. |
| A03-T03 Double-click submit with one request key | Pass | `PublicFormTest::test_a_double_click…`: 201 then 200 with the same receipt, one submission, three values, one alert. `SubmissionRetryTest` covers a request that loses the insert race. `SubmissionRaceTest` (MariaDB) runs four processes with one key at the same instant: one submission, one alert, every process gets the receipt; instrumented runs showed three of the four losing the race each time. |
| A03-T04 A value starting with = in a text field | Pass | `ResponsesTest::test_export_neutralizes_formulas…`: the CSV cell is `'=HYPERLINK(...)`; the stored value is unchanged. Repeated in the ZIP smoke test with `=SUM(1,2)`. |
| A03-T05 SMTP off, then submit a valid form | Pass | `ResponseAlertTest::test_with_smtp_down…`: the response is saved, the alert stays pending with its error code, managers see "not sent yet" in the inbox, the owner's Retry sends it once. Alerts never contain answers and are cancelled for a recipient who lost access. |
| A03-T06 Embed from an unapproved origin | Pass (headers) | `PublicFormTest::test_framing_is_limited…`: `frame-ancestors 'self'` plus only the approved origins, no `X-Frame-Options` when origins are listed (`SAMEORIGIN` otherwise); the hosted page and an embedded submission still work. A browser loading the iframe on a second site is still to do. |

Ticket completion conditions: A03-01 (renamed field keeps its key and historical labels) `FormBuilderTest`, `PublishingTest`; A03-02 (six types added, reordered, validated) `FormBuilderTest`, `FormSchemaTest`; A03-03 (hosted and iframe without third-party cookies) `PublicFormTest` asserts no cookies on view and submit; A03-04 (no duplicate answers from invalid or repeated requests) the cases above plus nonce tampering, expiry, spam trap, throttle and size limit; A03-05 (manager reads, filters, exports, deletes) `ResponsesTest`.

## Shared cases

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer without a secret, then after setup | Pass | Starter `InstallerTest` unchanged and passing; ZIP smoke test above. |
| S-T02 Cross-workspace replay | Pass | `FormBuilderTest` and `ResponsesTest`: another workspace's form, draft, publish, response, delete and export return 404 and change nothing; starter `WorkspaceIsolationTest` still passes. |
| S-T03 Member removed with an open Livewire screen | Pass | `FormAccessChecksTest`: a member removed with the builder open gets 404 on save and the draft is unchanged; a demoted manager is refused publish and export. Exports are streamed synchronously. |
| S-T04 Hidden fields to raise privileges | Pass | `FormAccessChecksTest`: `workspace_id`, `slug`, `state`, `active_version_id` and `created_by` sent to settings or create are ignored. Public answers are checked against the schema and unknown keys are refused. |
| S-T05 Repeat a successful public request | Pass | Request key unique per form; a repeat returns the first receipt with no second submission or alert (A03-T03). |
| S-T06 SMTP and cron disabled | Pass | A03-T05 above; starter `MailAndCronOutageTest` still passes. Retention is enforced on every inbox and export request, so it does not wait for the daily purge. |
| S-T07 Disallowed upload and private path | Pass (starter) | FormKit adds no uploads (deferred). Starter `PrivateFilesTest` passes; ZIP smoke test checked private paths. |
| S-T08 Long labels, keyboard and 360 px | Pass | `FormAccessChecksTest`: every form screen and the public form have a main landmark and viewport, long titles wrap, and every visible control has a label. The public form has an error summary with links, `aria-invalid` and `aria-describedby`, and works without scripts. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`): headless Chrome at 360 x 800 with an 82-character workspace name, a 66-character owner name and long demo content signs in by keyboard, walks 4 guest pages and 20 signed-in pages with Tab only (opening the mobile menu with Enter), and sends 7 forms with bad input. Every control was reached, every focused control showed a visible change and stayed inside the 360 px view, every error was visible, tied to its field and inside the view, and no page scrolled sideways. Fixed on the way: fields with help text lost the help when they showed an error, password errors showed in both forms on the profile page and the unanswered-question message doubled its punctuation. Screenshots at 360 px and 1280 px: [docs/screenshots](screenshots/README.md). Not covered: a screen reader and a real phone. |
| S-T09 Restore a snapshot to a separate account | Pass | `BackupRestoreTest` now includes a live form and a response: table counts match, the active version pointer and the stored answer survive restore (SQLite and MariaDB). |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first FormKit release. Migrations were rolled back and re-applied on MariaDB. |

## Problems found and fixed during these checks

- The submission nonce first used the system clock, so expiry could not be tested with time travel; it now uses the application clock.
- The race test first left committed rows behind for later tests on MariaDB; it now empties the tables when it finishes.
