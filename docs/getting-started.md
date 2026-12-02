# Careframe: getting started

Careframe is a WordPress plugin and a theme. The plugin does the work (directory, router, forms,
booking, CRM). The theme gives the site its type, colours, header and footer. Both work with the free
Elementor plugin, and the plugin works with any theme.

## Install (10 minutes)

1. **WordPress 6.8 or newer, PHP 7.4 or newer, HTTPS.** Do not collect personal information on a site
   without HTTPS.
2. Plugins → Add New → Upload → `careframe.zip` → Activate.
3. Appearance → Themes → Add New → Upload → `careframe-theme.zip` → Activate.
4. Optional: install the free **Elementor** plugin from Plugins → Add New if you want to edit pages visually.
5. **Careframe → Setup** → pick a preset → *Apply this preset*.
6. **Careframe → Overview** shows a privacy and security checklist. Fix anything marked *Needs attention*.

## The encryption key

On activation Careframe writes `wp-content/careframe-key.php`. Every encrypted answer and document
depends on it.

- Back it up **separately** from the database. A database backup without the key cannot be read.
- Better: copy the value into `wp-config.php` as `define( 'CAREFRAME_KEY', '…' );` and delete the file.
- To rotate, set the new key as `CAREFRAME_KEY` and the old one as `CAREFRAME_KEY_PREVIOUS`; old
  records stay readable.

## What each preset builds

| Preset | For | Pages | Forms |
|---|---|---|---|
| Clinic or group practice | Multi-provider practices, telehealth | Home, Providers, Services, Insurance, Get started, Book, New patient, Questions, Contact, Privacy | General question, New patient inquiry, Appointment request |
| Human services | Disability, behavioural health and community providers | Home, Programs, Services, Apply, Referrals, Where to begin, Careers, Questions, Contact, Privacy | Application, Referral, Contact, Appointment request |
| Local services | Repair, trades, home services | Home, Technicians, Services, Service areas, Book, Quote, Questions, Contact, Privacy | Quote request, Contact, Appointment request |

Sample names, phone numbers and addresses are fictional. Replace them before you publish. Applying a
preset again updates what it created and never touches pages you made yourself.

## Everyday tasks

| Task | Where |
|---|---|
| Add or edit a provider, programme or technician | Careframe → Providers (the menu uses your preset's wording) |
| Change who can be booked, and when | Edit the provider → *Booking* box: mode, services, weekly hours, time off |
| Edit a form | Careframe → Forms → the form. Tick *Sensitive* on anything that should be encrypted |
| Change where the router sends people | Careframe → Routing |
| Read submissions | Careframe → Inbox |
| Give intake staff access without admin rights | Users → the person → Role: *Careframe Staff* |
| Connect a CRM | Careframe → CRM (see `docs/crm.md`) |
| Delete old submissions automatically | Careframe → Settings → *Delete submissions after*, or per form |

## Shortcodes (any theme, any builder)

`[careframe_directory]` · `[careframe_providers count="4"]` · `[careframe_router]` ·
`[careframe_form key="new-patient"]` · `[careframe_booking]` · `[careframe_services]` ·
`[careframe_info]` · `[careframe_notice tone="urgent" title="…" text="…"]`

In Elementor, the same pieces are widgets in the **Careframe** category.

## Privacy, in plain words

- Answers marked sensitive, uploaded files and booking contact details are encrypted before they are
  stored (libsodium). Staff read them after signing in; each opening and download is recorded.
- E-mails to staff say that something arrived and link to the inbox. E-mails to visitors acknowledge,
  without repeating what they typed.
- Public pages make no request to another host: fonts are bundled, and there are no trackers. Cloudflare
  Turnstile is optional and off by default.
- WordPress's own Export/Erase Personal Data tools include Careframe records.

Careframe is software, not a compliance programme. If you handle protected health information, your
host must sign the agreements your law requires (in the US, a Business Associate Agreement), and your
backups, staff accounts and policies matter as much as the plugin.

## Support

Questions and bug reports: {{SUPPORT_EMAIL}}. Include your WordPress, PHP and Careframe versions.
