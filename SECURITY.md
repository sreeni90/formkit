# Security policy

## Reporting a vulnerability

Please report security problems privately through GitHub's private vulnerability reporting: open the **Security** tab of this repository and choose **Report a vulnerability**. Do not open a public issue for a security problem.

Include the affected version, the steps to reproduce, and what an attacker could do. You will get an acknowledgement within 5 working days and a first assessment within 10 working days.

## Supported versions

| Version | Supported |
| --- | --- |
| 0.2.x | Yes |
| 0.1.x | Yes, until 0.2.0 is released plus 90 days |

Releases built on this starter run Laravel 13, which receives security fixes until March 17, 2028.

## Disclosure

Fixes are released as a patch version with an advisory that lists the affected versions, the impact and the update steps. Reporters are credited unless they ask not to be. Because each application generated from this starter is a separate repository, a starter fix is followed by a patch release in every affected application.

## Public form endpoint

`/f/{slug}` and `/f/{slug}/responses` accept anonymous traffic by design. They carry no session or user, accept only answers that match the published schema, and are rate limited. Reports about bypassing the nonce, storing duplicate or unexpected answers, framing a form from an unapproved site, or reading responses without a manager role are in scope.

## File uploads and webhooks

Visitors' files are checked by extension and content, stored under random private names and served only to managers of the workspace, as downloads. They are not scanned for malware. Webhook addresses must be https on a public address: private, loopback, link-local and other reserved ranges are refused when the address is added and again when each delivery is sent, the checked IP is pinned for the request, and redirects are not followed. Reports about reading another workspace's files, serving a file inline, making FormKit call an internal address, or forging or replaying a signature are in scope.

## Scope notes for operators

Each operator is responsible for their hosting account, local rules, customer notices and retention choices. Do not use FormKit for sensitive regulated data. Keep `.env`, `storage/` and backups outside the web root, keep `APP_DEBUG=false` in production, and store the `APP_KEY` separately from backups.
