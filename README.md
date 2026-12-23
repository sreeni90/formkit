# FormKit

Self-hosted, embeddable forms for agencies. Build a form, publish it, paste one line into a client's website and collect leads. When the questions change later, every answer stays tied to the wording the visitor actually saw.

Status: **0.1.0, released 2026-12-22** ([release page](https://github.com/sreeni90/formkit/releases/tag/v0.1.0)); conditional fields, file uploads and webhooks are on `main` for 0.2.0. Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `STARTER_VERSION` and `.starter-origin`).

## What it does

- **Builder:** text, email, number, single choice, multiple choice, dropdown and file upload fields, with labels, help text, required flags, length or value limits and options. Reorder with buttons. Every field has a stable ID, so renaming a label never detaches old answers.
- **Conditional fields:** show a field only when an earlier answer matches, such as a deadline question only for the larger budget. The server applies the same rules, so a hidden field is never required and its answer is never stored.
- **File uploads:** accept PDFs, images or text and CSV files up to a size you choose. Each file's content must match its type, files are stored privately and only managers can download them.
- **Preview and publish:** the preview renders the draft exactly like the public form and checks answers without storing them. Publishing freezes the draft as a numbered version in one transaction. Close a form and reopen it later on its latest published version.
- **Public form:** a hosted page and an iframe embed that use no cookies at all, so they work when browsers block third-party cookies. Accessible labels and error summary, spam trap, rate limit, size limit and a signed one-use submission key. Answers are kept after a correctable error.
- **Safe submissions:** a double click or network retry returns the same receipt instead of a second copy. A visitor still on an older version gets a 409 and a link to reload. Unknown answer keys are refused.
- **Inbox:** filter by date and version, read answers against the labels of the version they were given to, delete with confirmation, and export one version at a time as spreadsheet-safe CSV.
- **Webhooks:** post each new response as signed JSON to up to three https addresses, with automatic retries, a test button and a delivery log. See [docs/WEBHOOKS.md](docs/WEBHOOKS.md).
- **Settings per form:** alert recipient (a verified manager), websites allowed to embed it, retention period and a plain-text thank-you message. Alerts say that a response arrived; the answers stay in the app. If email is down the response is still saved and the alert waits in the outbox with a Retry button.
- Everything from the starter: workspaces with members, managers and an owner, invitations, browser installer, email outbox, portable backups, and no Redis, queue worker or Docker.

## Who does what

| Role | Can |
| --- | --- |
| Member | Create forms, edit drafts, preview. |
| Manager | Publish, close and reopen, change form settings and webhooks, read, export and delete responses, download files sent with them. |
| Owner | Everything a manager can, plus members, ownership and manual email retries. |
| Visitor | Submit a live form. No account, no cookies. |

## Embedding

After publishing, the form's **Publish and share** page shows the hosted URL and an embed snippet:

```html
<iframe src="https://forms.example.com/f/request-a-quote-ab12cd?embed=1" title="Request a quote" style="width:100%;min-height:640px;border:0" loading="lazy"></iframe>
```

Add the client's website (for example `https://www.client.example`) under the form's **Settings**. Browsers refuse to show the iframe on any other site through `Content-Security-Policy: frame-ancestors`. The hosted page works everywhere.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/public-form-360.png" alt="Public form at 360 px with long questions" width="200">
<img src="docs/screenshots/public-form-error-360.png" alt="Public form with errors at 360 px" width="200">
<img src="docs/screenshots/builder-360.png" alt="Form builder at 360 px" width="200">
</p>

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI) |
| Laravel | 13.48 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional. No Redis, queue worker, daemon or Docker. |

Tested in development on PHP 8.3 with MariaDB 10.11 and SQLite. MySQL 8.4 and PHP 8.4 are covered by CI. See [docs/CHECKS.md](docs/CHECKS.md).

## Download and install

From v0.1.1 on, each [release](https://github.com/sreeni90/formkit/releases) has an install ZIP, `formkit-<version>-install.zip`, and its `.sha256` file. The `Release package` workflow builds both from the release's tag and attaches them when the release is published. The ZIP holds production dependencies and compiled assets, so the host needs neither Composer nor npm. Follow [docs/INSTALL.md](docs/INSTALL.md) to upload it and run the browser installer.

v0.1.0 has no ZIP on its release page. Install it from source (`composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`, then the steps under "Source checkout" in [docs/INSTALL.md](docs/INSTALL.md)), or build the ZIP yourself from the `v0.1.0` tag with `scripts/build-release.sh 0.1.0`.

## Quick start for developers

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# set DB_* in .env
php artisan migrate
php artisan starter:install   # creates the owner and first workspace
php artisan serve
php artisan test
```

## Documentation

- [Using FormKit](docs/FORMKIT.md): building, conditions, file uploads, publishing, embedding, the inbox, limits and the demo script
- [Webhooks](docs/WEBHOOKS.md): the payload, checking the signature, retries and address rules
- [Install](docs/INSTALL.md): release ZIP with the browser installer, or a source checkout
- [Hosting](docs/HOSTING.md): host checklist, cron, troubleshooting
- [Upgrade](docs/UPGRADE.md) and [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Generating an application](docs/GENERATING-AN-APP.md)
- [Checks](docs/CHECKS.md): FormKit cases A03-T01 to A03-T06 and shared cases S-T01 to S-T10 and the [release checklist](docs/release-checklist.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
