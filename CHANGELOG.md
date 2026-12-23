# Changelog

## Unreleased

- Conditional fields: a field can be shown only when an earlier answer is, or is not, a given value, or is or is not answered. The public form and the preview show and hide fields as visitors answer; without JavaScript every field is shown with a note saying when it is needed. The server applies the same rules: a hidden field is never required and an answer to it is never stored. A field that depends on a hidden field is hidden too.
- File uploads: a new File upload field accepts PDF, images (PNG, JPEG, GIF, WebP) or plain text and CSV, up to a size the builder sets (1 to 10 MB, at most 5 file fields per form). The extension must match the file's content, and markup or scripts are refused. Files are stored under random private names, count against a 1 GB quota per workspace, and only managers can download them, always as a download. Deleting or purging a response deletes its files. A form that has to be corrected asks the visitor to choose the file again.
- Webhooks: each form can post every new response to up to three https addresses, as JSON signed with HMAC-SHA256 (`FormKit-Signature`), after the response is saved. Addresses on private or local networks are refused when added and again when sent, the checked address is pinned for the request and redirects are not followed. Failed deliveries are retried after 1, 5, 15, 60 and 180 minutes (`formkit:webhooks-retry`, every minute), then marked failed with a Retry button. Managers can send a test event, pause, replace the secret (shown once) and read a delivery log, kept for 30 days (`formkit:webhooks-prune`, daily). See [docs/WEBHOOKS.md](docs/WEBHOOKS.md).
- The CSV export lists a file answer as its name and size.
- Updated Laravel to 13.49.
- Publishing a release now builds the install ZIP and its SHA-256 file and attaches both to the release (`.github/workflows/release.yml`). The README explains how to install v0.1.0, which has no ZIP.

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0 (eb6c821).
- Forms with versioned schemas and stable field keys; six field types.
- Builder with reorder buttons and a draft preview that never stores answers.
- Publishing in one transaction; close and reopen on the latest published version.
- Cookie-free hosted and embedded forms with a signed submission nonce, per-form allowed embed origins, spam trap, rate and size limits.
- Idempotent submissions: a repeated request key returns the first receipt. Superseded versions get 409.
- Inbox with date and version filters, labels from the answered version, confirmed deletion, per-version spreadsheet-safe CSV export and retention purge.
- New-response alerts through the outbox, without the answers.
- Browser pass for check S-T08 in GitHub Actions: headless Chrome at 360 px with long names, keyboard only, plus screenshots at 360 px and 1280 px.
- Fixed: a field with help text kept only its error message for screen readers; it now announces both.
- Fixed: a wrong current password in the change-password form also showed beside the profile form's password field; each form now keeps its own errors.
- Fixed: an unanswered required question said "Answer Which days...?."; it now says "Please answer: Which days...?".
