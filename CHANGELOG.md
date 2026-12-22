# Changelog

## Unreleased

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
