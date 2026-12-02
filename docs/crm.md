# Sending contacts to your CRM

Careframe can tell another system when something happens on your site, so a new enquiry or booking
shows up in your CRM without anyone retyping it. Two connectors ship with it:

- **Signed webhook**: one JSON request per event to a URL you choose. Use it with Zapier, Make, n8n
  or your own endpoint, and from there reach any CRM.
- **HubSpot (beta)**: creates or updates the contact in HubSpot directly.

Both are off until you switch them on under **Careframe > CRM**.

## What is sent, and what never is

Three events are sent: `submission.created` (a form was submitted), `appointment.booked` and
`appointment.cancelled`.

| Sent | Never sent |
|---|---|
| The contact's e-mail address, name and phone, when the form or booking collected them | Answers in fields marked **sensitive**, unless you mapped that field yourself in the form's CRM settings |
| The answers you chose to pass on, per form | Uploaded files |
| For bookings: who the appointment is with, the service, the start time and the status | Staff notes, statuses you set in the inbox, the audit trail |
| The form name, or the booking details, as context | Anything about other people who used the site |

A form sends nothing until CRM sync is switched on for that form. Sensitive fields are left out by
default, and including one is a deliberate choice you make field by field.

The delivery log on the CRM page shows whether each event arrived. It never shows what was in it.
Once an event is delivered, Careframe deletes its copy; until then the copy is held encrypted.

## The webhook request

Careframe sends a `POST` with a JSON body:

```json
{
  "id": "5b0d8c1e-6f0a-4c3e-9a55-2f1d7c9b4e10",
  "event": "submission.created",
  "occurred_at": "2026-12-02T15:04:11Z",
  "site": "https://www.example.org/",
  "object": { "type": "submission", "id": 128 },
  "contact": {
    "email": "ana.souza@example.org",
    "name": "Ana Souza",
    "phone": "+1 410 555 0100"
  },
  "fields": {
    "county": "Carroll",
    "preferred_contact": "Phone"
  },
  "context": {
    "form": "Contact us",
    "form_key": "contact"
  }
}
```

For a booking, `object.type` is `appointment` and `context` carries `provider`, `service`, `start`
(ISO 8601, UTC) and `status`. Any of the three contact values can be an empty string.

Headers:

| Header | Value |
|---|---|
| `X-Careframe-Signature` | `t=<unix timestamp>,v1=<signature>` |
| `X-Careframe-Event` | The event name |
| `X-Careframe-Delivery` | The same value as `id` in the body |
| `User-Agent` | `Careframe/<version>` |

Answer with any `2xx` status within 10 seconds. Redirects are not followed. The URL must be
`https`; plain `http` is accepted only for `localhost`, for testing.

A retry repeats the same `id`. If your endpoint may receive an event twice, ignore an `id` it has
already handled.

## Checking the signature

The signature proves the request came from your site and was not altered on the way. It is the
HMAC-SHA256 of the timestamp, a dot and the raw request body, keyed with the signing secret from
the CRM page:

```
v1 = HMAC_SHA256( secret, "<t>" + "." + <raw body> )   as lowercase hex
```

Check it against the body exactly as received, before parsing the JSON, and reject requests whose
timestamp is more than five minutes from your clock.

PHP:

```php
$secret = 'cfwh_…';
$body   = file_get_contents( 'php://input' );
$header = $_SERVER['HTTP_X_CAREFRAME_SIGNATURE'] ?? '';

parse_str( str_replace( ',', '&', $header ), $parts );
$timestamp = (int) ( $parts['t'] ?? 0 );
$expected  = hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );

$valid = abs( time() - $timestamp ) <= 300
	&& hash_equals( $expected, (string) ( $parts['v1'] ?? '' ) );
```

Node.js:

```js
import crypto from 'node:crypto';

export function isFromCareframe( rawBody, header, secret ) {
	const parts = Object.fromEntries( String( header ).split( ',' ).map( ( part ) => part.trim().split( '=' ) ) );
	const timestamp = Number( parts.t );
	if ( ! Number.isFinite( timestamp ) || Math.abs( Date.now() / 1000 - timestamp ) > 300 ) {
		return false;
	}
	const expected = crypto.createHmac( 'sha256', secret ).update( `${ parts.t }.` ).update( rawBody ).digest( 'hex' );
	const given = String( parts.v1 || '' );
	return given.length === expected.length && crypto.timingSafeEqual( Buffer.from( given ), Buffer.from( expected ) );
}
```

The secret is shown in full once, when it is created. After that the page shows only its last four
characters. If you lose it, choose **Generate new secret** and update the receiving side; requests
signed with the old secret stop verifying at that moment.

## When a delivery fails

| Result | What Careframe does |
|---|---|
| `2xx` | Marks it **Sent** and deletes its copy of the event |
| No answer, time-out, `408`, `429` or any `5xx` | Tries again after 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours. After the sixth failed attempt it is marked **Gave up** |
| Any other `4xx` | Marks it **Rejected** and does not retry, because sending the same request again would get the same answer |

**Rejected** and **Gave up** deliveries can be sent again with **Resend** for 30 days. After that
Careframe deletes its copy and only the log line remains; log lines are removed after 90 days.

Delivery runs in the background through WordPress's scheduler (WP-Cron), so a slow CRM never slows
down the person filling in a form. On most sites an event leaves within a few seconds. If your site
has `DISABLE_WP_CRON` set, events leave whenever your server calls `wp-cron.php`; run it at least
every five minutes. **Run queue now** on the CRM page sends whatever is waiting.

## Zapier, Make and n8n

In each tool, create the receiving step first, copy the URL it gives you into **Endpoint URL**,
save, then press **Send test event** so the tool can learn the shape of the data.

- **Zapier**: trigger **Webhooks by Zapier**, event **Catch Hook**. Check that your Zapier plan
  includes Webhooks. Then add your CRM's "create or update contact" action and map `contact email`,
  `contact name` and the `fields` you need.
- **Make**: module **Webhooks > Custom webhook**. Add your CRM module after it and map the same values.
- **n8n**: a **Webhook** node, method `POST`. Use the production URL once the workflow is active.

These tools accept any request sent to the URL, so treat the URL itself as a secret. If you want
the signature checked there too, receive the raw body (Zapier: **Catch Raw Hook**; n8n: the
**Raw Body** option) and add a code step with the Node.js function above.

## HubSpot (beta)

"Beta" means this: the connector follows HubSpot's published API and was tested with simulated
HubSpot responses. It has not yet been confirmed against a live HubSpot account. Run the test below
on your own account before you rely on it.

Setup:

1. In HubSpot, go to **Development > Keys > Service keys** and create a service key with the scope
   `crm.objects.contacts.write`. You need to be a super admin or have Developer tools access.
   (HubSpot stopped allowing new "legacy private apps" in October 2026. If you already have one,
   its access token works here too.)
2. In WordPress, open **Careframe > CRM**, paste the key into **Access token**, tick **Send contacts
   to HubSpot** and save. The token is stored encrypted and is never displayed again.
3. Press **Send test contact**. This creates or updates a contact with your own e-mail address and
   the name "Careframe Test". Find it in HubSpot, confirm it looks right, then delete it.

What HubSpot receives: the e-mail address (used to find an existing contact), first name, last name,
phone, and the HubSpot properties you mapped in each form's CRM settings. Property names are
HubSpot's internal names, for example `jobtitle` or a custom `preferred_location`. A property that
does not exist in your HubSpot account makes HubSpot reject the whole contact, and the log shows
`HTTP 400 VALIDATION_ERROR`.

What to know:

- A submission or booking without an e-mail address is **Skipped** for HubSpot, because there is
  nothing to match a contact on. It still goes to the webhook if that is on.
- The name is split at the last space: "Ana Maria Souza" becomes first name "Ana Maria", last name
  "Souza". Map `firstname` and `lastname` yourself if your form asks for them separately.
- Careframe does not create deals, tickets, notes or lists. If you need those, use the webhook with
  an automation tool.
- `HTTP 401` means HubSpot refused the token. `HTTP 403` means the key lacks the contacts write scope.

## For developers

- `careframe_crm_connectors` filter: add a connector by returning an object that implements
  `Careframe\Crm\Connector`.
- `careframe_crm_deliver_inline` filter: return `true` to deliver at the end of the request that
  queued the event, instead of waiting for WP-Cron.
- `careframe_crm_failed_payload_days` (default 30) and `careframe_crm_log_days` (default 90) filters
  change how long failed events and log lines are kept.
- `dev/webhook-receiver.mjs` in the source repository is a local endpoint that checks the signature
  and can fail the first requests on purpose, for trying out the retry schedule.
