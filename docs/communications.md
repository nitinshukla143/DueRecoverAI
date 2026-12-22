# Scheduling and delivery

See the [scheduler and worker setup](environment.md#one-scheduler-and-one-worker) for local commands, server cron and Supervisor configuration.

## Demo

1. Run migrations and start the web server. Use a fictional workspace. Leave REMINDER_EMAIL_LIVE and REMINDER_WHATSAPP_LIVE false. Clear cached configuration after changing environment values.
2. Run `php artisan schedule:work` and `php artisan queue:work database --tries=1 --timeout=60` in separate terminals. Use QUEUE_CONNECTION=database and CACHE_STORE=database. Check `php artisan schedule:list`.
3. For WhatsApp, edit the customer and record permission for that number. Use an international number with a plus sign and 8–15 digits, without spaces. Remove the check when permission is withdrawn. Reconfirm consent if changing the number.
4. Open an invoice, create and approve wording in Recovery, then choose **Schedule follow-ups**. Email uses the approved plain text. WhatsApp uses the displayed template, which may differ from edited email text.
5. Pick the recipient time zone, first time, one to three messages and an interval of 1–30 calendar days. Confirm the channel and recipient. Scheduling a second channel requires separate authorization. Dates stay at the selected local time across offset changes. Nonexistent and repeated clock times are rejected.
6. Open **Communications**. Expand details to inspect the message, status, provider reference and update time. Cancel individual scheduled dates here. A simulation does not contact a provider.

For a one-off local check after a reminder becomes due, run `php artisan schedule:run` followed by `php artisan queue:work database --stop-when-empty --tries=1` on an isolated database. These commands can process unrelated scheduled tasks and queued jobs on a shared installation.

## Channel configuration

Store secrets only in the server environment. The flags apply to the entire instance. Configure only providers authorized for the businesses using this deployment.

- **Email** uses MAIL_MAILER=smtp. Configure MAIL_HOST, MAIL_PORT, MAIL_SCHEME, MAIL_USERNAME, MAIL_PASSWORD and a verified MAIL_FROM_ADDRESS and MAIL_FROM_NAME. Use REMINDER_EMAIL_LIVE=true only when ready. Changing the default mailer also affects password resets.
- **WhatsApp** uses WHATSAPP_PHONE_ID (sender phone number ID), WHATSAPP_TOKEN, WHATSAPP_VERSION and WHATSAPP_TEMPLATE. The example version is v27.0. Confirm the version supported by your Meta app. Register and obtain approval for each language before enabling REMINDER_WHATSAPP_LIVE=true. Match the wording in RecoveryAssistant::TEMPLATES with three positional body parameters in order — invoice number, amount with currency, due date. The language codes are in FollowUps::LOCALES. Compare the remote template against the local preview manually. See [Meta’s template message example](https://www.postman.com/meta/whatsapp-business-platform/request/o65u5m5/send-message-template-text).

Rebuild or clear cached configuration, restart workers and reload the scheduling page after changes. A previously simulated row cannot become a live send. Start with a separately authorized test recipient. No production credentials are included.

## Operations and safeguards

In production, supervise the database queue worker and run `php artisan schedule:run` every minute from the application root. Use a shared cache for locks. Keep the worker timeout below the database queue retry interval. No persistent system services are installed by this repository.

- Each approved draft can schedule one sequence per channel. A new sequence needs a fresh approval. Scheduled dates use UTC storage and display the selected zone. Promise deadlines follow the workspace calendar.
- Any receipt cancels pending dates. An unresolved dispute or a promise through its due day blocks the affected occurrence. A blocked date is skipped. Later dates are checked independently. The worker skips changed contact details, missing WhatsApp permission, changed delivery mode or template, and dates over an hour late.
- **Scheduled** includes queued work awaiting a claim. **Sending** is in flight. **Accepted** indicates provider handoff only. **Simulated**, **cancelled** and **skipped** do not contact a provider. **Failed** indicates configuration failure or rejection. **Unknown** needs manual investigation. Interrupted attempts are flagged after ten minutes by the scheduler. Check provider records before authorizing another sequence. There is no automatic replay after an uncertain result.
- Communications contains personal data and message text. Limit access, establish retention and protect backups. See [Inbox](inbox.md) for Postmark and WhatsApp callbacks, delivery tracking and channel-specific opt-outs.

Strict email consent and channel withdrawals apply to scheduled reminders. See [regional controls](regional.md).

Voice has a separate approval, scheduling and escalation queue. Live calls require a mapped Twilio workspace and explicit permission. See [voice operations](voice.md).
