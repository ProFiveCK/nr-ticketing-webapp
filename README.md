# Department of Finance - Naoero Helpdesk

In-house support ticketing system focused on a practical V1:

- Public ticket submission and requester ticket page
- Agent dashboard, queues, replies, internal notes, assignment, close/reopen
- Admin settings for departments, staff movement between departments, branding-ready general settings, SMTP settings, and inbound email channel configuration
- New ticket email notifications to active agents/managers/admins in the routed department
- MySQL and Mailpit local testing through Docker

## Local Run

```bash
docker compose up --build
```

Open:

- App: http://localhost:8095
- Mailpit: http://localhost:8025

Seeded staff login:

- Email: `admin@finance.gov.nr`
- Password: `FinanceHelpdesk!2026`

## Deployment Direction

The Docker setup is suitable for a VPS-style host such as Hostinger VPS. For production, change database credentials, set `APP_DEBUG=false`, set a fixed `APP_KEY`, configure HTTPS at the reverse proxy, and replace the seeded admin password immediately.

## Email Routing Notes

Portal tickets route by help topic. A help topic belongs to a department, and new-ticket notifications are sent to active staff assigned to that department plus admins.

Outbound SMTP settings are saved in the admin UI and can be tested from `Settings > System > Send test message`.

Inbound email channel configuration is implemented in `Settings > Email Channels`:

- Each channel stores IMAP host, port, encryption, username, encrypted password, mailbox/folder, processed folder, department, default help topic, active flag, and last test status.
- Both separate mailboxes and folders under one mailbox are supported, for example `INBOX`, `INBOX/FMIS`, `INBOX/Budget`, or Zoho folder names exactly as exposed by IMAP.
- Admins can test each channel from the UI. The test connects, logs in, and selects the configured folder.
- Admins can run `Poll all now` or `Poll` on a single channel from the UI.
- The scheduled command `php artisan mail:poll-inbound` connects to each active channel and imports unread messages.
- The importer creates a new ticket when no existing ticket number is found in the subject/body.
- The importer adds a reply to an existing ticket when it finds a ticket number such as `FIN-2026-000001`.
- Imported messages are recorded by provider message-id/UID so repeated polling cannot duplicate tickets.
- After successful import, messages can be marked seen and optionally moved to a processed folder.

For production scheduling on a VPS, add one cron entry for the Laravel scheduler:

```bash
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

Attachment import from email is not enabled yet; inbound import currently captures subject, requester, text body, routing channel, ticket creation, reply threading, and deduplication.
