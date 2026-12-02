# Careframe

**WordPress plugin + theme · works with the free Elementor plugin · GPL-2.0-or-later · end-to-end tested**

The front door for organisations that take requests from the public: clinics and group practices,
human services providers, and local service businesses.

**Live demos** — each opens a full WordPress site in your browser, signed in as admin (nothing is installed):
[clinic](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/tiagomendesdantas/careframe/main/demo/blueprint.json) · [human services](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/tiagomendesdantas/careframe/main/demo/blueprint-human-services.json) · [local services](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/tiagomendesdantas/careframe/main/demo/blueprint-local-services.json)

![Clinic preset](demo/preset-clinic.jpg)

## What it covers

| Area | What is in the code | Where |
|---|---|---|
| Directory | People, programmes or locations; filters by specialty, coverage, area, audience; shareable filtered URLs | `plugin/careframe/includes/directory/` |
| Care Router | A few questions → the right scheduling link, form or providers; most specific rule wins | `includes/directory/class-router.php` |
| Secure forms | Steps, conditional fields, uploads, consent; sensitive answers and files encrypted at rest with libsodium; e-mails never carry answers | `includes/forms/`, `includes/class-crypto.php` |
| Staff inbox | Statuses, assignment, encrypted notes, CSV export, retention, audit trail of every opening and download | `includes/admin/class-inbox-page.php` |
| Booking | Weekly hours, buffers, time off, time zones, a double-booking guard in the database, .ics confirmations, reminders, cancel link | `includes/booking/` |
| CRM | Signed webhook with retries and a delivery log (Zapier, Make, n8n); HubSpot connector (beta, not yet verified against a live account) | `includes/crm/`, `docs/crm.md` |
| Presets | Clinic, human services, local services: pages, menus, forms, sample directory, routing, design | `plugin/careframe/presets/` |
| Theme | Design tokens per preset, self-hosted fonts, accessible header and footer, no third-party requests | `theme/careframe-theme/` |

## How it is tested

- `php phpunit.phar` — 113 unit tests: encryption and tamper detection, form validation and
  conditional logic, slot generation across daylight-saving changes, routing rules, webhook signatures.
- `tests/e2e/run.cjs` — 39 checks against a real WordPress 7.1 + Elementor 4.4.2: answers sealed in the
  database, no answer in any e-mail, staff can decrypt, download audit, honeypot and timing checks, router
  outcome, directory filtering without reload, a second booking of the same slot refused with 409, signed
  webhook delivery, and no request to any third-party host.
- `tests/theme/contrast.mjs` — WCAG 2.2 AA contrast for every text/background pair of the three designs.

Not tested: MySQL (the suite runs on SQLite), HubSpot against a live account, real e-mail delivery.

## Install

See [docs/getting-started.md](docs/getting-started.md). Requires WordPress 6.8+, PHP 7.4+, HTTPS.

## Privacy, in plain words

Careframe is software, not a compliance programme. It encrypts sensitive answers and files, keeps them
out of e-mail, logs access and loads no trackers. Whether a site meets HIPAA or a similar law depends on
the host, the agreements in place and the organisation's policies.

Careframe is not affiliated with or endorsed by Elementor Ltd. Sample organisations are fictional.
