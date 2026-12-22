# Changelog

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0 (eb6c821).
- Forms with versioned schemas and stable field keys; six field types.
- Builder with reorder buttons and a draft preview that never stores answers.
- Publishing in one transaction; close and reopen on the latest published version.
- Cookie-free hosted and embedded forms with a signed submission nonce, per-form allowed embed origins, spam trap, rate and size limits.
- Idempotent submissions: a repeated request key returns the first receipt. Superseded versions get 409.
- Inbox with date and version filters, labels from the answered version, confirmed deletion, per-version spreadsheet-safe CSV export and retention purge.
- New-response alerts through the outbox, without the answers.
